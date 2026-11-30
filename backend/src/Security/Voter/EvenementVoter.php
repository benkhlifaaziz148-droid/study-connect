<?php

namespace App\Security\Voter;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Repository\MembershipRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Rights on events (Module 6):
 *  - VIEW (see, take part): every student for a public event, the members of the group otherwise;
 *  - EDIT / DELETE: the organizer, or an administrator of the event's group (moderation).
 *
 * @extends Voter<string, Evenement>
 */
final class EvenementVoter extends Voter
{
    public const VIEW = 'EVENEMENT_VIEW';
    public const EDIT = 'EVENEMENT_EDIT';
    public const DELETE = 'EVENEMENT_DELETE';

    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT, self::DELETE], true) && $subject instanceof Evenement;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Etudiant) {
            return false;
        }

        $groupe = $subject->getGroupe();
        $membership = $groupe !== null ? $this->memberships->findOneFor($groupe, $user) : null;

        if ($groupe !== null && $membership === null) {
            $vote?->addReason("L'étudiant n'est pas membre du groupe de l'événement.");

            return false;
        }

        return match ($attribute) {
            self::VIEW => true,
            self::EDIT, self::DELETE => $subject->estDuCreateur($user) || ($membership?->isAdmin() ?? false),
            default => false,
        };
    }
}
