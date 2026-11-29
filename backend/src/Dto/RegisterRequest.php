<?php

namespace App\Dto;

use App\Enum\Annee;
use App\Enum\Filiere;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/register (multipart/form-data, plus the "photo" file handled by the controller).
 * Symfony maps the request onto this object and validates it before the controller runs;
 * invalid input returns HTTP 422 with the list of violations.
 * Names and email are normalized (trimmed, email lowercased) BEFORE validation.
 */
final class RegisterRequest
{
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public readonly string $nom;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public readonly string $prenom;

    #[Assert\NotBlank(message: "L'email est obligatoire.")]
    #[Assert\Email(message: "L'email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public readonly string $email;

    // "Mot de passe robuste": 12+ chars, an uppercase letter, a digit and a symbol. Never trimmed.
    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins 12 caractères.')]
    #[Assert\Regex(
        pattern: '/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).+$/',
        message: 'Le mot de passe doit contenir une majuscule, un chiffre et un symbole.'
    )]
    public readonly string $password;

    #[Assert\NotNull(message: 'La filière est obligatoire (DSI, SEM, RESEAU, MPDAM, BI, IDERIA).')]
    public readonly ?Filiere $filiere;

    #[Assert\NotNull(message: "L'année est obligatoire (L1, L2, L3, M1, M2).")]
    public readonly ?Annee $annee;

    public function __construct(
        string $nom = '',
        string $prenom = '',
        string $email = '',
        string $password = '',
        ?Filiere $filiere = null,
        ?Annee $annee = null,
    ) {
        $this->nom = trim($nom);
        $this->prenom = trim($prenom);
        $this->email = mb_strtolower(trim($email));
        $this->password = $password;
        $this->filiere = $filiere;
        $this->annee = $annee;
    }
}
