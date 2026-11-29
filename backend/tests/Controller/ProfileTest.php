<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;

/** Module 2 – Profil utilisateur (modifierProfil, profil public, changerPhoto). */
final class ProfileTest extends ApiTestCase
{
    private function validProfile(array $overrides = []): array
    {
        return array_merge([
            'prenom' => 'Yasmine',
            'nom' => 'Ben Salah',
            'filiere' => 'MPDAM',
            'annee' => 'M2',
            'biographie' => '  Étudiante passionnée de web.  ',
            'competences' => ['Symfony', 'react', 'React', '  Docker  ', ''],
        ], $overrides);
    }

    public function testUpdateProfileNormalizesSkillsAndBio(): void
    {
        [, $token] = $this->createStudent();

        [$status, $data] = $this->api('PUT', '/api/me', $this->validProfile(), $token);

        self::assertSame(200, $status);
        self::assertSame('M2', $data['annee']);
        self::assertSame('Étudiante passionnée de web.', $data['biographie'], 'Bio is trimmed');
        // Trimmed, empty removed, case-insensitive duplicate "React" removed (first spelling kept).
        self::assertSame(['Symfony', 'react', 'Docker'], $data['competences']);

        // Persisted: GET /api/me returns the same values.
        [, $me] = $this->api('GET', '/api/me', token: $token);
        self::assertSame(['Symfony', 'react', 'Docker'], $me['competences']);
    }

    public function testUpdateProfileRejectsInvalidData(): void
    {
        [, $token] = $this->createStudent();

        [$status, $data] = $this->api('PUT', '/api/me', $this->validProfile([
            'prenom' => '',
            'biographie' => str_repeat('a', 501),
            'competences' => ['<script>', str_repeat('b', 31)],
        ]), $token);

        self::assertSame(422, $status);
        $paths = array_column($data['violations'], 'propertyPath');
        self::assertContains('prenom', $paths);
        self::assertContains('biographie', $paths);
        self::assertContains('competences[0]', $paths, 'Forbidden characters');
        self::assertContains('competences[1]', $paths, 'Too long');

        // More than 15 skills.
        [$status] = $this->api('PUT', '/api/me', $this->validProfile([
            'competences' => array_map(fn (int $i) => "Skill $i", range(1, 16)),
        ]), $token);
        self::assertSame(422, $status);
    }

    public function testPublicProfileIsVisibleToMembersWithoutEmail(): void
    {
        [$yasmineId] = $this->createStudent('yasmine@isetr.tn');
        [, $samiToken] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);

        [$status, $data] = $this->api('GET', "/api/etudiants/$yasmineId", token: $samiToken);
        self::assertSame(200, $status);
        self::assertSame('Yasmine', $data['prenom']);
        self::assertArrayHasKey('competences', $data);
        self::assertArrayHasKey('createdAt', $data);
        self::assertArrayNotHasKey('email', $data, 'The email is private');

        [$status] = $this->api('GET', "/api/etudiants/$yasmineId");
        self::assertSame(401, $status, 'Members only');

        [$status] = $this->api('GET', '/api/etudiants/999999', token: $samiToken);
        self::assertSame(404, $status);
    }

    public function testPhotoUploadValidatesTheRealFileContent(): void
    {
        [, $token] = $this->createStudent();
        [, $before] = $this->api('GET', '/api/me', token: $token);

        // A text file renamed .png is refused.
        [$status, $data] = $this->multipart('/api/me/photo', [], ['photo' => $this->makeFakePhoto()], $token);
        self::assertSame(422, $status);
        self::assertSame('photo', $data['violations'][0]['propertyPath']);

        // Too small to be a usable photo.
        [$status] = $this->multipart('/api/me/photo', [], ['photo' => $this->makePhoto(50, 50)], $token);
        self::assertSame(422, $status);

        // A real image replaces the old photo.
        [$status, $data] = $this->multipart('/api/me/photo', [], ['photo' => $this->makePhoto(800, 500)], $token);
        self::assertSame(200, $status);
        self::assertNotSame($before['photo'], $data['photo']);
        self::assertStringStartsWith('/uploads/photos/', $data['photo']);
    }
}
