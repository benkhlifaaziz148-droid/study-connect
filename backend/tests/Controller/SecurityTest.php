<?php

namespace App\Tests\Controller;

use App\Entity\Etudiant;
use App\Entity\ResetPasswordToken;
use App\Tests\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;

/** Security rules that apply to the whole API: access to every route, rate limits, token validity. */
class SecurityTest extends ApiTestCase
{
    /** The only routes that work without being logged in. A new public route must be added here on purpose. */
    private const PUBLIC_ROUTES = ['api_login', 'api_register', 'api_forgot_password', 'api_reset_password', 'api_health', 'api_google_callback'];

    public function testEveryRouteIsProtected(): void
    {
        [, $student] = $this->createStudent();
        $checked = $admin = 0;
        foreach (static::getContainer()->get('router')->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api') || \in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            $uri = preg_replace('/\{\w+\}/', '1', $route->getPath());
            foreach ($route->getMethods() as $method) {
                self::assertSame(401, $this->api($method, $uri, [])[0], "$method $uri without a token");
                ++$checked;
                if (str_starts_with($uri, '/api/admin')) {
                    static::getContainer()->get('cache.rate_limiter')->clear();
                    self::assertSame(403, $this->api($method, $uri, [], $student)[0], "$method $uri as a student");
                    ++$admin;
                }
            }
        }
        self::assertGreaterThan(50, $checked);
        self::assertGreaterThan(15, $admin);
    }

    public function testWrongPasswordsAreLimitedPerAccount(): void
    {
        $this->createStudent();
        $this->createStudent('sami@isetr.tn');
        $login = fn (string $email, string $password) => $this->api('POST', '/api/login', ['email' => $email, 'password' => $password]);

        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(401, $login('yasmine@isetr.tn', 'mauvais')[0]);
        }
        [$status, $data] = $login('yasmine@isetr.tn', self::PASSWORD);
        self::assertSame(429, $status, 'Even the right password has to wait');
        self::assertStringContainsString('Trop de tentatives', $data['message']);
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSame(200, $login('sami@isetr.tn', self::PASSWORD)[0], 'Other accounts are not blocked');
    }

    public function testResetEmailsAreLimitedPerAddress(): void
    {
        $this->createStudent();
        foreach (['yasmine@isetr.tn', 'inconnu@isetr.tn'] as $email) {
            $codes = array_map(fn () => $this->api('POST', '/api/forgot-password', ['email' => $email])[0], range(1, 4));
            self::assertSame([200, 200, 200, 429], $codes, 'Same answers whether the account exists or not');
        }
    }

    public function testResetEmailContainsAWorkingLink(): void
    {
        $this->createStudent();
        $this->api('POST', '/api/forgot-password', ['email' => 'inconnu@isetr.tn']);
        self::assertEmailCount(0);

        $this->api('POST', '/api/forgot-password', ['email' => 'yasmine@isetr.tn']);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'yasmine@isetr.tn');
        self::assertSame(1, preg_match('~/reset-password#token=([0-9a-f]{64})~', $email->getTextBody(), $link));

        $body = ['token' => $link[1], 'password' => 'Nouveau-Rades-2026!'];
        self::assertSame(200, $this->api('POST', '/api/reset-password', $body)[0]);
        self::assertSame(400, $this->api('POST', '/api/reset-password', $body)[0], 'The link works once');
    }

    public function testRequestsAreLimitedPerStudent(): void
    {
        [, $yasmine] = $this->createStudent();
        [, $sami] = $this->createStudent('sami@isetr.tn');

        for ($i = 0; $i < 60; ++$i) {
            self::assertSame(200, $this->api('PUT', '/api/notifications/preferences', ['messages' => true], $yasmine)[0]);
        }
        [$status, $data] = $this->api('PUT', '/api/notifications/preferences', ['messages' => true], $yasmine);
        self::assertSame(429, $status);
        self::assertSame(429, $data['code']);
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));

        self::assertSame(200, $this->api('GET', '/api/me', null, $yasmine)[0], 'Reading still works');
        self::assertSame(200, $this->api('PUT', '/api/notifications/preferences', ['messages' => true], $sami)[0], 'Counted per student');

        $last = 200;
        for ($i = 0; $i < 240 && $last === 200; ++$i) {
            $last = $this->api('GET', '/api/me', null, $sami)[0];
        }
        self::assertSame(429, $last, 'All requests together are limited too');
    }

    public function testPasswordResetEndsEveryOpenSession(): void
    {
        [$id, $old] = $this->createStudent();
        self::assertSame(200, $this->api('GET', '/api/me', null, $old)[0]);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new ResetPasswordToken($em->find(Etudiant::class, $id), hash('sha256', 'lien-recu-par-email'), new \DateTimeImmutable('+30 minutes')));
        $em->flush();
        self::assertSame(200, $this->api('POST', '/api/reset-password', ['token' => 'lien-recu-par-email', 'password' => 'Nouveau-Rades-2026!'])[0]);

        self::assertSame(401, $this->api('GET', '/api/me', null, $old)[0], 'A token issued before the reset is refused');
        [$status, $data] = $this->api('POST', '/api/login', ['email' => 'yasmine@isetr.tn', 'password' => 'Nouveau-Rades-2026!']);
        self::assertSame(200, $status);
        self::assertSame(200, $this->api('GET', '/api/me', null, $data['token'])[0]);
    }
}
