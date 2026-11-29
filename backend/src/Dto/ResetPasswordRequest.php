<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Body of POST /api/reset-password. Same password rules as registration. */
final class ResetPasswordRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le token est obligatoire.')]
        public readonly string $token = '',

        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins 12 caractères.')]
        #[Assert\Regex(
            pattern: '/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).+$/',
            message: 'Le mot de passe doit contenir une majuscule, un chiffre et un symbole.'
        )]
        public readonly string $password = '',
    ) {
    }
}
