<?php

namespace App\Service\Google;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\GoogleCalendarLink;
use App\Entity\Participation;
use App\Repository\EtudiantRepository;
use App\Repository\GoogleCalendarLinkRepository;
use App\Repository\ParticipationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps each student's Google Agenda in step with the events they take part in.
 *
 *  - connect: OAuth with a single-use "state" (10 min) bound to the student AND to their browser
 *    (cookie), plus PKCE → nobody can attach their Google account to someone else, or the reverse;
 *  - "Je participe" → the event is added to the "StudyConnect" calendar, "Je ne participe plus" → removed;
 *  - event edited / deleted by its organizer → updated / removed in every participant's calendar.
 *
 * Google problems never block StudyConnect: the action succeeds, the error is logged, and the
 * caller gets a status ("erreur"). A revoked authorization disconnects the student.
 */
class GoogleCalendarSync
{
    public const STATUS_ADDED = 'ajoute';
    public const STATUS_NOT_CONNECTED = 'non_connecte';
    public const STATUS_ERROR = 'erreur';

    private const STATE_TTL = 600;
    private const TIME_ZONE = 'Africa/Tunis';

    public function __construct(
        private readonly GoogleCalendarClient $google,
        private readonly TokenCipher $cipher,
        private readonly GoogleCalendarLinkRepository $links,
        private readonly ParticipationRepository $participations,
        private readonly EtudiantRepository $etudiants,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'cache.google_oauth')] private readonly CacheItemPoolInterface $states,
        #[Autowire(env: 'FRONTEND_URL')] private readonly string $frontendUrl,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->google->isConfigured();
    }

    /** @return array{configure: bool, connecte: bool, email: ?string, connecteLe: ?string} */
    public function status(Etudiant $etudiant): array
    {
        $link = $this->links->findFor($etudiant);

        return [
            'configure' => $this->google->isConfigured(),
            'connecte' => $link !== null,
            'email' => $link?->getGoogleEmail(),
            'connecteLe' => $link?->getConnectedAt()->format(\DATE_ATOM),
        ];
    }

    // ------------------------------------------------------------------ OAuth

    /**
     * Step 1: Google consent URL + a nonce the controller puts in an HttpOnly cookie.
     *
     * @return array{url: string, browserNonce: string}
     */
    public function startAuthorization(Etudiant $etudiant): array
    {
        $state = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $browserNonce = bin2hex(random_bytes(16));

        $item = $this->states->getItem('oauth_' . $state);
        $item->set(['etudiant' => $etudiant->getId(), 'verifier' => $verifier, 'nonce' => hash('sha256', $browserNonce)]);
        $item->expiresAfter(self::STATE_TTL);
        $this->states->save($item);

        return ['url' => $this->google->authorizationUrl($state, $challenge), 'browserNonce' => $browserNonce];
    }

    /**
     * Step 2 (Google redirected the browser to /api/google/callback): checks the state, exchanges the
     * code, stores the encrypted tokens, then adds the student's upcoming events to the new calendar.
     *
     * @throws GoogleApiException|\InvalidArgumentException
     */
    public function completeAuthorization(string $state, string $code, string $browserNonce): Etudiant
    {
        $key = 'oauth_' . (preg_match('/^[a-f0-9]{64}$/', $state) ? $state : 'invalid');
        $saved = $this->states->getItem($key)->get();
        $this->states->deleteItem($key); // single use, whatever happens next

        if (!\is_array($saved) || !hash_equals($saved['nonce'], hash('sha256', $browserNonce))) {
            throw new \InvalidArgumentException('Demande de connexion Google invalide ou expirée.');
        }
        $etudiant = $this->etudiants->find($saved['etudiant']) ?? throw new \InvalidArgumentException('Étudiant introuvable.');

        $tokens = $this->google->exchangeCode($code, $saved['verifier']);
        if (!\in_array(GoogleCalendarClient::CALENDAR_SCOPE, explode(' ', (string) ($tokens['scope'] ?? '')), true)) {
            // The student unticked "calendar" on the Google consent screen.
            $this->google->revoke($tokens['refresh_token'] ?? $tokens['access_token']);
            throw new \InvalidArgumentException('L’accès à Google Agenda n’a pas été autorisé.');
        }
        if (!\is_string($tokens['refresh_token'] ?? null)) {
            throw new GoogleApiException('Google n’a pas fourni de jeton de rafraîchissement.');
        }

        $refresh = $this->cipher->encrypt($tokens['refresh_token']);
        $email = GoogleCalendarClient::emailFromIdToken($tokens['id_token'] ?? null);
        $link = $this->links->findFor($etudiant);
        if ($link === null) {
            $link = new GoogleCalendarLink($etudiant, $refresh, $email);
            $this->em->persist($link);
        } else {
            // Reconnecting: new tokens, same calendar. (Never revoke the old token here: at Google,
            // revoking one token of a grant revokes the whole grant, i.e. the new token too.)
            // Another Google account → the old calendar id gives 404 and a new calendar is created.
            $link->reconnect($refresh, $email);
        }
        $link->setAccessToken($this->cipher->encrypt($tokens['access_token']), $this->expiry((int) $tokens['expires_in']));
        $this->em->flush();

        foreach ($this->participations->upcomingFor($etudiant) as $participation) {
            if ($this->add($participation) === self::STATUS_NOT_CONNECTED) {
                break; // authorization lost in between: stop
            }
        }

        return $etudiant;
    }

    /** "Déconnecter Google Agenda": deletes the StudyConnect calendar, revokes the authorization, forgets the tokens. */
    public function disconnect(Etudiant $etudiant, bool $revoke = true): void
    {
        $link = $this->links->findFor($etudiant);
        if ($link === null) {
            return;
        }

        if ($revoke) {
            try {
                if ($link->getCalendarId() !== null) {
                    $this->google->deleteCalendar($this->accessToken($link), $link->getCalendarId());
                }
            } catch (GoogleApiException $e) {
                $this->logger->info('Google: calendar not deleted on disconnect', ['etudiant' => $etudiant->getId(), 'error' => $e->getMessage()]);
            }
            try {
                $this->google->revoke($this->cipher->decrypt($link->getRefreshToken()));
            } catch (GoogleApiException) {
                // unreadable token: nothing to revoke
            }
        }

        $this->em->remove($link);
        $this->em->flush();
        $this->participations->clearSyncFor($etudiant);
    }

    // ------------------------------------------------------------------ Sync

    /** After "Je participe" (or the organizer creating the event). */
    public function add(Participation $participation): string
    {
        $evenement = $participation->getEvenement();
        $status = $this->withCalendar($participation->getEtudiant(), function (string $token, string $calendarId) use ($evenement) {
            $this->google->upsertEvent($token, $calendarId, self::eventId($evenement), $this->eventBody($evenement));
        });

        if ($status === self::STATUS_ADDED) {
            $participation->markSynchronise();
            $this->em->flush();
        }

        return $status;
    }

    /** Before "Je ne participe plus" / leaving the group: removes the event from the student's calendar. */
    public function remove(Participation $participation): void
    {
        if (!$participation->isSynchronise()) {
            return;
        }
        $evenement = $participation->getEvenement();
        $this->withCalendar($participation->getEtudiant(), function (string $token, string $calendarId) use ($evenement) {
            $this->google->deleteEvent($token, $calendarId, self::eventId($evenement));
        }, createCalendar: false);
    }

    /** The organizer edited the event: update it in every participant's calendar. */
    public function updateEverywhere(Evenement $evenement): void
    {
        foreach ($evenement->getParticipations() as $participation) {
            if ($participation->isSynchronise()) {
                $this->add($participation);
            }
        }
    }

    /** The event (or its group) is about to be deleted: remove it from every participant's calendar. */
    public function removeEverywhere(Evenement $evenement): void
    {
        foreach ($evenement->getParticipations() as $participation) {
            $this->remove($participation);
        }
    }

    // ------------------------------------------------------------------ internals

    /** Google event id: base32hex characters only (a–v, 0–9), 5 to 1024 long. */
    public static function eventId(Evenement $evenement): string
    {
        return 'sc' . str_pad((string) $evenement->getId(), 6, '0', \STR_PAD_LEFT);
    }

    /**
     * Runs $action with a valid access token and the StudyConnect calendar id.
     * Creates the calendar on first use, and again (once) if the student deleted it.
     */
    private function withCalendar(Etudiant $etudiant, callable $action, bool $createCalendar = true): string
    {
        $link = $this->links->findFor($etudiant);
        if ($link === null || !$this->google->isConfigured()) {
            return self::STATUS_NOT_CONNECTED;
        }

        try {
            $token = $this->accessToken($link);
            for ($attempt = 0; ; ++$attempt) {
                if ($link->getCalendarId() === null) {
                    if (!$createCalendar) {
                        return self::STATUS_ADDED; // no calendar = nothing to remove
                    }
                    $link->setCalendarId($this->google->createCalendar(
                        $token,
                        'StudyConnect',
                        'Événements StudyConnect (ISET Rades) auxquels vous participez. Mis à jour automatiquement.',
                        self::TIME_ZONE,
                    ));
                    $this->em->flush();
                }
                try {
                    $action($token, $link->getCalendarId());

                    return self::STATUS_ADDED;
                } catch (GoogleNotFoundException $e) {
                    if ($attempt > 0) {
                        throw $e;
                    }
                    $link->setCalendarId(null); // calendar deleted by the student: create it again
                    $this->participations->clearSyncFor($etudiant);
                }
            }
        } catch (GoogleAuthRevokedException $e) {
            $this->logger->info('Google: authorization revoked, link removed', ['etudiant' => $etudiant->getId()]);
            $this->disconnect($etudiant, revoke: false);

            return self::STATUS_NOT_CONNECTED;
        } catch (GoogleApiException $e) {
            $this->logger->warning('Google Calendar sync failed', ['etudiant' => $etudiant->getId(), 'error' => $e->getMessage()]);

            return self::STATUS_ERROR;
        }
    }

    /** Cached access token, refreshed one minute before it expires. */
    private function accessToken(GoogleCalendarLink $link): string
    {
        $expires = $link->getAccessTokenExpiresAt();
        if ($link->getAccessToken() !== null && $expires !== null && $expires > new \DateTimeImmutable('+60 seconds')) {
            return $this->cipher->decrypt($link->getAccessToken());
        }

        $tokens = $this->google->refresh($this->cipher->decrypt($link->getRefreshToken()));
        $link->setAccessToken($this->cipher->encrypt($tokens['access_token']), $this->expiry((int) $tokens['expires_in']));
        $this->em->flush();

        return $tokens['access_token'];
    }

    private function expiry(int $seconds): \DateTimeImmutable
    {
        return new \DateTimeImmutable('+' . max(60, $seconds) . ' seconds');
    }

    /** Google Calendar "Event" resource for one of our events. */
    private function eventBody(Evenement $e): array
    {
        $url = rtrim($this->frontendUrl, '/') . '/evenements/' . $e->getId();
        $lines = array_filter([
            $e->getDescription(),
            '',
            $e->getGroupe() !== null ? 'Groupe : ' . $e->getGroupe()->getNom() : 'Événement public StudyConnect',
            $e->getCreateur() !== null ? 'Organisé par : ' . $e->getCreateur()->getPrenom() . ' ' . $e->getCreateur()->getNom() : null,
            $e->getLienVisio() !== null ? 'Lien de la visio : ' . $e->getLienVisio() : null,
            'Voir dans StudyConnect : ' . $url,
        ], fn ($l) => $l !== null);

        return [
            'summary' => '[' . $e->getType()->label() . '] ' . $e->getTitre(),
            'description' => trim(implode("\n", $lines)),
            'location' => $e->getLieu() ?? $e->getLienVisio() ?? '',
            'start' => ['dateTime' => $e->getDebut()->format('Y-m-d\TH:i:s\Z'), 'timeZone' => self::TIME_ZONE],
            'end' => ['dateTime' => $e->getFin()->format('Y-m-d\TH:i:s\Z'), 'timeZone' => self::TIME_ZONE],
            'source' => ['title' => 'StudyConnect', 'url' => $url],
            'reminders' => ['useDefault' => true],
        ];
    }
}
