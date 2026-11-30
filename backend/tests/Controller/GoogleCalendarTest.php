<?php

namespace App\Tests\Controller;

use App\Entity\GoogleCalendarLink;
use App\Service\Google\GoogleCalendarClient;
use App\Tests\ApiTestCase;
use App\Tests\Support\FakeGoogleApi;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Google Agenda synchronisation (OAuth 2.0 + Calendar API), against FakeGoogleApi:
 * secure connection flow, encrypted tokens, events added/updated/removed, disconnection, revoked access.
 */
final class GoogleCalendarTest extends ApiTestCase
{
    private function at(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.000\Z');
    }

    private function createEvent(string $token, array $overrides = []): array
    {
        return $this->api('POST', '/api/evenements', $overrides + [
            'titre' => 'Révision Symfony',
            'type' => 'REVISION',
            'debut' => $this->at('+2 days 14:00'),
            'fin' => $this->at('+2 days 16:00'),
            'lieu' => 'Salle B12',
        ], $token)[1];
    }

    /** Step 1: returns the "state" from the Google URL (the cookie stays in the test browser). */
    private function startConnection(string $token): string
    {
        [$status, $data] = $this->api('POST', '/api/google/connexion', null, $token);
        self::assertSame(200, $status, json_encode($data));
        parse_str((string) parse_url($data['url'], \PHP_URL_QUERY), $query);

        return $query['state'];
    }

    /** Step 2: Google sends the browser back. Returns the "google=" result of the redirect to the app. */
    private function googleCallback(array $query): string
    {
        $this->client->request('GET', '/api/google/callback?' . http_build_query($query));
        $response = $this->client->getResponse();
        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith('http://localhost:8080/evenements?google=', (string) $response->headers->get('Location'));

        return substr((string) $response->headers->get('Location'), \strlen('http://localhost:8080/evenements?google='));
    }

    private function connect(string $token): void
    {
        self::assertSame('connecte', $this->googleCallback(['state' => $this->startConnection($token), 'code' => 'good-code']));
    }

    public function testConnectionUrlUsesStatePkceAndTheNarrowCalendarScope(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');

        [, $status] = $this->api('GET', '/api/google', null, $yasmine);
        self::assertSame(['configure' => true, 'connecte' => false, 'email' => null, 'connecteLe' => null], $status);

        [, $data] = $this->api('POST', '/api/google/connexion', null, $yasmine);
        self::assertStringStartsWith(GoogleCalendarClient::AUTH_URL . '?', $data['url']);
        parse_str((string) parse_url($data['url'], \PHP_URL_QUERY), $q);
        self::assertSame('test-client.apps.googleusercontent.com', $q['client_id']);
        self::assertSame('http://localhost:8080/api/google/callback', $q['redirect_uri']);
        self::assertSame('openid email https://www.googleapis.com/auth/calendar.app.created', $q['scope'], 'Never full access to the student\'s calendars');
        self::assertSame('offline', $q['access_type']);
        self::assertSame('S256', $q['code_challenge_method']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $q['state']);

        $cookie = $this->client->getCookieJar()->get('sc_google_oauth', '/api/google');
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', strtolower((string) $cookie->getSameSite()));
    }

    public function testCallbackNeedsTheSameBrowserAndAStateUsableOnce(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');

        // Link opened in another browser (no cookie): refused, and the state is burnt.
        $state = $this->startConnection($yasmine);
        $this->client->getCookieJar()->clear();
        self::assertSame('erreur', $this->googleCallback(['state' => $state, 'code' => 'good-code']));

        $state = $this->startConnection($yasmine);
        self::assertSame('erreur', $this->googleCallback(['state' => str_repeat('a', 64), 'code' => 'good-code']), 'Unknown state');

        $state = $this->startConnection($yasmine);
        self::assertSame('connecte', $this->googleCallback(['state' => $state, 'code' => 'good-code']));
        $this->startConnection($yasmine); // new cookie
        self::assertSame('erreur', $this->googleCallback(['state' => $state, 'code' => 'good-code']), 'Replay of a used state');

        // "Annuler" on the Google page, or calendar access unticked.
        $state = $this->startConnection($yasmine);
        self::assertSame('refuse', $this->googleCallback(['state' => $state, 'error' => 'access_denied']));
    }

    public function testCalendarScopeUntickedIsRefused(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        FakeGoogleApi::$grantCalendarScope = false;

        self::assertSame('erreur', $this->googleCallback(['state' => $this->startConnection($yasmine), 'code' => 'good-code']));
        self::assertFalse($this->api('GET', '/api/google', null, $yasmine)[1]['connecte']);
        self::assertContains(GoogleCalendarClient::REVOKE_URL, array_column(FakeGoogleApi::$requests, 'url'), 'Partial grant revoked');
    }

    public function testEventsFollowTheStudentIntoGoogleAgenda(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $before = $this->createEvent($sami, ['titre' => 'Atelier Docker', 'type' => 'ATELIER']);
        $this->api('POST', "/api/evenements/{$before['id']}/participation", null, $yasmine);

        // Connecting: calendar "StudyConnect" created, the upcoming event already joined is added.
        $this->connect($yasmine);
        [, $status] = $this->api('GET', '/api/google', null, $yasmine);
        self::assertTrue($status['connecte']);
        self::assertSame(FakeGoogleApi::EMAIL, $status['email']);

        $calendarId = 'cal-1@group.calendar.google.com';
        self::assertSame(['POST /calendars', "POST /calendars/$calendarId/events"], FakeGoogleApi::calendarCalls());
        $sent = FakeGoogleApi::$calendars[$calendarId]['sc' . str_pad((string) $before['id'], 6, '0', \STR_PAD_LEFT)];
        self::assertSame('[Atelier] Atelier Docker', $sent['summary']);
        self::assertSame('Salle B12', $sent['location']);
        self::assertSame(substr($before['debut'], 0, 19) . 'Z', $sent['start']['dateTime']);
        self::assertStringContainsString('http://localhost:8080/evenements/' . $before['id'], $sent['description']);
        self::assertTrue($this->api('GET', "/api/evenements/{$before['id']}", null, $yasmine)[1]['dansGoogleAgenda']);

        // Tokens are stored encrypted.
        $link = static::getContainer()->get(EntityManagerInterface::class)->getRepository(GoogleCalendarLink::class)->findOneBy([]);
        self::assertStringNotContainsString(FakeGoogleApi::REFRESH_TOKEN, $link->getRefreshToken());
        self::assertStringNotContainsString('access-', (string) $link->getAccessToken());

        // Creating an event: added at once (the organizer takes part).
        $mine = $this->createEvent($yasmine, ['titre' => 'Soutenance blanche', 'type' => 'SOUTENANCE']);
        self::assertSame('ajoute', $mine['synchronisation']);
        $googleId = 'sc' . str_pad((string) $mine['id'], 6, '0', \STR_PAD_LEFT);
        self::assertArrayHasKey($googleId, FakeGoogleApi::$calendars[$calendarId]);

        // Edited by the organizer → updated in the participant's calendar (same Google id: 409 then PUT).
        $this->api('PUT', "/api/evenements/{$mine['id']}", ['titre' => 'Soutenance blanche (salle changée)', 'type' => 'SOUTENANCE', 'debut' => $mine['debut'], 'fin' => $mine['fin'], 'lieu' => 'Amphi A'], $yasmine);
        self::assertSame('[Soutenance] Soutenance blanche (salle changée)', FakeGoogleApi::$calendars[$calendarId][$googleId]['summary']);
        self::assertSame('Amphi A', FakeGoogleApi::$calendars[$calendarId][$googleId]['location']);

        // "Je ne participe plus" → removed from Google; joining again brings it back.
        $this->api('DELETE', "/api/evenements/{$before['id']}/participation", null, $yasmine);
        $beforeId = 'sc' . str_pad((string) $before['id'], 6, '0', \STR_PAD_LEFT);
        self::assertSame('cancelled', FakeGoogleApi::$calendars[$calendarId][$beforeId]['status']);
        [, $data] = $this->api('POST', "/api/evenements/{$before['id']}/participation", null, $yasmine);
        self::assertSame('ajoute', $data['synchronisation']);
        self::assertSame('confirmed', FakeGoogleApi::$calendars[$calendarId][$beforeId]['status']);

        // Deleted by its organizer → removed from every participant's calendar.
        $this->api('DELETE', "/api/evenements/{$before['id']}", null, $sami);
        self::assertSame('cancelled', FakeGoogleApi::$calendars[$calendarId][$beforeId]['status']);

        // Every Calendar API call carries the (decrypted) access token.
        foreach (array_filter(FakeGoogleApi::$requests, fn ($r) => str_starts_with($r['url'], GoogleCalendarClient::API_URL)) as $r) {
            self::assertMatchesRegularExpression('/^Authorization: Bearer access-\d+$/', (string) $r['auth']);
        }
    }

    public function testDisconnectDeletesTheCalendarAndRevokesAccess(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $event = $this->createEvent($yasmine);
        $this->connect($yasmine);
        self::assertTrue($this->api('GET', "/api/evenements/{$event['id']}", null, $yasmine)[1]['dansGoogleAgenda']);

        self::assertSame(204, $this->api('DELETE', '/api/google', null, $yasmine)[0]);

        self::assertSame([], FakeGoogleApi::$calendars, 'Calendar "StudyConnect" deleted');
        $revoke = array_values(array_filter(FakeGoogleApi::$requests, fn ($r) => $r['url'] === GoogleCalendarClient::REVOKE_URL));
        self::assertSame(FakeGoogleApi::REFRESH_TOKEN, $revoke[0]['body']['token']);
        self::assertFalse($this->api('GET', '/api/google', null, $yasmine)[1]['connecte']);
        self::assertFalse($this->api('GET', "/api/evenements/{$event['id']}", null, $yasmine)[1]['dansGoogleAgenda']);
    }

    public function testGoogleProblemsNeverBlockStudyConnect(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $this->connect($yasmine);

        // Google down: the registration works, the app reports the error and can retry.
        FakeGoogleApi::$calendarApiDown = true;
        $event = $this->createEvent($sami);
        [$status, $data] = $this->api('POST', "/api/evenements/{$event['id']}/participation", null, $yasmine);
        self::assertSame(200, $status);
        self::assertTrue($data['participe']);
        self::assertSame('erreur', $data['synchronisation']);
        self::assertFalse($data['dansGoogleAgenda']);

        FakeGoogleApi::$calendarApiDown = false;
        [, $data] = $this->api('POST', "/api/evenements/{$event['id']}/google", null, $yasmine);
        self::assertSame('ajoute', $data['synchronisation']);

        // The student removed StudyConnect's access in their Google account: link dropped, still no error.
        $link = static::getContainer()->get(EntityManagerInterface::class)->getRepository(GoogleCalendarLink::class)->findOneBy([]);
        $link->setAccessToken($link->getAccessToken(), new \DateTimeImmutable('-1 hour')); // force a refresh
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        FakeGoogleApi::$refreshRevoked = true;

        $other = $this->createEvent($sami, ['titre' => 'Atelier Git']);
        [$status, $data] = $this->api('POST', "/api/evenements/{$other['id']}/participation", null, $yasmine);
        self::assertSame(200, $status);
        self::assertSame('non_connecte', $data['synchronisation']);
        self::assertFalse($this->api('GET', '/api/google', null, $yasmine)[1]['connecte']);
    }

    public function testCalendarDeletedByTheStudentIsCreatedAgain(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $this->connect($yasmine);
        $this->createEvent($yasmine);
        FakeGoogleApi::$calendars = []; // deleted in Google Agenda

        $event = $this->createEvent($yasmine, ['titre' => 'Atelier Git']);
        self::assertSame('ajoute', $event['synchronisation']);
        self::assertArrayHasKey('cal-2@group.calendar.google.com', FakeGoogleApi::$calendars);
    }

    public function testStudentWhoNeverConnectedSendsNothingToGoogle(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $event = $this->createEvent($yasmine);
        self::assertSame('non_connecte', $event['synchronisation']);
        self::assertSame([], FakeGoogleApi::$requests, 'Nothing sent to Google for a student who never connected');
    }
}
