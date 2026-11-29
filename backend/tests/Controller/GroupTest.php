<?php

namespace App\Tests\Controller;

use App\Repository\MembershipRepository;
use App\Tests\ApiTestCase;

/** Module 3 – Groupes de travail: creation, quota, double membership, Voter, leaving, filters. */
final class GroupTest extends ApiTestCase
{
    private function createGroup(string $token, array $overrides = []): array
    {
        [$status, $data] = $this->api('POST', '/api/groupes', array_merge([
            'nom' => 'Projet Dév. Web MPDAM',
            'description' => 'Application Symfony + React.',
            'filiere' => 'MPDAM',
            'quota' => 3,
            'tags' => ['#PFE', 'Symfony', 'symfony'],
        ], $overrides), $token);
        self::assertSame(201, $status, 'Group creation failed: ' . json_encode($data));

        return $data;
    }

    public function testCreatorBecomesAdministrator(): void
    {
        [$yasmineId, $token] = $this->createStudent('yasmine@isetr.tn');

        $group = $this->createGroup($token);

        self::assertSame(1, $group['membres']);
        self::assertSame('ouvert', $group['statut']);
        self::assertTrue($group['estAdmin']);
        self::assertSame(['PFE', 'Symfony'], $group['tags'], '"#" removed and duplicates merged');
        self::assertSame($yasmineId, $group['membresListe'][0]['id']);
        self::assertSame('ADMIN', $group['membresListe'][0]['role']);
        self::assertArrayNotHasKey('email', $group['membresListe'][0], 'Members are shown without email');

        // Invalid quota is refused.
        [$status] = $this->api('POST', '/api/groupes', ['nom' => 'Mini', 'quota' => 1], $token);
        self::assertSame(422, $status);
    }

    public function testJoinIsRefusedWhenTheQuotaIsReached(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        [, $ines] = $this->createStudent('ines@isetr.tn');
        $group = $this->createGroup($admin, ['quota' => 2]);

        [$status, $data] = $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $sami);
        self::assertSame(200, $status);
        self::assertSame('complet', $data['statut']);

        [$status, $data] = $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $ines);
        self::assertSame(409, $status);
        self::assertStringContainsString('complet', $data['message']);
    }

    public function testStudentCannotJoinTheSameGroupTwice(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $group = $this->createGroup($admin, ['quota' => 5]);

        $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $sami);
        [$status, $data] = $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $sami);

        self::assertSame(409, $status);
        self::assertStringContainsString('déjà membre', $data['message']);
        self::assertSame(2, static::getContainer()->get(MembershipRepository::class)->count([]), 'Still 2 memberships');
    }

    public function testVoterAllowsOnlyTheAdministratorToManageTheGroup(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn');
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn');
        $group = $this->createGroup($admin, ['quota' => 5]);
        $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $sami);
        $edit = ['nom' => 'Nouveau nom', 'filiere' => null, 'quota' => 6, 'tags' => []];

        // A simple member: 403 everywhere.
        self::assertSame(403, $this->api('PUT', "/api/groupes/{$group['id']}", $edit, $sami)[0]);
        self::assertSame(403, $this->api('DELETE', "/api/groupes/{$group['id']}", null, $sami)[0]);
        self::assertSame(403, $this->api('DELETE', "/api/groupes/{$group['id']}/membres/{$samiId}", null, $sami)[0]);

        // The administrator: allowed.
        [$status, $data] = $this->api('PUT', "/api/groupes/{$group['id']}", $edit, $admin);
        self::assertSame(200, $status);
        self::assertSame('Nouveau nom', $data['nom']);
        self::assertNull($data['filiere'], 'null = toutes filières');

        // The quota cannot go below the current number of members (2).
        [$status] = $this->api('PUT', "/api/groupes/{$group['id']}", ['quota' => 2] + $edit, $admin);
        self::assertSame(200, $status);
        $this->api('POST', "/api/groupes/{$group['id']}/quitter", null, $sami); // back to 1 member
        [, $other] = $this->createStudent('ines@isetr.tn');
        $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $other);
        $this->createStudent('nour@isetr.tn');
        [$status] = $this->api('PUT', "/api/groupes/{$group['id']}", ['quota' => 2] + $edit, $admin);
        self::assertSame(200, $status, '2 members, quota 2: allowed');

        [$status] = $this->api('DELETE', "/api/groupes/{$group['id']}", null, $admin);
        self::assertSame(204, $status);
        self::assertSame(404, $this->api('GET', "/api/groupes/{$group['id']}", null, $admin)[0]);
        self::assertSame(0, static::getContainer()->get(MembershipRepository::class)->count([]), 'Memberships deleted with the group');
    }

    public function testAdministratorMustHandOverTheRoleBeforeLeaving(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn');
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn');
        $group = $this->createGroup($admin, ['quota' => 4]);
        $this->api('POST', "/api/groupes/{$group['id']}/rejoindre", null, $sami);

        [$status] = $this->api('POST', "/api/groupes/{$group['id']}/quitter", null, $admin);
        self::assertSame(409, $status, 'Last admin with other members cannot leave');

        [$status, $data] = $this->api('POST', "/api/groupes/{$group['id']}/membres/{$samiId}/admin", null, $admin);
        self::assertSame(200, $status);
        self::assertSame('ADMIN', array_column($data['membresListe'], 'role', 'id')[$samiId]);

        [$status, $data] = $this->api('POST', "/api/groupes/{$group['id']}/quitter", null, $admin);
        self::assertSame(200, $status);
        self::assertSame(1, $data['membres']);
        self::assertFalse($data['estMembre']);

        // A member who is not in the group cannot "leave" it.
        self::assertSame(409, $this->api('POST', "/api/groupes/{$group['id']}/quitter", null, $admin)[0]);
    }

    public function testMultiCriteriaFilters(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $web = $this->createGroup($yasmine, ['nom' => 'Projet Web', 'filiere' => 'MPDAM', 'quota' => 2, 'tags' => ['Symfony']]);
        $this->createGroup($yasmine, ['nom' => 'Révision CCNA', 'filiere' => 'RESEAU', 'quota' => 4, 'tags' => ['Cisco']]);
        $this->createGroup($sami, ['nom' => 'Club Algo', 'filiere' => null, 'quota' => 10, 'tags' => ['Python']]);
        $this->api('POST', "/api/groupes/{$web['id']}/rejoindre", null, $sami); // Projet Web → complet

        $names = fn (string $query) => array_column($this->api('GET', '/api/groupes' . $query, null, $sami)[1]['items'], 'nom');

        self::assertCount(3, $names(''));
        self::assertEqualsCanonicalizing(['Projet Web', 'Club Algo'], $names('?filiere=MPDAM'), 'MPDAM + toutes filières');
        self::assertSame(['Révision CCNA'], $names('?q=cisco'), 'Keyword searches tags');
        self::assertSame(['Projet Web'], $names('?statut=complet'));
        self::assertEqualsCanonicalizing(['Révision CCNA', 'Club Algo'], $names('?statut=ouvert'));
        self::assertEqualsCanonicalizing(['Projet Web', 'Club Algo'], $names('?mine=1'), "Sami's groups");
        self::assertSame(['Club Algo'], $names('?filiere=MPDAM&statut=ouvert&mine=1'), 'Criteria combined');
    }
}
