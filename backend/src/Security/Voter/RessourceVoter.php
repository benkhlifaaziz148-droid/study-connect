<?php

namespace App\Security\Voter;

use App\Entity\Commentaire;
use App\Entity\Etudiant;
use App\Entity\Ressource;
use App\Repository\MembershipRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Rights on resources (Module 5):
 *  - VIEW (see, download, like, comment): any member of the resource's group;
 *  - DELETE a resource / DELETE_COMMENT: its author, or an administrator of the group (moderation).
 *
 * @extends Voter<string, Ressource|Commentaire>
 */
final class RessourceVoter extends Voter
{
    public const VIEW = 'RESSOURCE_VIEW';
    public const DELETE = 'RESSOURCE_DELETE';
    public const DELETE_COMMENT = 'COMMENT_DELETE';

    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (\in_array($attribute, [self::VIEW, self::DELETE], true) && $subject instanceof Ressource)
            || ($attribute === self::DELETE_COMMENT && $subject instanceof Commentaire);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Etudiant) {
            return false;
        }

        $ressource = $subject instanceof Commentaire ? $subject->getRessource() : $subject;
        $membership = $this->memberships->findOneFor($ressource->getGroupe(), $user);
        if ($membership === null) {
            $vote?->addReason("L'étudiant n'est pas membre du groupe de la ressource.");

            return false;
        }

        return match ($attribute) {
            self::VIEW => true,
            self::DELETE => $ressource->estDeAuteur($user) || $membership->isAdmin(),
            self::DELETE_COMMENT => $subject->getAuteur()?->getId() === $user->getId() || $membership->isAdmin(),
            default => false,
        };
    }
}
