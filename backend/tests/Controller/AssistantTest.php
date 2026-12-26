<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;
use App\Tests\Support\RecordingAssistantClient as Assistant;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** AI assistant: only the documents of my groups, kept in step with the resources. */
final class AssistantTest extends ApiTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Assistant::reset();
    }

    private function group(string $token, string $name = 'Projet Web'): int
    {
        return $this->api('POST', '/api/groupes', ['nom' => $name, 'quota' => 6, 'tags' => []], $token)[1]['id'];
    }

    private function share(int $groupId, string $token, string $titre = 'Cours'): int
    {
        $path = tempnam(sys_get_temp_dir(), 'res');
        file_put_contents($path, self::PDF);
        [$status, $r] = $this->multipart("/api/groupes/$groupId/ressources", ['titre' => $titre, 'type' => 'DOCUMENT'], ['fichier' => new UploadedFile($path, 'cours.pdf', null, null, true)], $token);
        self::assertSame(201, $status);

        return $r['id'];
    }

    private function ask(string $token, array $scope = []): array
    {
        return $this->api('POST', '/api/assistant/questions', ['question' => 'Qui a créé Symfony ?'] + $scope, $token);
    }

    public function testQuestionsOnlyReachTheDocumentsOfMyGroups(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $web = $this->group($yasmine);
        $private = $this->group($sami, 'Groupe de Sami');
        $mine = $this->share($web, $yasmine, 'Cours Symfony');
        $secret = $this->share($private, $sami, 'Secret');

        // Even if the AI service returned another document, it is never shown.
        Assistant::$sources = [['number' => 1, 'document' => $mine, 'page' => 3], ['number' => 2, 'document' => $secret, 'page' => 1]];
        [$status, $data] = $this->ask($yasmine);
        self::assertSame(200, $status);
        self::assertSame([$mine], Assistant::$asked[0]['documents']);
        self::assertSame(['reponse' => 'Réponse [1].', 'sources' => [['numero' => 1, 'ressource' => ['id' => $mine, 'titre' => 'Cours Symfony'], 'page' => 3]]], $data);

        self::assertSame(403, $this->ask($yasmine, ['groupe' => $private])[0]);
        self::assertSame(403, $this->ask($yasmine, ['ressource' => $secret])[0]);
        self::assertSame(404, $this->ask($yasmine, ['ressource' => 9999])[0]);
        self::assertSame(403, $this->api('GET', "/api/assistant?groupe=$private", null, $yasmine)[0]);
        self::assertSame(401, $this->api('POST', '/api/assistant/questions', ['question' => 'x'])[0]);
        self::assertCount(1, Assistant::$asked);
    }

    public function testLeavingAGroupRemovesAccessImmediately(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $web = $this->group($yasmine);
        $this->api('POST', "/api/groupes/$web/rejoindre", null, $sami);
        $id = $this->share($web, $yasmine);

        self::assertSame(200, $this->ask($sami)[0]);
        self::assertSame([$id], Assistant::$asked[0]['documents']);
        self::assertLessThan(300, $this->api('POST', "/api/groupes/$web/quitter", null, $sami)[0]);
        self::assertSame(200, $this->ask($sami)[0], 'Still answers, from general knowledge');
        self::assertSame([], end(Assistant::$asked)['documents'], 'No document left');
    }

    public function testDeletedDocumentsLeaveTheAssistant(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $web = $this->group($yasmine);
        $first = $this->share($web, $yasmine);
        $second = $this->share($web, $yasmine);
        self::assertSame([$first, $second], array_keys(Assistant::$documents));

        $this->api('DELETE', "/api/ressources/$first", null, $yasmine);
        self::assertSame([$second], array_keys(Assistant::$documents));
        self::assertSame(204, $this->api('DELETE', "/api/groupes/$web", null, $yasmine)[0]);
        self::assertSame([], Assistant::$documents);
    }

    public function testTheAssistantCatchesUpAfterAnOutage(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $web = $this->group($yasmine);

        Assistant::$documents = null; // down: sharing still works
        $id = $this->share($web, $yasmine, 'Cours');
        self::assertSame(['disponible' => false, 'documents' => []], $this->api('GET', '/api/assistant', null, $yasmine)[1]);
        self::assertSame(503, $this->ask($yasmine)[0]);

        Assistant::$documents = [9999 => 'pret']; // back, with a document deleted meanwhile
        [, $data] = $this->api('GET', '/api/assistant', null, $yasmine);
        self::assertSame(['disponible' => true, 'documents' => [['id' => $id, 'titre' => 'Cours', 'statut' => 'en_attente']]], $data);
        self::assertSame([$id => 'pret'], Assistant::$documents);
    }

    public function testValidationAndLimit(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $this->share($this->group($yasmine), $yasmine);

        self::assertSame(422, $this->api('POST', '/api/assistant/questions', ['question' => '  '], $yasmine)[0]);
        self::assertSame(422, $this->api('POST', '/api/assistant/questions', ['question' => str_repeat('a', 1001)], $yasmine)[0]);
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(200, $this->ask($yasmine)[0]);
        }
        self::assertSame(429, $this->ask($yasmine)[0]);
    }
}
