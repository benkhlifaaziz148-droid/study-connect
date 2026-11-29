<?php

namespace App\Dto;

use App\Enum\Annee;
use App\Enum\Filiere;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PUT /api/me (modifierProfil). Email and password are not editable here:
 * the email is the login identifier inside the JWT, the password has its own reset flow.
 */
final class UpdateProfileRequest
{
    public const MAX_COMPETENCES = 15;
    public const MAX_COMPETENCE_LENGTH = 30;
    public const MAX_BIO_LENGTH = 500;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public readonly string $prenom;

    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public readonly string $nom;

    #[Assert\NotNull(message: 'La filière est obligatoire (DSI, SEM, RESEAU, MPDAM, BI, IDERIA).')]
    public readonly ?Filiere $filiere;

    #[Assert\NotNull(message: "L'année est obligatoire (L1, L2, L3, M1, M2).")]
    public readonly ?Annee $annee;

    #[Assert\Length(max: self::MAX_BIO_LENGTH, maxMessage: 'La biographie ne doit pas dépasser {{ limit }} caractères.')]
    public readonly ?string $biographie;

    /** @var string[] */
    #[Assert\Count(max: self::MAX_COMPETENCES, maxMessage: 'Maximum {{ limit }} compétences.')]
    #[Assert\All([
        new Assert\Length(
            min: 1,
            max: self::MAX_COMPETENCE_LENGTH,
            maxMessage: 'Une compétence ne doit pas dépasser {{ limit }} caractères.',
        ),
        new Assert\Regex(
            pattern: '/^[\p{L}\p{N} .+#\/&-]+$/u',
            message: 'Une compétence ne peut contenir que des lettres, chiffres, espaces et . + # / & -',
        ),
    ])]
    public readonly array $competences;

    /**
     * @param string[] $competences
     */
    public function __construct(
        string $prenom = '',
        string $nom = '',
        ?Filiere $filiere = null,
        ?Annee $annee = null,
        ?string $biographie = null,
        array $competences = [],
    ) {
        $this->prenom = trim($prenom);
        $this->nom = trim($nom);
        $this->filiere = $filiere;
        $this->annee = $annee;

        $bio = $biographie !== null ? trim($biographie) : null;
        $this->biographie = $bio === '' ? null : $bio;

        $this->competences = self::normalizeCompetences($competences);
    }

    /**
     * Trim, collapse spaces, drop empty items and case-insensitive duplicates ("react" = "React"),
     * keeping the first spelling and the original order.
     *
     * @return string[]
     */
    public static function normalizeCompetences(array $items): array
    {
        $result = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $tag = preg_replace('/\s+/u', ' ', trim((string) $item));
            if ($tag === '' || $tag === null) {
                continue;
            }
            $key = mb_strtolower($tag);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $tag;
            }
        }

        return $result;
    }
}
