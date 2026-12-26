<?php

namespace App\Security;

use App\Entity\Etudiant;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\InvalidTokenException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Ties each JWT to the current password: after a password change or reset, every token issued
 * before stops working at once (a stolen session does not survive the reset).
 * The claim is a keyed hash (HMAC): it reveals nothing about the password.
 */
final class TokenFingerprint
{
    private const CLAIM = 'pwd';

    public function __construct(#[Autowire('%kernel.secret%')] #[\SensitiveParameter] private readonly string $secret)
    {
    }

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function add(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof Etudiant) {
            $event->setData([...$event->getData(), self::CLAIM => $this->of($user)]);
        }
    }

    #[AsEventListener(event: Events::JWT_AUTHENTICATED)]
    public function check(JWTAuthenticatedEvent $event): void
    {
        $user = $event->getToken()->getUser();
        if ($user instanceof Etudiant && !hash_equals($this->of($user), (string) ($event->getPayload()[self::CLAIM] ?? ''))) {
            throw new InvalidTokenException('The password has changed since this token was issued.');
        }
    }

    private function of(Etudiant $user): string
    {
        return substr(hash_hmac('sha256', (string) $user->getPassword(), $this->secret), 0, 32);
    }
}
