<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Membership;
use App\Enum\GroupRole;
use App\Exception\GroupRuleException;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Business rules of Module 3 (Rejoindre / Quitter / administration).
 * Every rule lives here so the controller stays thin and the rules are easy to test.
 */
final class GroupMembershipService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MembershipRepository $memberships,
    ) {
    }

    /** Creation: the creator automatically becomes the group's administrator. */
    public function create(Group $group, Etudiant $createur): void
    {
        new Membership($createur, $group, GroupRole::ADMIN);
        $this->em->persist($group);
        $this->em->flush();
    }

    /**
     * "Rejoindre": refused if the student is already a member or if the quota is reached.
     * The group row is locked (SELECT … FOR UPDATE) during the check, so two students
     * cannot take the last place at the same moment.
     */
    public function join(Group $group, Etudiant $etudiant): Membership
    {
        return $this->em->wrapInTransaction(function () use ($group, $etudiant): Membership {
            $this->em->lock($group, LockMode::PESSIMISTIC_WRITE);

            if ($this->memberships->findOneFor($group, $etudiant) !== null) {
                throw new GroupRuleException('Vous êtes déjà membre de ce groupe.');
            }
            if ($this->memberships->countMembers($group) >= $group->getQuota()) {
                throw new GroupRuleException(sprintf('Ce groupe est complet (%d/%d).', $group->getQuota(), $group->getQuota()));
            }

            $membership = new Membership($etudiant, $group);
            $this->em->persist($membership);
            $this->em->flush();

            return $membership;
        });
    }

    /**
     * "Quitter": any member can leave, except the last administrator while other members remain
     * (they must hand over the role first, or delete the group).
     */
    public function leave(Group $group, Etudiant $etudiant): void
    {
        $membership = $this->memberships->findOneFor($group, $etudiant)
            ?? throw new GroupRuleException("Vous n'êtes pas membre de ce groupe.");

        if ($membership->isAdmin() && $this->memberships->countAdmins($group) === 1) {
            if ($this->memberships->countMembers($group) > 1) {
                throw new GroupRuleException("Vous êtes l'administrateur : transférez d'abord ce rôle à un autre membre, ou supprimez le groupe.");
            }
            throw new GroupRuleException("Vous êtes le seul membre : supprimez le groupe au lieu de le quitter.");
        }

        $group->removeMembership($membership);
        $this->em->remove($membership);
        $this->em->flush();
    }

    /** Admin removes a member (permission checked by GroupVoter in the controller). */
    public function removeMember(Group $group, Etudiant $admin, Etudiant $target): void
    {
        if ($admin->getId() === $target->getId()) {
            throw new GroupRuleException('Pour partir, utilisez « Quitter le groupe ».');
        }

        $membership = $this->memberships->findOneFor($group, $target)
            ?? throw new GroupRuleException("Cet étudiant n'est pas membre du groupe.", 404);

        if ($membership->isAdmin()) {
            throw new GroupRuleException("Impossible de retirer un administrateur.");
        }

        $group->removeMembership($membership);
        $this->em->remove($membership);
        $this->em->flush();
    }

    /** Admin hands over the administrator role to another member (and becomes a regular member). */
    public function transferAdmin(Group $group, Etudiant $admin, Etudiant $target): void
    {
        if ($admin->getId() === $target->getId()) {
            throw new GroupRuleException('Vous êtes déjà administrateur.');
        }

        $from = $this->memberships->findOneFor($group, $admin)
            ?? throw new GroupRuleException("Vous n'êtes pas membre de ce groupe.", 403);
        $to = $this->memberships->findOneFor($group, $target)
            ?? throw new GroupRuleException("Cet étudiant n'est pas membre du groupe.", 404);

        $to->setRole(GroupRole::ADMIN);
        $from->setRole(GroupRole::MEMBRE);
        $this->em->flush();
    }
}
