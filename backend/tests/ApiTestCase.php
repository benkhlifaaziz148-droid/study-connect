<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Base class for API tests: every test starts with an empty "app_test" database
 * and gets helpers to call the API like the React frontend does.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected const PASSWORD = 'Test-Rades-2026!';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        // Fresh schema for each test → tests are independent from each other.
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        // Anti-spam counters start at zero (ids restart at 1 in every test).
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::getContainer()->get('cache.google_oauth')->clear();
        Support\FakeGoogleApi::reset();
    }

    /** JSON request; returns [status code, decoded body]. */
    protected function api(string $method, string $uri, ?array $body = null, ?string $token = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }

        $this->client->request($method, $uri, [], [], $server, $body !== null ? json_encode($body) : null);

        return $this->decode();
    }

    /** multipart/form-data request (registration, photo upload). */
    protected function multipart(string $uri, array $fields, array $files = [], ?string $token = null): array
    {
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }

        $this->client->request('POST', $uri, $fields, $files, $server);

        return $this->decode();
    }

    /** A real PNG generated with GD (like a photo picked by the student). */
    protected function makePhoto(int $width = 300, int $height = 300): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'photo') . '.png';
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 252, 211, 77));
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, 'photo.png', 'image/png', null, true);
    }

    /** A text file pretending to be a PNG (to test MIME validation). */
    protected function makeFakePhoto(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'fake') . '.png';
        file_put_contents($path, 'this is not an image');

        return new UploadedFile($path, 'fake.png', 'image/png', null, true);
    }

    /** Valid registration fields, overridable. */
    protected function registrationFields(array $overrides = []): array
    {
        return array_merge([
            'prenom' => 'Yasmine',
            'nom' => 'Ben Salah',
            'email' => 'yasmine@isetr.tn',
            'password' => self::PASSWORD,
            'filiere' => 'MPDAM',
            'annee' => 'M1',
        ], $overrides);
    }

    /** Registers a student (with photo) and returns [id, token]. */
    protected function createStudent(string $email = 'yasmine@isetr.tn', array $overrides = []): array
    {
        [$status, $data] = $this->multipart(
            '/api/register',
            $this->registrationFields(['email' => $email] + $overrides),
            ['photo' => $this->makePhoto()],
        );
        self::assertSame(201, $status, 'Registration failed: ' . json_encode($data));

        return [$data['etudiant']['id'], $data['token']];
    }

    private function decode(): array
    {
        $response = $this->client->getResponse();
        $content = (string) $response->getContent();

        return [$response->getStatusCode(), $content !== '' ? json_decode($content, true) : null];
    }
}
