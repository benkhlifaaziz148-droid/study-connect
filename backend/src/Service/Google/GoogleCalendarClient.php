<?php

namespace App\Service\Google;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin client for Google OAuth 2.0 and the Google Calendar REST API v3, on top of Symfony HttpClient
 * (no heavy SDK). It knows nothing about the database: see GoogleCalendarSync for that.
 *
 * OAuth: "authorization code" flow for a web server app + PKCE (S256), offline access (refresh token).
 * Scopes:
 *   - openid email                → the Google address shown in the app ("Connecté : …@gmail.com")
 *   - calendar.app.created        → create ONE secondary calendar "StudyConnect" and manage its events.
 *                                   The app can never read or change the student's other calendars.
 */
class GoogleCalendarClient
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    public const API_URL = 'https://www.googleapis.com/calendar/v3';
    public const CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.app.created';
    public const SCOPES = ['openid', 'email', self::CALENDAR_SCOPE];

    private readonly string $redirectUri;

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire(env: 'default::GOOGLE_CLIENT_ID')] private readonly ?string $clientId,
        #[Autowire(env: 'default::GOOGLE_CLIENT_SECRET')] private readonly ?string $clientSecret,
        #[Autowire(env: 'default::GOOGLE_REDIRECT_URI')] ?string $redirectUri,
        #[Autowire(env: 'FRONTEND_URL')] string $frontendUrl,
    ) {
        // Default: the API callback on the same address as the app (nginx forwards /api to Symfony).
        $this->redirectUri = $redirectUri ?: rtrim($frontendUrl, '/') . '/api/google/callback';
    }

    /** False when GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET are not set: events still work, without Google. */
    public function isConfigured(): bool
    {
        return (string) $this->clientId !== '' && (string) $this->clientSecret !== '';
    }

    public function getRedirectUri(): string
    {
        return $this->redirectUri;
    }

    /** Google consent page URL. prompt=consent so that Google always returns a refresh token. */
    public function authorizationUrl(string $state, string $codeChallenge): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * Authorization code → tokens.
     *
     * @return array{access_token: string, expires_in: int, refresh_token?: string, scope?: string, id_token?: string}
     */
    public function exchangeCode(string $code, string $codeVerifier): array
    {
        return $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $this->redirectUri,
        ]);
    }

    /** @return array{access_token: string, expires_in: int} */
    public function refresh(string $refreshToken): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    /** Revokes the authorization at Google (best effort: an already revoked token is fine). */
    public function revoke(string $token): void
    {
        try {
            $this->http->request('POST', self::REVOKE_URL, ['body' => ['token' => $token], 'timeout' => 5])->getStatusCode();
        } catch (HttpException) {
            // Nothing else to do: the link is deleted on our side anyway.
        }
    }

    /**
     * Email from the id_token. It was received directly from Google's token endpoint over TLS,
     * so (OpenID Connect Core §3.1.3.7) its signature does not need to be checked again.
     */
    public static function emailFromIdToken(?string $idToken): ?string
    {
        $parts = explode('.', (string) $idToken);
        if (\count($parts) !== 3) {
            return null;
        }
        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), false), true);

        return \is_array($payload) && \is_string($payload['email'] ?? null) ? $payload['email'] : null;
    }

    /** Creates the "StudyConnect" secondary calendar; returns its id. */
    public function createCalendar(string $accessToken, string $summary, string $description, string $timeZone): string
    {
        $data = $this->api('POST', '/calendars', $accessToken, ['summary' => $summary, 'description' => $description, 'timeZone' => $timeZone]);

        return (string) ($data['id'] ?? throw new GoogleApiException('Réponse Google sans identifiant de calendrier.'));
    }

    public function deleteCalendar(string $accessToken, string $calendarId): void
    {
        $this->api('DELETE', '/calendars/' . rawurlencode($calendarId), $accessToken, null, [404, 410]);
    }

    /**
     * Creates or updates an event with OUR id (deterministic: "sc" + event id). Inserting the same id twice
     * returns 409 (also for an event deleted earlier, which Google keeps as "cancelled"): then we update it,
     * with status "confirmed" to bring it back.
     *
     * @throws GoogleNotFoundException when the calendar no longer exists (deleted by the student)
     */
    public function upsertEvent(string $accessToken, string $calendarId, string $eventId, array $body): void
    {
        $base = '/calendars/' . rawurlencode($calendarId) . '/events';
        $body = ['id' => $eventId, 'status' => 'confirmed'] + $body;

        try {
            $this->api('POST', $base, $accessToken, $body);
        } catch (GoogleApiException $e) {
            if ($e->getStatus() !== 409) {
                throw $e;
            }
            $this->api('PUT', $base . '/' . rawurlencode($eventId), $accessToken, $body);
        }
    }

    public function deleteEvent(string $accessToken, string $calendarId, string $eventId): void
    {
        $this->api('DELETE', '/calendars/' . rawurlencode($calendarId) . '/events/' . rawurlencode($eventId), $accessToken, null, [404, 410]);
    }

    // ---------------------------------------------------------------------

    private function token(array $params): array
    {
        if (!$this->isConfigured()) {
            throw new GoogleApiException('Google Agenda n’est pas configuré sur ce serveur.');
        }

        try {
            $response = $this->http->request('POST', self::TOKEN_URL, [
                'body' => $params + ['client_id' => $this->clientId, 'client_secret' => $this->clientSecret],
                'timeout' => 10,
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (HttpException $e) {
            throw new GoogleApiException('Google est injoignable.', 0, $e);
        }

        if ($status >= 400) {
            // invalid_grant = refresh token revoked/expired, or authorization code already used/expired.
            if (($data['error'] ?? null) === 'invalid_grant') {
                throw new GoogleAuthRevokedException('Autorisation Google expirée ou retirée.', $status);
            }
            throw new GoogleApiException('Google a refusé la demande de jeton (' . ($data['error'] ?? $status) . ').', $status);
        }
        if (!\is_string($data['access_token'] ?? null)) {
            throw new GoogleApiException('Réponse Google sans jeton d’accès.');
        }

        return $data;
    }

    /** @param int[] $okStatuses extra statuses treated as success (e.g. 404 on delete = already gone) */
    private function api(string $method, string $path, string $accessToken, ?array $json = null, array $okStatuses = []): array
    {
        $options = ['auth_bearer' => $accessToken, 'timeout' => 10];
        if ($json !== null) {
            $options['json'] = $json;
        }

        try {
            $response = $this->http->request($method, self::API_URL . $path, $options);
            $status = $response->getStatusCode();
            if (\in_array($status, $okStatuses, true)) {
                return [];
            }
            $data = $status === 204 ? [] : $response->toArray(false);
        } catch (HttpException $e) {
            throw new GoogleApiException('Google Agenda est injoignable.', 0, $e);
        }

        return match (true) {
            $status === 401 => throw new GoogleAuthRevokedException('Autorisation Google refusée.', 401),
            $status === 404, $status === 410 => throw new GoogleNotFoundException('Élément introuvable dans Google Agenda.', $status),
            $status >= 400 => throw new GoogleApiException('Erreur Google Agenda : ' . ($data['error']['message'] ?? $status), $status),
            default => $data,
        };
    }
}
