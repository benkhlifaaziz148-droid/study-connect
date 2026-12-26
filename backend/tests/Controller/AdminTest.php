<?php

namespace App\Tests\Controller;

use App\Entity\Etudiant;
use App\Repository\EtudiantRepository;
use App\Tests\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** Administration: access, statistics, students (suspend, role, delete), moderation, announcements, creation command. */
final class AdminTest extends ApiTestCase
{
    private const ADMIN_PASSWORD = 'Admin-Test-2026!';

    /** Creates an administrator with the console command, logs in, returns [id, token]. */
    private function admin(string $email = 'admin@admin.test'): array
    {
        $tester = new CommandTester((new Application(self::$kernel ?? static::bootKernel()))->find('app:admin:create'));
        self::assertSame(0, $tester->execute(['email' => $email, '--password' => self::ADMIN_PASSWORD], ['interactive' => false]));

        return $this->login($email, self::ADMIN_PASSWORD);
    }

    private function login(string $email, string $password): array
    {
        [$status, $data] = $this->api('POST', '/api/login', ['email' => $email, 'password' => $password]);
        self::assertSame(200, $status, json_encode($data));
        [, $me] = $this->api('GET', '/api/me', null, $data['token']);

        return [$me['id'], $data['token'], $me];
    }

    public function testOnlyAdministratorsReachTheAdministration(): void
    {
        [, $student] = $this->createStudent('sami@isetr.tn');
        self::assertSame(403, $this->api('GET', '/api/admin/stats', null, $student)[0]);
        self::assertSame(403, $this->api('GET', '/api/admin/etudiants', null, $student)[0]);
        self::assertSame(401, $this->api('GET', '/api/admin/stats')[0]);
        self::assertFalse($this->api('GET', '/api/me', null, $student)[1]['estAdmin']);

        [, $admin, $me] = $this->admin();
        self::assertTrue($me['estAdmin']);
        [$status, $stats] = $this->api('GET', '/api/admin/stats', null, $admin);
        self::assertSame(200, $status);
        self::assertSame(2, $stats['totaux']['etudiants']);
        self::assertSame(1, $stats['totaux']['admins']);
        self::assertCount(14, $stats['inscriptionsParJour']);
        self::assertSame(2, array_sum(array_column($stats['inscriptionsParJour'], 'n')));
        self::assertSame(2, $stats['parFiliere']['MPDAM']);

        // Admins can still use the regular app (ROLE_ADMIN includes ROLE_USER).
        self::assertSame(200, $this->api('GET', '/api/groupes', null, $admin)[0]);
    }

    public function testSuspensionBlocksLoginAndTheCurrentToken(): void
    {
        [, $admin] = $this->admin();
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn');

        [$status, $list] = $this->api('GET', '/api/admin/etudiants?q=sami', null, $admin);
        self::assertSame(200, $status);
        self::assertSame(['sami@isetr.tn'], array_column($list['items'], 'email'), 'Admins see emails');

        [$status, $row] = $this->api('POST', "/api/admin/etudiants/$samiId/suspendre", null, $admin);
        self::assertSame(200, $status);
        self::assertTrue($row['suspendu']);

        self::assertSame(401, $this->api('GET', '/api/me', null, $sami)[0], 'Existing token refused at once');
        [$status, $data] = $this->api('POST', '/api/login', ['email' => 'sami@isetr.tn', 'password' => self::PASSWORD]);
        self::assertSame(401, $status);
        self::assertSame('Ce compte a été suspendu par un administrateur.', $data['message']);
        self::assertSame(['sami@isetr.tn'], array_column($this->api('GET', '/api/admin/etudiants?statut=suspendus', null, $admin)[1]['items'], 'email'));

        $this->api('POST', "/api/admin/etudiants/$samiId/reactiver", null, $admin);
        self::assertSame(200, $this->api('POST', '/api/login', ['email' => 'sami@isetr.tn', 'password' => self::PASSWORD])[0]);
    }

    public function testRolesAndSelfProtection(): void
    {
        [$adminId, $admin] = $this->admin();
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn');

        self::assertSame(409, $this->api('POST', "/api/admin/etudiants/$adminId/suspendre", null, $admin)[0]);
        self::assertSame(409, $this->api('DELETE', "/api/admin/etudiants/$adminId", null, $admin)[0]);
        self::assertSame(409, $this->api('PUT', "/api/admin/etudiants/$adminId/role", ['admin' => false], $admin)[0]);
        self::assertSame(422, $this->api('PUT', "/api/admin/etudiants/$samiId/role", ['admin' => 'oui'], $admin)[0]);

        [, $row] = $this->api('PUT', "/api/admin/etudiants/$samiId/role", ['admin' => true], $admin);
        self::assertTrue($row['estAdmin']);
        self::assertSame(200, $this->api('GET', '/api/admin/stats', null, $sami)[0], 'Role read from the database on each request');
        $this->api('PUT', "/api/admin/etudiants/$samiId/role", ['admin' => false], $admin);
        self::assertSame(403, $this->api('GET', '/api/admin/stats', null, $sami)[0]);
    }

    public function testDeletingAnAccountKeepsGroupsUsable(): void
    {
        [, $admin] = $this->admin();
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        [, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines']);

        [, $shared] = $this->api('POST', '/api/groupes', ['nom' => 'Projet partagé', 'quota' => 5, 'tags' => []], $sami);
        $this->api('POST', "/api/groupes/{$shared['id']}/rejoindre", null, $ines);
        $this->api('POST', "/api/groupes/{$shared['id']}/messages", ['contenu' => 'Bonjour'], $sami);
        [, $alone] = $this->api('POST', '/api/groupes', ['nom' => 'Projet solo', 'quota' => 5, 'tags' => []], $sami);

        [$status, $detail] = $this->api('GET', "/api/admin/etudiants/$samiId", null, $admin);
        self::assertSame(200, $status);
        self::assertCount(2, $detail['groupesListe']);
        self::assertSame(1, $detail['activite']['messages']);

        [$status, $result] = $this->api('DELETE', "/api/admin/etudiants/$samiId", null, $admin);
        self::assertSame(200, $status);
        self::assertSame(['groupesSupprimes' => 1, 'adminsTransferes' => 1], $result);

        self::assertSame(404, $this->api('GET', "/api/groupes/{$alone['id']}", null, $ines)[0], 'Group with nobody left is deleted');
        [, $group] = $this->api('GET', "/api/groupes/{$shared['id']}", null, $ines);
        self::assertTrue($group['estAdmin'], 'Ines inherits the administrator role');
        [, $messages] = $this->api('GET', "/api/groupes/{$shared['id']}/messages", null, $ines);
        self::assertNull($messages['items'][0]['auteur'], 'Messages kept as "Ancien membre"');
        self::assertSame(401, $this->api('POST', '/api/login', ['email' => 'sami@isetr.tn', 'password' => self::PASSWORD])[0]);
    }

    public function testModerationOfEveryKindOfContent(): void
    {
        [, $admin] = $this->admin();
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        [, $g] = $this->api('POST', '/api/groupes', ['nom' => 'Projet Web', 'quota' => 5, 'tags' => []], $sami);
        [, $msg] = $this->api('POST', "/api/groupes/{$g['id']}/messages", ['contenu' => 'Message à modérer'], $sami);
        [, $r] = $this->api('POST', "/api/groupes/{$g['id']}/ressources", ['titre' => 'Lien douteux', 'type' => 'LIEN', 'url' => 'https://example.com'], $sami);
        [, $c] = $this->api('POST', "/api/ressources/{$r['id']}/commentaires", ['contenu' => 'Commentaire à modérer'], $sami);
        $debut = (new \DateTimeImmutable('+2 days', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $fin = (new \DateTimeImmutable('+2 days +1 hour', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        [, $e] = $this->api('POST', '/api/evenements', ['titre' => 'Événement à modérer', 'type' => 'AUTRE', 'debut' => $debut, 'fin' => $fin], $sami);

        self::assertSame(['Message à modérer'], array_column($this->api('GET', '/api/admin/messages?q=' . urlencode('modérer'), null, $admin)[1]['items'], 'contenu'));
        self::assertSame(1, $this->api('GET', '/api/admin/ressources', null, $admin)[1]['total']);
        self::assertSame(1, $this->api('GET', '/api/admin/commentaires', null, $admin)[1]['total']);
        self::assertSame(1, $this->api('GET', '/api/admin/evenements?periode=a_venir', null, $admin)[1]['total']);
        self::assertSame(1, $this->api('GET', '/api/admin/groupes?q=web', null, $admin)[1]['total']);

        self::assertSame(204, $this->api('DELETE', "/api/admin/messages/{$msg['id']}", null, $admin)[0]);
        self::assertSame(204, $this->api('DELETE', "/api/admin/commentaires/{$c['id']}", null, $admin)[0]);
        self::assertSame(204, $this->api('DELETE', "/api/admin/ressources/{$r['id']}", null, $admin)[0]);
        self::assertSame(204, $this->api('DELETE', "/api/admin/evenements/{$e['id']}", null, $admin)[0]);
        self::assertSame([], $this->api('GET', "/api/groupes/{$g['id']}/messages", null, $sami)[1]['items']);
        self::assertSame(404, $this->api('GET', "/api/ressources/{$r['id']}", null, $sami)[0]);

        self::assertSame(204, $this->api('DELETE', "/api/admin/groupes/{$g['id']}", null, $admin)[0]);
        [, $notifs] = $this->api('GET', '/api/notifications', null, $sami);
        self::assertSame('Le groupe « Projet Web » a été supprimé par l’administration de StudyConnect.', $notifs['items'][0]['texte']);
        self::assertSame(404, $this->api('DELETE', '/api/admin/groupes/999', null, $admin)[0]);
    }

    public function testAnnouncementReachesEveryActiveStudentEvenWithCategoriesOff(): void
    {
        [, $admin] = $this->admin();
        [, $sami] = $this->createStudent('sami@isetr.tn');
        [$inesId] = $this->createStudent('ines@isetr.tn');
        $this->api('PUT', '/api/notifications/preferences', ['messages' => false, 'groupes' => false, 'evenements' => false, 'ressources' => false], $sami);
        $this->api('POST', "/api/admin/etudiants/$inesId/suspendre", null, $admin);

        self::assertSame(422, $this->api('POST', '/api/admin/annonces', ['texte' => 'Hi'], $admin)[0]);
        self::assertSame(422, $this->api('POST', '/api/admin/annonces', ['texte' => 'Cliquez ici', 'lien' => 'https://phishing.example'], $admin)[0]);
        self::assertSame(422, $this->api('POST', '/api/admin/annonces', ['texte' => 'Cliquez ici', 'lien' => '//phishing.example'], $admin)[0]);

        [$status, $data] = $this->api('POST', '/api/admin/annonces', ['texte' => 'Journée portes ouvertes samedi !', 'lien' => '/evenements'], $admin);
        self::assertSame(201, $status);
        self::assertSame(1, $data['envoyees'], 'Sami only: Ines is suspended, the admin is the author');

        [, $notifs] = $this->api('GET', '/api/notifications', null, $sami);
        self::assertSame('ANNONCE', $notifs['items'][0]['type']);
        self::assertSame('annonces', $notifs['items'][0]['categorie']);
        self::assertSame('Annonce : Journée portes ouvertes samedi !', $notifs['items'][0]['texte']);
        self::assertSame('/evenements', $notifs['items'][0]['lien']);
    }

    public function testCreateAdminCommand(): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:admin:create'));

        self::assertSame(2, $tester->execute(['email' => 'pas-un-email', '--password' => self::ADMIN_PASSWORD], ['interactive' => false]));
        self::assertSame(2, $tester->execute(['email' => 'admin@admin.test', '--password' => 'faible'], ['interactive' => false]));
        self::assertSame(2, $tester->execute(['email' => 'admin@admin.test', '--password' => 'Admin2026'], ['interactive' => false]), 'Same rule as students');
        self::assertSame(2, $tester->execute(['email' => 'admin@admin.test'], ['interactive' => false]), 'Password required for a new account');

        self::assertSame(0, $tester->execute(['email' => 'Admin@Admin.test', '--password' => self::ADMIN_PASSWORD], ['interactive' => false]));
        $admin = static::getContainer()->get(EtudiantRepository::class)->findOneBy(['email' => 'admin@admin.test']);
        self::assertInstanceOf(Etudiant::class, $admin);
        self::assertTrue($admin->isAdmin());
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertNotSame(self::ADMIN_PASSWORD, $admin->getPassword(), 'Stored hashed');

        // Existing account: promoted, password unchanged when none is given.
        [$id] = $this->createStudent('sami@isetr.tn');
        self::assertSame(0, $tester->execute(['email' => 'sami@isetr.tn'], ['interactive' => false]));
        $sami = static::getContainer()->get(EntityManagerInterface::class)->find(Etudiant::class, $id);
        static::getContainer()->get(EntityManagerInterface::class)->refresh($sami);
        self::assertTrue($sami->isAdmin());
        self::assertSame(200, $this->api('POST', '/api/login', ['email' => 'sami@isetr.tn', 'password' => self::PASSWORD])[0]);
    }
}
