<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Repository\EvenementRepository;
use App\Repository\ParticipationRepository;
use App\Service\Google\GoogleCalendarSync;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Keeps events consistent with group membership:
 *  - a group is deleted → its events go too (ON DELETE CASCADE), but first they are removed
 *    from the participants' Google Agenda (the database can't do that);
 *  - a student leaves / is removed from a group → their registrations to the group's upcoming events are cancelled.
 */
final class EvenementCleanup
{
    public function __construct(
        private readonly EvenementRepository $evenements,
        private readonly ParticipationRepository $participations,
        private readonly GoogleCalendarSync $google,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Call BEFORE removing the group. */
    public function beforeGroupDeleted(Group $group): void
    {
        foreach ($this->evenements->upcomingOfGroup($group->getId()) as $evenement) {
            $this->google->removeEverywhere($evenement);
        }
    }

    public function afterMemberLeft(Group $group, Etudiant $etudiant): void
    {
        $participations = $this->participations->upcomingInGroupFor($etudiant, $group->getId());
        foreach ($participations as $participation) {
            $this->google->remove($participation);
            $participation->getEvenement()->removeParticipation($participation);
            $this->em->remove($participation);
        }
        if ($participations !== []) {
            $this->em->flush();
        }
    }
}
