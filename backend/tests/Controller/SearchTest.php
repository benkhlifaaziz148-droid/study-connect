<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;

/** Global search (top bar): every section, the visibility rules of each module, public student data only. */
final class SearchTest extends ApiTestCase
{
    private function at(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.000\Z');
    }

    public function testFindsGroupsRessourcesStudentsAndEventsWithTheModuleRules(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn', ['prenom' => 'Yasmine', 'nom' => 'Ben Salah']);
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami', 'nom' => 'Gharbi', 'filiere' => 'DSI', 'annee' => 'L3']);
        $this->api('PUT', '/api/me', ['prenom' => 'Sami', 'nom' => 'Gharbi', 'filiere' => 'DSI', 'annee' => 'L3', 'competences' => ['Symfony', 'PHP']], $sami);
        [, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines', 'nom' => 'Hammami']);

        [, $g] = $this->api('POST', '/api/groupes', ['nom' => 'Projet Symfony', 'quota' => 5, 'tags' => ['PHP']], $yasmine);
        $this->api('POST', "/api/groupes/{$g['id']}/rejoindre", null, $sami);
        $this->api('POST', "/api/groupes/{$g['id']}/ressources", ['titre' => 'Cours Symfony Doctrine', 'type' => 'LIEN', 'url' => 'https://symfony.com/doc'], $yasmine);
        $this->api('POST', '/api/evenements', ['titre' => 'Révision Symfony', 'type' => 'REVISION', 'debut' => $this->at('+2 days'), 'fin' => $this->at('+2 days +2 hours'), 'groupeId' => $g['id']], $yasmine);

        // Yasmine (member) finds everything.
        [$status, $r] = $this->api('GET', '/api/recherche?q=symfony', null, $yasmine);
        self::assertSame(200, $status);
        self::assertSame(['Projet Symfony'], array_column($r['groupes'], 'nom'));
        self::assertTrue($r['groupes'][0]['estMembre']);
        self::assertSame(['Cours Symfony Doctrine'], array_column($r['ressources'], 'titre'));
        self::assertSame('symfony.com', $r['ressources'][0]['domaine']);
        self::assertSame(['Sami'], array_column($r['etudiants'], 'prenom'), 'Found by skill');
        self::assertArrayNotHasKey('email', $r['etudiants'][0]);
        self::assertSame(['Révision Symfony'], array_column($r['evenements'], 'titre'));
        self::assertSame(['groupes' => 1, 'ressources' => 1, 'etudiants' => 1, 'evenements' => 1], $r['totaux']);

        // Ines (not a member) sees the group (groups are public) but not its resources or events.
        [, $r] = $this->api('GET', '/api/recherche?q=symfony', null, $ines);
        self::assertCount(1, $r['groupes']);
        self::assertFalse($r['groupes'][0]['estMembre']);
        self::assertSame([], $r['ressources']);
        self::assertSame([], $r['evenements']);

        // Students by full name, both orders, case-insensitive; never myself.
        self::assertSame([$samiId], array_column($this->api('GET', '/api/recherche?q=' . urlencode('sami GHARBI'), null, $ines)[1]['etudiants'], 'id'));
        self::assertSame([$samiId], array_column($this->api('GET', '/api/recherche?q=' . urlencode('gharbi sami'), null, $ines)[1]['etudiants'], 'id'));
        self::assertSame([], $this->api('GET', '/api/recherche?q=ines', null, $ines)[1]['etudiants']);
    }

    public function testShortQueriesReturnNothingAndLimitIsRespected(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        foreach (['Atelier Python 1', 'Atelier Python 2', 'Atelier Python 3'] as $nom) {
            $this->api('POST', '/api/groupes', ['nom' => $nom, 'quota' => 4, 'tags' => []], $yasmine);
        }

        [, $r] = $this->api('GET', '/api/recherche?q=a', null, $yasmine);
        self::assertSame([], $r['groupes']);

        [, $r] = $this->api('GET', '/api/recherche?q=python&limit=2', null, $yasmine);
        self::assertCount(2, $r['groupes']);
        self::assertSame(3, $r['totaux']['groupes']);

        [, $r] = $this->api('GET', '/api/recherche?q=' . urlencode('100%_'), null, $yasmine);
        self::assertSame([], $r['groupes'], 'LIKE wildcards are escaped');
        self::assertSame(401, $this->api('GET', '/api/recherche?q=python')[0]);
    }
}
