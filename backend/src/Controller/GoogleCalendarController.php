<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Service\Google\GoogleApiException;
use App\Service\Google\GoogleCalendarSync;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Google Agenda connection (OAuth 2.0).
 *
 *   React                         Symfony                              Google
 *   POST /api/google/connexion →  state + PKCE, cookie         →  (browser goes to) consent page
 *                                 GET /api/google/callback      ←  ?code=…&state=…
 *                                 code → tokens (encrypted in DB)
 *   /evenements?google=connecte ← redirect
 *
 * The callback is the only public route: the browser arrives from Google without the JWT,
 * so the student is identified by the single-use state AND the HttpOnly cookie set at step 1.
 */
#[Route('/api/google')]
class GoogleCalendarController extends AbstractController
{
    private const COOKIE = 'sc_google_oauth';

    public function __construct(
        private readonly GoogleCalendarSync $sync,
        #[Autowire(env: 'FRONTEND_URL')] private readonly string $frontendUrl,
    ) {
    }

    /** GET /api/google → { configure, connecte, email, connecteLe } */
    #[Route('', name: 'api_google_status', methods: ['GET'])]
    public function status(#[CurrentUser] Etudiant $me): JsonResponse
    {
        return $this->json($this->sync->status($me));
    }

    /** POST /api/google/connexion → { url } : the React app then sends the browser to that URL. */
    #[Route('/connexion', name: 'api_google_connect', methods: ['POST'])]
    public function connect(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        if (!$this->sync->isConfigured()) {
            return $this->json(
                ['code' => 503, 'message' => 'La synchronisation Google Agenda n’est pas configurée sur ce serveur (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET).'],
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        $auth = $this->sync->startAuthorization($me);
        $response = $this->json(['url' => $auth['url']]);
        // SameSite=Lax: sent back on the top-level redirect from accounts.google.com, never on cross-site sub-requests.
        $response->headers->setCookie(Cookie::create(self::COOKIE, $auth['browserNonce'], time() + 600, '/api/google', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));

        return $response;
    }

    /** GET /api/google/callback?code=…&state=…  (or ?error=access_denied when the student clicked "Annuler") */
    #[Route('/callback', name: 'api_google_callback', methods: ['GET'])]
    public function callback(Request $request, LoggerInterface $logger): RedirectResponse
    {
        $state = (string) $request->query->get('state', '');
        $code = (string) $request->query->get('code', '');
        $nonce = (string) $request->cookies->get(self::COOKIE, '');

        if ($request->query->has('error')) {
            $result = $request->query->get('error') === 'access_denied' ? 'refuse' : 'erreur';
        } elseif ($state === '' || $code === '' || $nonce === '') {
            $result = 'erreur';
        } else {
            try {
                $this->sync->completeAuthorization($state, $code, $nonce);
                $result = 'connecte';
            } catch (\InvalidArgumentException|GoogleApiException $e) {
                $logger->info('Google OAuth callback refused', ['error' => $e->getMessage()]);
                $result = 'erreur';
            }
        }

        $response = new RedirectResponse(rtrim($this->frontendUrl, '/') . '/evenements?google=' . $result);
        $response->headers->clearCookie(self::COOKIE, '/api/google', null, $request->isSecure(), true, Cookie::SAMESITE_LAX);

        return $response;
    }

    /** DELETE /api/google — disconnect: the "StudyConnect" calendar is deleted and the access revoked. */
    #[Route('', name: 'api_google_disconnect', methods: ['DELETE'])]
    public function disconnect(#[CurrentUser] Etudiant $me): Response
    {
        $this->sync->disconnect($me);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
