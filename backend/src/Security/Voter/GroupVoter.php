<?php

namespace App\Security\Voter;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Repository\MembershipRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Administrator rights on a group (Module 3): only a member with the ADMIN role can
 * edit the group, remove members, hand over the role or delete the group.
 * Used in controllers with $this->denyAccessUnlessGranted(GroupVoter::EDIT, $group).
 *
 * @extends Voter<string, Group>
 */
final class GroupVoter extends Voter
{
    public const EDIT = 'GROUP_EDIT';
    public const DELETE = 'GROUP_DELETE';
    public const MANAGE_MEMBERS = 'GROUP_MANAGE_MEMBERS';

    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::EDIT, self::DELETE, self::MANAGE_MEMBERS], true) && $subject instanceof Group;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Etudiant) {
            return false;
        }

        // Same rule for the 3 rights today; kept separate so they can diverge later
        // (e.g. a "modérateur" role allowed to manage members but not to delete).
        $isAdmin = $this->memberships->findOneFor($subject, $user)?->isAdmin() ?? false;
        if (!$isAdmin) {
            $vote?->addReason("L'étudiant n'est pas administrateur de ce groupe.");
        }

        return $isAdmin;
    }
}
