<?php

namespace App\Tests\Controller;

use App\Repository\EtudiantRepository;
use App\Tests\ApiTestCase;

/** Module 1 – Authentification (sInscrire, seConnecter, JWT). */
final class AuthTest extends ApiTestCase
{
    public function testRegisterWithoutPhotoIsRejected(): void
    {
        [$status, $data] = $this->multipart('/api/register', $this->registrationFields());

        self::assertSame(422, $status);
        self::assertSame('photo', $data['violations'][0]['propertyPath']);
        // No account was created.
        self::assertSame(0, static::getContainer()->get(EtudiantRepository::class)->count([]));
    }

    public function testRegisterCreatesAccountWithHashedPasswordAndPhoto(): void
    {
        [$status, $data] = $this->multipart(
            '/api/register',
            $this->registrationFields(['email' => '  Yasmine@ISETR.tn ']),
            ['photo' => $this->makePhoto(900, 600)],
        );

        self::assertSame(201, $status);
        self::assertNotEmpty($data['token']);
        self::assertSame('yasmine@isetr.tn', $data['etudiant']['email'], 'Email is normalized');
        self::assertStringStartsWith('/uploads/photos/', $data['etudiant']['photo']);
        self::assertArrayNotHasKey('motDePasse', $data['etudiant']);

        $etudiant = static::getContainer()->get(EtudiantRepository::class)->findOneBy(['email' => 'yasmine@isetr.tn']);
        self::assertNotSame(self::PASSWORD, $etudiant->getPassword(), 'Password is stored hashed');
        self::assertTrue(password_verify(self::PASSWORD, $etudiant->getPassword()));

        // The stored photo was resized to exactly 400x400.
        [$width, $height] = getimagesize(static::getContainer()->getParameter('kernel.project_dir') . '/public' . $data['etudiant']['photo']);
        self::assertSame([400, 400], [$width, $height]);
    }

    public function testLoginReturnsJwtOnlyWithValidCredentials(): void
    {
        $this->createStudent('sami@isetr.tn');

        [$status, $data] = $this->api('POST', '/api/login', ['email' => 'sami@isetr.tn', 'password' => self::PASSWORD]);
        self::assertSame(200, $status);
        self::assertCount(3, explode('.', $data['token']), 'A JWT has 3 parts');

        [$status] = $this->api('POST', '/api/login', ['email' => 'sami@isetr.tn', 'password' => 'Wrong-Password-1!']);
        self::assertSame(401, $status);
    }

    public function testPublicEndpointsIgnoreAnExpiredToken(): void
    {
        $expired = 'eyJhbGciOiJSUzI1NiJ9.eyJleHAiOjF9.eA'; // {"exp": 1}
        self::assertSame(401, $this->api('GET', '/api/me', null, $expired)[0]);

        $this->createStudent();
        self::assertSame(200, $this->api('POST', '/api/forgot-password', ['email' => 'yasmine@isetr.tn'], $expired)[0]);
        self::assertSame(422, $this->api('POST', '/api/reset-password', [], $expired)[0], 'Validated, not refused');
        self::assertSame(422, $this->api('POST', '/api/register', [], $expired)[0], 'Validated, not refused');
        self::assertSame(200, $this->api('GET', '/api/health', null, $expired)[0]);
    }

    public function testMeRequiresAValidToken(): void
    {
        [, $token] = $this->createStudent('ines@isetr.tn');

        [$status] = $this->api('GET', '/api/me');
        self::assertSame(401, $status, 'No token');

        [$status] = $this->api('GET', '/api/me', token: 'not.a.jwt');
        self::assertSame(401, $status, 'Forged token');

        [$status, $data] = $this->api('GET', '/api/me', token: $token);
        self::assertSame(200, $status);
        self::assertSame('ines@isetr.tn', $data['email']);
    }
}
