<?php

namespace App\Security;

use App\Entity\Etudiant;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Runs on every login (json_login) AND on every API request (jwt firewall):
 * a suspended account can't log in, and the token it already has stops working immediately.
 */
final class UserChecker implements UserCheckerInterface
{
    public const SUSPENDED_MESSAGE = 'Ce compte a été suspendu par un administrateur.';

    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof Etudiant && $user->isSuspendu()) {
            throw new CustomUserMessageAccountStatusException(self::SUSPENDED_MESSAGE);
        }
    }

    public function checkPostAuth(UserInterface $user, mixed $token = null): void
    {
    }
}
