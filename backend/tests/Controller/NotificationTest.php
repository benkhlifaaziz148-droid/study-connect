<?php

namespace App\Tests\Controller;

use App\Entity\Evenement;
use App\Service\RealtimePublisher;
use App\Tests\ApiTestCase;
use App\Tests\Support\RecordingRealtimePublisher;
use Doctrine\ORM\EntityManagerInterface;

/** Sprint 7 – Notifications: triggers in every module, grouping, real time, read/delete, preferences, reminders. */
final class NotificationTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RecordingRealtimePublisher::reset();
    }

    private function at(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.000\Z');
    }

    private function group(string $admin, array $members = [], string $name = 'Projet Web'): int
    {
        [, $g] = $this->api('POST', '/api/groupes', ['nom' => $name, 'quota' => 6, 'tags' => []], $admin);
        foreach ($members as $t) {
            $this->api('POST', "/api/groupes/{$g['id']}/rejoindre", null, $t);
        }

        return $g['id'];
    }

    /** @return array{0: array, 1: int} [notifications texts newest first, unread count] */
    private function inbox(string $token, string $query = ''): array
    {
        [$status, $data] = $this->api('GET', '/api/notifications' . $query, null, $token);
        self::assertSame(200, $status);

        return [$data['items'], $data['nonLues']];
    }

    public function testChatMessagesAreGroupedPushedAndReadWhenTheChatIsOpened(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn', ['prenom' => 'Yasmine']);
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        $groupId = $this->group($yasmine, [$sami]);
        $this->inbox($yasmine); // join notification read below
        $this->api('POST', '/api/notifications/tout-lire', null, $yasmine);
        RecordingRealtimePublisher::reset();

        $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => 'Salut, on se voit demain pour le sprint ?'], $yasmine);
        [$items, $unread] = $this->inbox($sami);
        self::assertSame(1, $unread);
        self::assertSame('MESSAGE', $items[0]['type']);
        self::assertSame('messages', $items[0]['categorie']);
        self::assertSame('Yasmine dans « Projet Web » : Salut, on se voit demain pour le sprint ?', $items[0]['texte']);
        self::assertSame("/groupes/$groupId/discussion", $items[0]['lien']);
        self::assertSame('Yasmine', $items[0]['acteur']['prenom']);
        self::assertArrayNotHasKey('email', $items[0]['acteur']);

        // Pushed in real time on Sami's private topic, with the unread count.
        $pushed = array_values(array_filter(RecordingRealtimePublisher::$published, fn ($p) => $p['topic'] === RealtimePublisher::studentTopic($samiId)));
        self::assertSame('notification', $pushed[0]['data']['type']);
        self::assertSame(1, $pushed[0]['data']['nonLues']);

        // The author is never notified of their own message.
        self::assertSame(0, $this->inbox($yasmine)[1]);

        // Two more messages: still ONE notification, with a counter.
        $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => 'Deuxième'], $yasmine);
        $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => 'Troisième'], $yasmine);
        [$items, $unread] = $this->inbox($sami);
        self::assertCount(1, $items);
        self::assertSame(1, $unread);
        self::assertSame(3, $items[0]['compteur']);
        self::assertSame('3 nouveaux messages dans « Projet Web » (dernier : Yasmine)', $items[0]['texte']);

        // Opening the chat marks it read (and tells Sami's other tabs).
        $this->api('GET', "/api/groupes/$groupId/messages", null, $sami);
        [$items, $unread] = $this->inbox($sami);
        self::assertSame(0, $unread);
        self::assertTrue($items[0]['lue']);
        self::assertContains('lues', array_map(fn ($p) => $p['data']['type'], RecordingRealtimePublisher::$published));

        // A new message after reading starts a new notification.
        $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => 'Quatrième'], $yasmine);
        self::assertCount(2, $this->inbox($sami)[0]);
    }

    public function testGroupNotifications(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn', ['prenom' => 'Amine', 'nom' => 'Trabelsi']);
        [$samiId, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami', 'nom' => 'Gharbi']);
        [$inesId, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines']);
        $groupId = $this->group($admin, [$sami, $ines]);

        [$items] = $this->inbox($admin);
        self::assertSame(['Ines Ben Salah a rejoint « Projet Web » (3/6 membres).', 'Sami Gharbi a rejoint « Projet Web » (2/6 membres).'], array_column($items, 'texte'));

        $this->api('POST', "/api/groupes/$groupId/membres/$samiId/admin", null, $admin);
        self::assertSame('Amine vous a nommé administrateur de « Projet Web ».', $this->inbox($sami)[0][0]['texte']);

        $this->api('DELETE', "/api/groupes/$groupId/membres/$inesId", null, $sami);
        self::assertSame('Vous avez été retiré du groupe « Projet Web ».', $this->inbox($ines)[0][0]['texte']);

        $this->api('DELETE', "/api/groupes/$groupId", null, $sami);
        [$items] = $this->inbox($admin);
        self::assertSame('GROUPE_SUPPRIME', $items[0]['type']);
        self::assertSame('/groupes', $items[0]['lien']);
        self::assertSame('GROUPE_ADMIN', $this->inbox($sami)[0][0]['type'], 'The admin who deletes is not notified');
    }

    public function testEventNotifications(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn', ['prenom' => 'Yasmine']);
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        [, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines']);
        $groupId = $this->group($yasmine, [$sami, $ines]);
        foreach ([$yasmine, $sami, $ines] as $t) {
            $this->api('POST', '/api/notifications/tout-lire', null, $t);
        }

        $event = ['titre' => 'Révision Symfony', 'type' => 'REVISION', 'debut' => $this->at('+3 days 13:00'), 'fin' => $this->at('+3 days 15:00'), 'groupeId' => $groupId];
        [, $e] = $this->api('POST', '/api/evenements', $event, $yasmine);
        [$items] = $this->inbox($sami);
        self::assertSame('EVENEMENT_NOUVEAU', $items[0]['type']);
        self::assertStringStartsWith('Yasmine propose « Révision Symfony » le ', $items[0]['texte']);
        self::assertStringContainsString('à 14:00 dans « Projet Web »', $items[0]['texte'], 'Tunis time (UTC+1)');

        // Sign-ups grouped for the organizer.
        $this->api('POST', "/api/evenements/{$e['id']}/participation", null, $sami);
        $this->api('POST', "/api/evenements/{$e['id']}/participation", null, $ines);
        [$items] = $this->inbox($yasmine);
        self::assertSame('Ines et 1 autre participent à « Révision Symfony ».', $items[0]['texte']);
        self::assertSame(2, $items[0]['compteur']);

        // Changed → participants (not the editor); deleted → participants.
        $this->api('PUT', "/api/evenements/{$e['id']}", ['lieu' => 'Salle B12'] + $event, $yasmine);
        self::assertStringEndsWith(', Salle B12.', $this->inbox($sami)[0][0]['texte']);
        self::assertSame('EVENEMENT_INSCRIPTION', $this->inbox($yasmine)[0][0]['type']);
        $this->api('DELETE', "/api/evenements/{$e['id']}", null, $yasmine);
        self::assertSame('EVENEMENT_ANNULE', $this->inbox($ines)[0][0]['type']);

        // Public events notify nobody.
        [, $before] = $this->inbox($ines);
        $this->api('POST', '/api/evenements', ['groupeId' => null] + $event, $yasmine);
        self::assertSame($before, $this->inbox($ines)[1]);
    }

    public function testRessourceNotifications(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn', ['prenom' => 'Yasmine']);
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        [, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines']);
        $groupId = $this->group($yasmine, [$sami, $ines]);
        $this->api('POST', '/api/notifications/tout-lire', null, $yasmine);

        [, $r] = $this->api('POST', "/api/groupes/$groupId/ressources", ['titre' => 'Doc Symfony', 'type' => 'LIEN', 'url' => 'https://symfony.com/doc'], $yasmine);
        self::assertSame('Yasmine a partagé « Doc Symfony » dans « Projet Web ».', $this->inbox($sami)[0][0]['texte']);

        $this->api('POST', "/api/ressources/{$r['id']}/like", null, $sami);
        $this->api('POST', "/api/ressources/{$r['id']}/like", null, $sami); // idempotent: no second notification
        $this->api('POST', "/api/ressources/{$r['id']}/like", null, $ines);
        $this->api('POST', "/api/ressources/{$r['id']}/like", null, $yasmine); // own resource
        $this->api('POST', "/api/ressources/{$r['id']}/commentaires", ['contenu' => 'Merci, très utile pour le chapitre 4 !'], $sami);

        [$items, $unread] = $this->inbox($yasmine);
        self::assertSame(2, $unread);
        self::assertSame('Sami a commenté « Doc Symfony » : Merci, très utile pour le chapitre 4 !', $items[0]['texte']);
        self::assertSame('Ines et 1 autre aiment « Doc Symfony ».', $items[1]['texte']);
        self::assertSame("/ressources/{$r['id']}", $items[1]['lien']);
    }

    public function testReadDeleteAndOnlyMyOwnNotifications(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        [, $ines] = $this->createStudent('ines@isetr.tn');
        $this->group($yasmine, [$sami, $ines]);

        [$items, $unread] = $this->inbox($yasmine);
        self::assertSame(2, $unread);
        self::assertCount(1, $this->inbox($yasmine, '?limit=1')[0]);

        [$status, $data] = $this->api('POST', "/api/notifications/{$items[0]['id']}/lue", null, $yasmine);
        self::assertSame(200, $status);
        self::assertTrue($data['lue']);
        self::assertSame(1, $data['nonLues']);
        self::assertCount(1, $this->inbox($yasmine, '?nonLues=1')[0]);

        // Someone else's notification: 404 for every action.
        self::assertSame(404, $this->api('POST', "/api/notifications/{$items[1]['id']}/lue", null, $sami)[0]);
        self::assertSame(404, $this->api('DELETE', "/api/notifications/{$items[1]['id']}", null, $sami)[0]);

        self::assertSame(204, $this->api('DELETE', "/api/notifications/{$items[1]['id']}", null, $yasmine)[0]);
        $this->api('POST', '/api/notifications/tout-lire', null, $yasmine);
        [$items, $unread] = $this->inbox($yasmine);
        self::assertCount(1, $items);
        self::assertSame(0, $unread);
        self::assertSame(401, $this->api('GET', '/api/notifications')[0]);
    }

    public function testPreferencesTurnCategoriesOff(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $groupId = $this->group($yasmine, [$sami]);

        [, $prefs] = $this->api('GET', '/api/notifications/preferences', null, $sami);
        self::assertSame(['messages' => true, 'groupes' => true, 'evenements' => true, 'ressources' => true], $prefs);

        [$status, $prefs] = $this->api('PUT', '/api/notifications/preferences', ['messages' => false], $sami);
        self::assertSame(200, $status);
        self::assertFalse($prefs['messages']);
        self::assertTrue($prefs['groupes']);
        self::assertSame(422, $this->api('PUT', '/api/notifications/preferences', ['spam' => false], $sami)[0]);
        self::assertSame(422, $this->api('PUT', '/api/notifications/preferences', ['groupes' => 'non'], $sami)[0]);

        $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => 'Coucou'], $yasmine);
        $this->api('POST', "/api/groupes/$groupId/ressources", ['titre' => 'Doc Symfony', 'type' => 'LIEN', 'url' => 'https://symfony.com/doc'], $yasmine);
        self::assertSame(['RESSOURCE_NOUVELLE'], array_column($this->inbox($sami)[0], 'type'), 'Messages off, resources still on');

        [, $prefs] = $this->api('PUT', '/api/notifications/preferences', ['messages' => true], $sami);
        self::assertTrue($prefs['messages']);
        [, $me] = $this->api('GET', '/api/me', null, $sami);
        self::assertArrayNotHasKey('notificationsCoupees', $me, 'Private setting not exposed in the profile');
    }

    public function testReminderForAnEventStartingWithin24Hours(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $soon] = $this->api('POST', '/api/evenements', ['titre' => 'Atelier Git', 'type' => 'ATELIER', 'debut' => $this->at('+3 days'), 'fin' => $this->at('+3 days +2 hours')], $yasmine);
        $this->api('POST', '/api/evenements', ['titre' => 'Plus tard', 'type' => 'ATELIER', 'debut' => $this->at('+5 days'), 'fin' => $this->at('+5 days +2 hours')], $yasmine);
        self::assertSame([], $this->inbox($yasmine)[0]);

        // The event is now 3 hours away (dates moved in the database, as if time had passed).
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $event = $em->find(Evenement::class, $soon['id']);
        $event->setDates(new \DateTimeImmutable('+3 hours'), new \DateTimeImmutable('+5 hours'));
        $em->flush();

        [$items] = $this->inbox($yasmine);
        self::assertCount(1, $items);
        self::assertSame('EVENEMENT_RAPPEL', $items[0]['type']);
        self::assertMatchesRegularExpression('/^Rappel : « Atelier Git » commence (aujourd’hui|demain) à \d{2}:\d{2}\.$/u', $items[0]['texte']);
        self::assertNull($items[0]['acteur']);
        self::assertCount(1, $this->inbox($yasmine)[0], 'Only one reminder per event');
    }
}
