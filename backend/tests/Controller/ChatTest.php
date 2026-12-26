<?php

namespace App\Tests\Controller;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Message;
use App\Service\RealtimePublisher;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\ApiTestCase;
use App\Tests\Support\RecordingRealtimePublisher;

/** Module 4 – Real-time chat: members only, validation, history pages, Mercure publishing, anti-spam. */
final class ChatTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RecordingRealtimePublisher::reset();
    }

    /** Group created by $admin (+ optional members). Returns the group id. */
    private function group(string $adminToken, array $memberTokens = []): int
    {
        [, $g] = $this->api('POST', '/api/groupes', ['nom' => 'Projet Web', 'quota' => 5, 'tags' => []], $adminToken);
        foreach ($memberTokens as $t) {
            $this->api('POST', "/api/groupes/{$g['id']}/rejoindre", null, $t);
        }

        return $g['id'];
    }

    public function testMemberMessageIsSavedAndPublishedToTheGroupTopic(): void
    {
        [$yasmineId, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        $groupId = $this->group($yasmine, [$sami]);

        [$status, $msg] = $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => "  Bonjour l'équipe !\r\nOn commence quand ?  "], $sami);
        self::assertSame(201, $status);
        self::assertSame("Bonjour l'équipe !\nOn commence quand ?", $msg['contenu'], 'Trimmed, line breaks normalized');
        self::assertSame('Sami', $msg['auteur']['prenom']);
        self::assertArrayNotHasKey('email', $msg['auteur']);

        // Published once, privately, on this group's topic (the other updates are personal notifications).
        $onGroup = array_values(array_filter(RecordingRealtimePublisher::$published, fn ($p) => $p['topic'] === RealtimePublisher::groupTopic($groupId)));
        self::assertCount(1, $onGroup);
        self::assertSame('message', $onGroup[0]['data']['type']);
        self::assertSame($msg['id'], $onGroup[0]['data']['message']['id']);
        self::assertSame(
            [RealtimePublisher::studentTopic($yasmineId)],
            array_values(array_unique(array_column(array_filter(RecordingRealtimePublisher::$published, fn ($p) => ($p['data']['type'] ?? '') === 'notification'), 'topic'))),
            'Only the other member gets notifications (join + message)',
        );

        // The other member sees it in the history.
        [$status, $history] = $this->api('GET', "/api/groupes/$groupId/messages", null, $yasmine);
        self::assertSame(200, $status);
        self::assertSame([$msg['id']], array_column($history['items'], 'id'));
        self::assertSame(RealtimePublisher::groupTopic($groupId), $history['topic']);
    }

    public function testNonMemberCanNeitherReadNorWrite(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $outsider] = $this->createStudent('outsider@isetr.tn');
        $groupId = $this->group($yasmine);

        self::assertSame(403, $this->api('GET', "/api/groupes/$groupId/messages", null, $outsider)[0]);
        self::assertSame(403, $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => 'Salut'], $outsider)[0]);
        self::assertSame(403, $this->api('POST', "/api/groupes/$groupId/ecrit", null, $outsider)[0]);
        self::assertSame(401, $this->api('GET', "/api/groupes/$groupId/messages")[0], 'No token');
        self::assertSame([], RecordingRealtimePublisher::$published, 'Nothing published');
    }

    public function testEmptyOrTooLongMessagesAreRejected(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $groupId = $this->group($yasmine);

        self::assertSame(422, $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => ''], $yasmine)[0]);
        self::assertSame(422, $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => "   \n  "], $yasmine)[0]);
        self::assertSame(422, $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => str_repeat('a', 2001)], $yasmine)[0]);
        self::assertSame(201, $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => str_repeat('a', 2000)], $yasmine)[0]);
    }

    public function testHistoryIsPaginatedWithACursor(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $groupId = $this->group($yasmine);

        // 35 messages inserted directly (through the API the anti-spam would stop at 10).
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $group = $em->find(Group::class, $groupId);
        $author = $em->getRepository(Etudiant::class)->findOneBy(['email' => 'yasmine@isetr.tn']);
        for ($i = 1; $i <= 35; $i++) {
            $em->persist(new Message($group, $author, "Message $i"));
        }
        $em->flush();

        // Latest 30, oldest → newest.
        [, $page] = $this->api('GET', "/api/groupes/$groupId/messages?limit=30", null, $yasmine);
        self::assertCount(30, $page['items']);
        self::assertSame('Message 6', $page['items'][0]['contenu']);
        self::assertSame('Message 35', $page['items'][29]['contenu']);
        self::assertTrue($page['hasMore']);

        // Older page (scrolling up).
        [, $older] = $this->api('GET', "/api/groupes/$groupId/messages?avant={$page['items'][0]['id']}", null, $yasmine);
        self::assertSame(['Message 1', 'Message 2', 'Message 3', 'Message 4', 'Message 5'], array_column($older['items'], 'contenu'));
        self::assertFalse($older['hasMore']);

        // Catch-up after a disconnection: only the newer ones.
        [, $missed] = $this->api('GET', "/api/groupes/$groupId/messages?apres={$page['items'][27]['id']}", null, $yasmine);
        self::assertSame(['Message 34', 'Message 35'], array_column($missed['items'], 'contenu'));
    }

    public function testAntiSpamAndTypingSignal(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        $groupId = $this->group($yasmine);

        $codes = [];
        for ($i = 1; $i <= 11; $i++) {
            $codes[] = $this->api('POST', "/api/groupes/$groupId/messages", ['contenu' => "Message $i"], $yasmine)[0];
        }
        self::assertSame(array_fill(0, 10, 201), array_slice($codes, 0, 10), '10 messages accepted');
        self::assertSame(429, $codes[10], 'The 11th within 10 seconds is refused');

        RecordingRealtimePublisher::reset();
        self::assertSame(204, $this->api('POST', "/api/groupes/$groupId/ecrit", null, $yasmine)[0]);
        self::assertSame(204, $this->api('POST', "/api/groupes/$groupId/ecrit", null, $yasmine)[0]);
        self::assertCount(1, RecordingRealtimePublisher::$published, 'Second typing signal within 2 s is ignored');
        self::assertSame('typing', RecordingRealtimePublisher::$published[0]['data']['type']);
    }

    public function testConversationsInboxShowsMyGroupsLatestActivityFirst(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        $this->api('POST', '/api/groupes', ['nom' => 'Groupe calme', 'quota' => 5, 'tags' => []], $yasmine);
        $active = $this->group($yasmine, [$sami]);
        $this->api('POST', '/api/groupes', ['nom' => 'Pas à moi', 'quota' => 5, 'tags' => []], $sami);
        $this->api('POST', "/api/groupes/$active/messages", ['contenu' => "Premier"], $yasmine);
        $this->api('POST', "/api/groupes/$active/messages", ['contenu' => "Réunion jeudi\n14h salle TI9"], $sami);

        [$status, $items] = $this->api('GET', '/api/conversations', null, $yasmine);
        self::assertSame(200, $status);
        self::assertSame(['Projet Web', 'Groupe calme'], array_map(fn ($i) => $i['groupe']['nom'], $items), 'Only my groups, active first');
        self::assertSame('Réunion jeudi 14h salle TI9', $items[0]['dernierMessage']['apercu'], 'Latest message, on one line');
        self::assertSame('Sami', $items[0]['dernierMessage']['auteur']['prenom']);
        self::assertNull($items[1]['dernierMessage'], 'No message yet');
    }

    public function testMercureCookieOnlyAllowsMyGroups(): void
    {
        [$yasmineId, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $myGroup = $this->group($yasmine);
        $otherGroup = $this->group($sami);

        [$status, $data] = $this->api('GET', '/api/mercure/auth', null, $yasmine);
        self::assertSame(200, $status);

        $cookie = null;
        foreach ($this->client->getResponse()->headers->getCookies() as $c) {
            if ($c->getName() === 'mercureAuthorization') {
                $cookie = $c;
            }
        }
        self::assertNotNull($cookie, 'Subscriber cookie set');
        self::assertTrue($cookie->isHttpOnly(), 'Not readable by JavaScript');

        // The JWT inside the cookie lists exactly my topics: my group + my personal topic.
        $payload = json_decode(base64_decode(strtr(explode('.', $cookie->getValue())[1], '-_', '+/')), true);
        $allowed = $payload['mercure']['subscribe'];
        self::assertContains(RealtimePublisher::groupTopic($myGroup), $allowed);
        self::assertContains(RealtimePublisher::studentTopic($yasmineId), $allowed);
        self::assertNotContains(RealtimePublisher::groupTopic($otherGroup), $allowed);
        self::assertEqualsCanonicalizing($allowed, $data['topics']);
    }

    public function testRealTimeWorksOnAnyAddressOfTheSite(): void
    {
        [, $token] = $this->createStudent();
        foreach (['http://localhost:8080' => false, 'http://192.168.1.20:8080' => false, 'https://demo.trycloudflare.com' => true] as $site => $https) {
            [$status, $data] = $this->api('GET', $site . '/api/mercure/auth', null, $token);
            self::assertSame(200, $status, $site);
            self::assertSame('/.well-known/mercure', $data['hubUrl']);
            $cookie = $this->client->getResponse()->headers->getCookies()[0];
            self::assertSame('/.well-known/mercure', $cookie->getPath());
            self::assertNull($cookie->getDomain(), 'Only for the address in use');
            self::assertSame($https, $cookie->isSecure());
        }
    }
}
