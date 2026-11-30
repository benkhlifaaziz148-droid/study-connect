<?php

namespace App\Tests\Controller;

use App\Service\RessourceFileStorage;
use App\Tests\ApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Module 5 – Ressources: real file checks, private download, links, members only, likes, comments, search. */
final class RessourceTest extends ApiTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private function file(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'res');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** Group created by $admin (+ members). Returns its id. */
    private function group(string $admin, array $members = [], string $name = 'Projet Web'): int
    {
        [, $g] = $this->api('POST', '/api/groupes', ['nom' => $name, 'quota' => 6, 'tags' => []], $admin);
        foreach ($members as $t) {
            $this->api('POST', "/api/groupes/{$g['id']}/rejoindre", null, $t);
        }

        return $g['id'];
    }

    private function shareDocument(int $groupId, string $token, string $titre = 'Cours Symfony', array $tags = []): array
    {
        return $this->multipart("/api/groupes/$groupId/ressources", ['titre' => $titre, 'type' => 'DOCUMENT', 'tags' => $tags], ['fichier' => $this->file(self::PDF, 'Chapitre 4 - Doctrine.pdf')], $token);
    }

    private function storedFiles(): int
    {
        $dir = static::getContainer()->getParameter('kernel.project_dir') . '/storage/ressources';

        return is_dir($dir) ? \count(glob($dir . '/*')) : 0;
    }

    protected function setUp(): void
    {
        parent::setUp();
        array_map('unlink', glob(static::getContainer()->getParameter('kernel.project_dir') . '/storage/ressources/*') ?: []);
    }

    public function testMemberSharesARealDocumentAndAnotherMemberDownloadsIt(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $groupId = $this->group($yasmine, [$sami]);

        [$status, $r] = $this->shareDocument($groupId, $yasmine, 'Cours Symfony', ['#Symfony', 'symfony', 'Doctrine']);
        self::assertSame(201, $status);
        self::assertSame('DOCUMENT', $r['type']);
        self::assertSame(['nom' => 'Chapitre 4 - Doctrine.pdf', 'extension' => 'pdf', 'taille' => \strlen(self::PDF)], $r['fichier']);
        self::assertSame(['Symfony', 'Doctrine'], $r['tags']);
        self::assertSame(1, $this->storedFiles());

        $this->client->request('GET', "/api/ressources/{$r['id']}/telecharger", [], [], ['HTTP_AUTHORIZATION' => "Bearer $sami"]);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('Chapitre%204%20-%20Doctrine.pdf', (string) $response->headers->get('Content-Disposition'));
    }

    public function testFakeOrForbiddenFilesAreRejected(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $groupId = $this->group($yasmine);
        $share = fn (?UploadedFile $f) => $this->multipart("/api/groupes/$groupId/ressources", ['titre' => 'Fichier', 'type' => 'DOCUMENT'], $f ? ['fichier' => $f] : [], $yasmine);

        [$status, $data] = $share($this->file('<script>alert(1)</script>', 'cours.pdf'));
        self::assertSame(422, $status, 'Text renamed .pdf');
        self::assertSame('fichier', $data['violations'][0]['propertyPath']);
        self::assertSame(422, $share($this->file("MZ\x90\x00", 'setup.exe'))[0], 'Executable');
        self::assertSame(422, $share($this->file(str_repeat('a', 100), 'page.html'))[0], 'HTML');
        self::assertSame(422, $share(null)[0], 'No file');
        self::assertSame(422, $share($this->file(self::PDF . str_repeat(' ', RessourceFileStorage::MAX_BYTES), 'gros.pdf'))[0], 'Over 10 MB');
        self::assertSame(0, $this->storedFiles(), 'Nothing stored');
    }

    public function testLinksAreValidated(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $groupId = $this->group($yasmine);
        $link = fn (?string $url) => $this->api('POST', "/api/groupes/$groupId/ressources", ['titre' => 'Doc Symfony', 'type' => 'LIEN', 'url' => $url], $yasmine);

        self::assertSame(422, $link('javascript:alert(1)')[0]);
        self::assertSame(422, $link('ftp://files.isetr.tn/cours')[0]);
        self::assertSame(422, $link('pas une url')[0]);
        self::assertSame(422, $link(null)[0], 'URL required for a link');

        [$status, $r] = $link('https://symfony.com/doc/current/index.html');
        self::assertSame(201, $status);
        self::assertSame('symfony.com', $r['domaine']);
        self::assertNull($r['fichier']);
    }

    public function testOnlyMembersCanSeeAndUseTheResources(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $outsider] = $this->createStudent('outsider@isetr.tn');
        $groupId = $this->group($yasmine);
        [, $r] = $this->shareDocument($groupId, $yasmine);

        self::assertSame(403, $this->api('GET', "/api/groupes/$groupId/ressources", null, $outsider)[0]);
        self::assertSame(403, $this->api('GET', "/api/ressources/{$r['id']}", null, $outsider)[0]);
        self::assertSame(403, $this->api('GET', "/api/ressources/{$r['id']}/telecharger", null, $outsider)[0]);
        self::assertSame(403, $this->api('POST', "/api/ressources/{$r['id']}/like", null, $outsider)[0]);
        self::assertSame(403, $this->api('POST', "/api/ressources/{$r['id']}/commentaires", ['contenu' => 'Salut'], $outsider)[0]);
        self::assertSame(403, $this->api('POST', "/api/groupes/$groupId/ressources", ['titre' => 'Mon lien', 'type' => 'LIEN', 'url' => 'https://isetr.tn'], $outsider)[0]);
        self::assertSame(0, $this->api('GET', '/api/ressources', null, $outsider)[1]['total'], 'Search never shows other groups');
    }

    public function testOneLikePerStudent(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $groupId = $this->group($yasmine, [$sami]);
        [, $r] = $this->shareDocument($groupId, $yasmine);

        self::assertSame(['likes' => 1, 'aimeParMoi' => true], $this->api('POST', "/api/ressources/{$r['id']}/like", null, $sami)[1]);
        self::assertSame(1, $this->api('POST', "/api/ressources/{$r['id']}/like", null, $sami)[1]['likes'], 'Liking twice keeps one like');
        self::assertSame(2, $this->api('POST', "/api/ressources/{$r['id']}/like", null, $yasmine)[1]['likes']);
        self::assertSame(['likes' => 1, 'aimeParMoi' => false], $this->api('DELETE', "/api/ressources/{$r['id']}/like", null, $sami)[1]);

        [, $detail] = $this->api('GET', "/api/ressources/{$r['id']}", null, $yasmine);
        self::assertTrue($detail['aimeParMoi']);
        self::assertSame(1, $detail['likes']);
    }

    public function testCommentsAndDeletionRights(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        [, $ines] = $this->createStudent('ines@isetr.tn');
        $groupId = $this->group($admin, [$sami, $ines]);
        [, $r] = $this->shareDocument($groupId, $sami);

        [$status, $c] = $this->api('POST', "/api/ressources/{$r['id']}/commentaires", ['contenu' => "  Merci, très clair !\r\n"], $ines);
        self::assertSame(201, $status);
        self::assertSame('Merci, très clair !', $c['contenu']);
        self::assertSame(422, $this->api('POST', "/api/ressources/{$r['id']}/commentaires", ['contenu' => ' '], $ines)[0]);

        // Neither the comment nor the resource can be deleted by another simple member.
        self::assertSame(403, $this->api('DELETE', "/api/commentaires/{$c['id']}", null, $sami)[0]);
        self::assertSame(403, $this->api('DELETE', "/api/ressources/{$r['id']}", null, $ines)[0]);

        // The group administrator moderates both; the file disappears with the resource.
        self::assertSame(204, $this->api('DELETE', "/api/commentaires/{$c['id']}", null, $admin)[0]);
        self::assertSame(1, $this->storedFiles());
        self::assertSame(204, $this->api('DELETE', "/api/ressources/{$r['id']}", null, $admin)[0]);
        self::assertSame(0, $this->storedFiles(), 'File deleted from disk');
        self::assertSame(404, $this->api('GET', "/api/ressources/{$r['id']}", null, $sami)[0]);
    }

    public function testSearchAcrossMyGroupsByKeywordTagAndType(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $web = $this->group($yasmine, [], 'Projet Web');
        $bi = $this->group($yasmine, [], 'Projet BI');
        $this->shareDocument($web, $yasmine, 'Cours Doctrine', ['Symfony']);
        $this->api('POST', "/api/groupes/$web/ressources", ['titre' => 'Doc React', 'type' => 'LIEN', 'url' => 'https://react.dev/learn', 'tags' => ['React']], $yasmine);
        $this->api('POST', "/api/groupes/$bi/ressources", ['titre' => 'Power BI', 'type' => 'LIEN', 'url' => 'https://learn.microsoft.com/power-bi', 'tags' => ['PowerBI', 'Examen']], $yasmine);

        $titles = fn (string $query) => array_column($this->api('GET', '/api/ressources' . $query, null, $yasmine)[1]['items'], 'titre');

        self::assertSame(['Power BI', 'Doc React', 'Cours Doctrine'], $titles(''), 'All my groups, newest first');
        self::assertSame(['Cours Doctrine'], $titles('?q=doctrine'));
        self::assertSame(['Power BI'], $titles('?tag=%23examen'), 'Tag, "#" and case ignored');
        self::assertSame(['Doc React'], $titles("?type=LIEN&groupe=$web"));
        [, $page] = $this->api('GET', '/api/ressources?limit=2&page=2', null, $yasmine);
        self::assertSame(['Cours Doctrine'], array_column($page['items'], 'titre'));
        self::assertSame(3, $page['total']);
        self::assertSame(2, $page['pages']);
    }

    public function testDeletingAGroupDeletesItsFiles(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $groupId = $this->group($yasmine);
        $this->shareDocument($groupId, $yasmine, 'Cours 1');
        $this->shareDocument($groupId, $yasmine, 'Cours 2');
        self::assertSame(2, $this->storedFiles());

        self::assertSame(204, $this->api('DELETE', "/api/groupes/$groupId", null, $yasmine)[0]);
        self::assertSame(0, $this->storedFiles(), 'No orphan file left');
        self::assertSame(0, $this->api('GET', '/api/ressources', null, $yasmine)[1]['total']);
    }
}
