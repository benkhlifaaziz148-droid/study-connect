<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Enum\GroupRole;
use App\Enum\TypeNotification;
use App\Repository\MembershipRepository;
use App\Service\Google\GoogleCalendarSync;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deletes a student account (administration), keeping every group usable:
 *  - group where they are the ONLY administrator and others remain → the oldest member becomes administrator;
 *  - group where they are alone → the group is deleted (with its files);
 *  - their Google Agenda link is revoked, their profile photo deleted;
 *  - their messages, resources, comments and events stay, shown as "Ancien membre" (SET NULL);
 *    memberships, sign-ups, likes and notifications go with the account (CASCADE).
 */
final class AccountDeletion
{
    public function __construct(
        private readonly MembershipRepository $memberships,
        private readonly GroupDeletion $groups,
        private readonly GoogleCalendarSync $google,
        private readonly PhotoStorage $photos,
        private readonly Notifier $notifier,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @return array{groupesSupprimes: int, adminsTransferes: int} */
    public function delete(Etudiant $etudiant, Etudiant $by): array
    {
        $deleted = 0;
        $transferred = 0;

        foreach ($this->memberships->findBy(['etudiant' => $etudiant]) as $membership) {
            if (!$membership->isAdmin()) {
                continue;
            }
            $group = $membership->getGroupe();
            $others = array_values(array_filter($this->memberships->findMembersOf($group), fn ($m) => $m->getEtudiant()->getId() !== $etudiant->getId()));

            if ($others === []) {
                $this->groups->delete($group, null, null);
                ++$deleted;
            } elseif (array_filter($others, fn ($m) => $m->isAdmin()) === []) {
                // findMembersOf: admins first, then by join date → the first one is the oldest member.
                $heir = $others[0];
                $heir->setRole(GroupRole::ADMIN);
                $this->em->flush();
                $this->notifier->notify([$heir->getEtudiant()], TypeNotification::GROUPE_ADMIN, null, \sprintf('Vous êtes maintenant administrateur de « %s » (l’ancien administrateur a quitté StudyConnect).', $group->getNom()), '/groupes/' . $group->getId());
                ++$transferred;
            }
        }

        $this->google->disconnect($etudiant);
        $photo = $etudiant->getPhoto();

        $this->em->remove($etudiant);
        $this->em->flush();
        $this->photos->delete($photo);

        return ['groupesSupprimes' => $deleted, 'adminsTransferes' => $transferred];
    }
}
