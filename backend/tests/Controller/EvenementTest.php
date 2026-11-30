<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;

/** Module 6 – Événements: visibility, validation, participation and capacity, rights, calendar period. */
final class EvenementTest extends ApiTestCase
{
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

    private function createEvent(string $token, array $overrides = []): array
    {
        return $this->api('POST', '/api/evenements', $overrides + [
            'titre' => 'Révision Symfony',
            'type' => 'REVISION',
            'debut' => $this->at('+2 days 14:00'),
            'fin' => $this->at('+2 days 16:00'),
            'lieu' => 'Salle B12',
        ], $token);
    }

    public function testGroupEventIsReservedToMembersAndPublicEventToEveryone(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        [, $ines] = $this->createStudent('ines@isetr.tn');
        $groupId = $this->group($yasmine, [$sami]);

        [$status, $event] = $this->createEvent($yasmine, ['groupeId' => $groupId, 'capacite' => 10]);
        self::assertSame(201, $status, json_encode($event));
        self::assertSame(['id' => $groupId, 'nom' => 'Projet Web'], $event['groupe']);
        self::assertTrue($event['participe'], 'The organizer takes part automatically');
        self::assertSame(1, $event['participants']);
        self::assertSame('a_venir', $event['statut']);
        self::assertTrue($event['peutModifier']);
        self::assertSame('non_connecte', $event['synchronisation'], 'No Google account linked');

        [, $public] = $this->createEvent($ines, ['titre' => 'Journée portes ouvertes', 'type' => 'AUTRE']);
        self::assertNull($public['groupe']);

        // Sami (member) sees both; Ines (not a member) sees only the public one and gets 403 on the group event.
        [, $list] = $this->api('GET', '/api/evenements', null, $sami);
        self::assertSame(['Révision Symfony', 'Journée portes ouvertes'], array_column($list['items'], 'titre'));
        self::assertFalse($list['items'][0]['peutModifier']);

        [, $list] = $this->api('GET', '/api/evenements', null, $ines);
        self::assertSame(['Journée portes ouvertes'], array_column($list['items'], 'titre'));
        self::assertSame(403, $this->api('GET', "/api/evenements/{$event['id']}", null, $ines)[0]);
        self::assertSame(403, $this->api('POST', "/api/evenements/{$event['id']}/participation", null, $ines)[0]);

        // Creating in someone else's group is refused.
        [$status, $data] = $this->createEvent($ines, ['groupeId' => $groupId]);
        self::assertSame(422, $status);
        self::assertSame('groupeId', $data['violations'][0]['propertyPath']);
    }

    public function testInvalidEventsAreRejectedWithClearMessages(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');

        [$status, $data] = $this->createEvent($yasmine, ['titre' => 'ab', 'fin' => $this->at('+2 days 13:00'), 'capacite' => 1, 'lienVisio' => 'pas une url']);
        self::assertSame(422, $status);
        $fields = array_column($data['violations'], 'title', 'propertyPath');
        self::assertArrayHasKey('titre', $fields);
        self::assertSame('La fin doit être après le début.', $fields['fin']);
        self::assertArrayHasKey('capacite', $fields);
        self::assertArrayHasKey('lienVisio', $fields);

        [$status, $data] = $this->createEvent($yasmine, ['debut' => '2026-12-05T14:00', 'fin' => '']);
        self::assertSame(422, $status, 'A date without time zone is ambiguous');
        $fields = array_column($data['violations'], 'title', 'propertyPath');
        self::assertSame('Date de début invalide.', $fields['debut']);
        self::assertSame('La date de fin est obligatoire.', $fields['fin']);

        [$status, $data] = $this->createEvent($yasmine, ['debut' => $this->at('-1 day'), 'fin' => $this->at('-1 day +2 hours')]);
        self::assertSame(422, $status);
        self::assertSame('debut', $data['violations'][0]['propertyPath']);

        [$status] = $this->createEvent($yasmine, ['fin' => $this->at('+12 days')]);
        self::assertSame(422, $status, '7 days max');
    }

    public function testJoinIsIdempotentAndRespectsCapacity(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        [, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines']);
        [, $event] = $this->createEvent($yasmine, ['capacite' => 2]);
        $id = $event['id'];

        [$status, $data] = $this->api('POST', "/api/evenements/$id/participation", null, $sami);
        self::assertSame(200, $status);
        self::assertTrue($data['participe']);
        self::assertTrue($data['complet']);
        [, $data] = $this->api('POST', "/api/evenements/$id/participation", null, $sami);
        self::assertSame(2, $data['participants'], 'Joining twice keeps one registration');

        [$status, $data] = $this->api('POST', "/api/evenements/$id/participation", null, $ines);
        self::assertSame(409, $status);
        self::assertSame('Cet événement est complet.', $data['message']);

        [, $data] = $this->api('DELETE', "/api/evenements/$id/participation", null, $sami);
        self::assertFalse($data['participe']);
        self::assertSame(1, $data['participants']);
        self::assertSame(200, $this->api('POST', "/api/evenements/$id/participation", null, $ines)[0], 'A seat was freed');

        [, $detail] = $this->api('GET', "/api/evenements/$id", null, $yasmine);
        self::assertSame(['Yasmine', 'Ines'], array_column($detail['participantsListe'], 'prenom'));
        self::assertArrayNotHasKey('email', $detail['participantsListe'][0], 'Public data only');
    }

    public function testOnlyOrganizerOrGroupAdminCanEditOrDelete(): void
    {
        [, $admin] = $this->createStudent('admin@isetr.tn', ['prenom' => 'Amine']);
        [, $sami] = $this->createStudent('sami@isetr.tn', ['prenom' => 'Sami']);
        [, $ines] = $this->createStudent('ines@isetr.tn', ['prenom' => 'Ines']);
        $groupId = $this->group($admin, [$sami, $ines]);
        [, $event] = $this->createEvent($sami, ['groupeId' => $groupId, 'capacite' => 5]);
        $id = $event['id'];
        $this->api('POST', "/api/evenements/$id/participation", null, $ines);

        $update = ['titre' => 'Révision Doctrine', 'type' => 'ATELIER', 'debut' => $this->at('+3 days 09:00'), 'fin' => $this->at('+3 days 11:00'), 'capacite' => 5];
        self::assertSame(403, $this->api('PUT', "/api/evenements/$id", $update, $ines)[0], 'Another member');

        [$status, $data] = $this->api('PUT', "/api/evenements/$id", ['capacite' => 1] + $update, $sami);
        self::assertSame(422, $status);
        self::assertSame('capacite', $data['violations'][0]['propertyPath'], '2 people already registered');

        [$status, $data] = $this->api('PUT', "/api/evenements/$id", $update, $sami);
        self::assertSame(200, $status);
        self::assertSame('Révision Doctrine', $data['titre']);
        self::assertSame('ATELIER', $data['type']);
        self::assertNull($data['lieu'], 'Fields not sent are cleared (PUT replaces)');

        self::assertSame(403, $this->api('DELETE', "/api/evenements/$id", null, $ines)[0]);
        self::assertSame(204, $this->api('DELETE', "/api/evenements/$id", null, $admin)[0], 'Group admin moderates');
        self::assertSame(404, $this->api('GET', "/api/evenements/$id", null, $sami)[0]);
    }

    public function testCalendarPeriodAndMyEventsFilters(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $this->createEvent($yasmine, ['titre' => 'Bientôt', 'debut' => $this->at('+1 day 10:00'), 'fin' => $this->at('+1 day 12:00')]);
        [, $later] = $this->createEvent($yasmine, ['titre' => 'Plus tard', 'debut' => $this->at('+20 days 10:00'), 'fin' => $this->at('+20 days 12:00')]);
        $this->api('POST', "/api/evenements/{$later['id']}/participation", null, $sami);

        $from = (new \DateTimeImmutable('+15 days'))->format('Y-m-d');
        $to = (new \DateTimeImmutable('+25 days'))->format('Y-m-d');
        [, $list] = $this->api('GET', "/api/evenements?du=$from&au=$to", null, $sami);
        self::assertSame(['Plus tard'], array_column($list['items'], 'titre'));

        [, $list] = $this->api('GET', '/api/evenements?mes=1', null, $sami);
        self::assertSame(['Plus tard'], array_column($list['items'], 'titre'));
        self::assertTrue($list['items'][0]['participe']);

        self::assertSame(422, $this->api('GET', "/api/evenements?du=$from", null, $sami)[0], '"au" missing');
        self::assertSame(422, $this->api('GET', '/api/evenements?du=2026-01-01&au=2026-06-01', null, $sami)[0], 'More than 62 days');
    }

    public function testLeavingTheGroupCancelsRegistrationsToItsEvents(): void
    {
        [, $yasmine] = $this->createStudent('yasmine@isetr.tn');
        [, $sami] = $this->createStudent('sami@isetr.tn');
        $groupId = $this->group($yasmine, [$sami]);
        [, $event] = $this->createEvent($yasmine, ['groupeId' => $groupId]);
        $this->api('POST', "/api/evenements/{$event['id']}/participation", null, $sami);

        $this->api('POST', "/api/groupes/$groupId/quitter", null, $sami);

        [, $detail] = $this->api('GET', "/api/evenements/{$event['id']}", null, $yasmine);
        self::assertSame(1, $detail['participants']);
        self::assertSame(403, $this->api('GET', "/api/evenements/{$event['id']}", null, $sami)[0]);
    }
}
