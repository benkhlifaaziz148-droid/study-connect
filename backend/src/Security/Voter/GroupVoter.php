<?php

namespace App\Security\Voter;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Repository\MembershipRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Rights on a group. Module 3: only a member with the ADMIN role can
 * edit the group, remove members, hand over the role or delete the group. Module 4: CHAT = any member.
 * Used in controllers with $this->denyAccessUnlessGranted(GroupVoter::EDIT, $group).
 *
 * @extends Voter<string, Group>
 */
final class GroupVoter extends Voter
{
    public const EDIT = 'GROUP_EDIT';
    public const DELETE = 'GROUP_DELETE';
    public const MANAGE_MEMBERS = 'GROUP_MANAGE_MEMBERS';
    // Any member (any role): the group chat and the group's resources are reserved to them.
    public const CHAT = 'GROUP_CHAT';
    public const MEMBER = 'GROUP_MEMBER';

    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::EDIT, self::DELETE, self::MANAGE_MEMBERS, self::CHAT, self::MEMBER], true) && $subject instanceof Group;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Etudiant) {
            return false;
        }

        $membership = $this->memberships->findOneFor($subject, $user);

        if ($attribute === self::CHAT || $attribute === self::MEMBER) {
            if ($membership === null) {
                $vote?->addReason("L'étudiant n'est pas membre de ce groupe.");
            }

            return $membership !== null;
        }

        // Same rule for the 3 admin rights today; kept separate so they can diverge later
        // (e.g. a "modérateur" role allowed to manage members but not to delete).
        $isAdmin = $membership?->isAdmin() ?? false;
        if (!$isAdmin) {
            $vote?->addReason("L'étudiant n'est pas administrateur de ce groupe.");
        }

        return $isAdmin;
    }
}
