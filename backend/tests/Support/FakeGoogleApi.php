<?php

namespace App\Tests\Support;

use App\Service\Google\GoogleCalendarClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Fake Google (OAuth token endpoint + Calendar API v3) answering every HttpClient request in tests
 * (framework.http_client.mock_response_factory, when@test). It keeps the calendars/events in memory
 * like Google would, and records every request so tests can check what was sent.
 * Static: the state survives the kernel reboot between test requests.
 */
final class FakeGoogleApi
{
    public const EMAIL = 'yasmine.google@gmail.com';
    public const REFRESH_TOKEN = 'fake-refresh-token-1/abcdef';

    /** @var list<array{method: string, url: string, path: string, body: array, auth: ?string}> */
    public static array $requests = [];

    /** @var array<string, array<string, array>> calendarId → eventId → event */
    public static array $calendars = [];

    public static bool $refreshRevoked = false;
    public static bool $grantCalendarScope = true;
    public static bool $calendarApiDown = false;
    private static int $tokens = 0;
    private static int $calendarIds = 0;

    public static function reset(): void
    {
        self::$requests = [];
        self::$calendars = [];
        self::$refreshRevoked = false;
        self::$grantCalendarScope = true;
        self::$calendarApiDown = false;
        self::$tokens = 0;
        self::$calendarIds = 0;
    }

    /** Requests to the Calendar API, as "METHOD /path" (e.g. "POST /calendars/cal-1/events"). */
    public static function calendarCalls(): array
    {
        return array_values(array_map(
            fn ($r) => $r['method'] . ' ' . $r['path'],
            array_filter(self::$requests, fn ($r) => str_starts_with($r['url'], GoogleCalendarClient::API_URL)),
        ));
    }

    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $body = [];
        if (\is_string($options['body'] ?? null) && $options['body'] !== '') {
            $body = json_decode($options['body'], true) ?? (static function (string $raw) {
                parse_str($raw, $out);

                return $out;
            })($options['body']);
        }
        $auth = $options['normalized_headers']['authorization'][0] ?? null;
        $path = str_starts_with($url, GoogleCalendarClient::API_URL) ? rawurldecode(substr($url, \strlen(GoogleCalendarClient::API_URL))) : parse_url($url, \PHP_URL_PATH);
        self::$requests[] = ['method' => $method, 'url' => $url, 'path' => $path, 'body' => $body, 'auth' => $auth];

        return match (true) {
            $url === GoogleCalendarClient::TOKEN_URL => $this->token($body),
            $url === GoogleCalendarClient::REVOKE_URL => self::json([]),
            str_starts_with($url, GoogleCalendarClient::API_URL) => $this->calendar($method, $path, $body),
            default => new MockResponse('', ['http_code' => 404]),
        };
    }

    private function token(array $body): MockResponse
    {
        if (($body['client_id'] ?? null) !== 'test-client.apps.googleusercontent.com' || ($body['client_secret'] ?? null) !== 'test-secret') {
            return self::json(['error' => 'invalid_client'], 401);
        }

        if (($body['grant_type'] ?? null) === 'authorization_code') {
            if (($body['code'] ?? null) !== 'good-code' || \strlen((string) ($body['code_verifier'] ?? '')) < 43) {
                return self::json(['error' => 'invalid_grant'], 400);
            }
            $scope = 'openid https://www.googleapis.com/auth/userinfo.email' . (self::$grantCalendarScope ? ' ' . GoogleCalendarClient::CALENDAR_SCOPE : '');
            $payload = rtrim(strtr(base64_encode(json_encode(['email' => self::EMAIL, 'sub' => '1234'])), '+/', '-_'), '=');

            return self::json([
                'access_token' => 'access-' . ++self::$tokens,
                'expires_in' => 3599,
                'refresh_token' => self::REFRESH_TOKEN,
                'scope' => $scope,
                'token_type' => 'Bearer',
                'id_token' => 'eyJhbGciOiJSUzI1NiJ9.' . $payload . '.signature',
            ]);
        }

        if (($body['grant_type'] ?? null) === 'refresh_token') {
            if (self::$refreshRevoked || ($body['refresh_token'] ?? null) !== self::REFRESH_TOKEN) {
                return self::json(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400);
            }

            return self::json(['access_token' => 'access-' . ++self::$tokens, 'expires_in' => 3599]);
        }

        return self::json(['error' => 'unsupported_grant_type'], 400);
    }

    private function calendar(string $method, string $path, array $body): MockResponse
    {
        if (self::$calendarApiDown) {
            return self::json(['error' => ['message' => 'Backend Error']], 503);
        }

        if ($method === 'POST' && $path === '/calendars') {
            $id = 'cal-' . ++self::$calendarIds . '@group.calendar.google.com';
            self::$calendars[$id] = [];

            return self::json(['id' => $id, 'summary' => $body['summary'] ?? '']);
        }

        if (!preg_match('#^/calendars/([^/]+)(?:/events(?:/([^/]+))?)?$#', $path, $m)) {
            return self::json(['error' => ['message' => 'Not Found']], 404);
        }
        $calendarId = $m[1];
        $eventId = $m[2] ?? null;
        $isEvents = str_contains($path, '/events');

        if (!isset(self::$calendars[$calendarId])) {
            return self::json(['error' => ['message' => 'Not Found']], 404);
        }

        if (!$isEvents && $method === 'DELETE') {
            unset(self::$calendars[$calendarId]);

            return new MockResponse('', ['http_code' => 204]);
        }

        return match ($method) {
            'POST' => isset(self::$calendars[$calendarId][$body['id'] ?? '']) // Google keeps deleted ids (cancelled)
                ? self::json(['error' => ['message' => 'The requested identifier already exists.']], 409)
                : self::store($calendarId, $body['id'], $body),
            'PUT' => self::store($calendarId, (string) $eventId, $body),
            'DELETE' => self::cancel($calendarId, (string) $eventId),
            default => self::json([], 405),
        };
    }

    private static function store(string $calendarId, string $eventId, array $body): MockResponse
    {
        self::$calendars[$calendarId][$eventId] = $body;

        return self::json($body + ['htmlLink' => 'https://calendar.google.com/event?eid=' . $eventId]);
    }

    private static function cancel(string $calendarId, string $eventId): MockResponse
    {
        if (!isset(self::$calendars[$calendarId][$eventId])) {
            return self::json(['error' => ['message' => 'Not Found']], 404);
        }
        self::$calendars[$calendarId][$eventId]['status'] = 'cancelled';

        return new MockResponse('', ['http_code' => 204]);
    }

    private static function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}
