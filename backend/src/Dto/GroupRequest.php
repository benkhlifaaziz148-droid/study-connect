<?php

namespace App\Dto;

use App\Entity\Group;
use App\Enum\Filiere;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/groupes and PUT /api/groupes/{id}.
 * filiere = null means "Toutes filières". Tags are cleaned: "#PFE" → "PFE", duplicates removed.
 */
final class GroupRequest
{
    public const MAX_TAGS = 8;
    public const MAX_TAG_LENGTH = 20;

    #[Assert\NotBlank(message: 'Le nom du groupe est obligatoire.')]
    #[Assert\Length(min: 3, max: 100, minMessage: 'Le nom doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    public readonly string $nom;

    #[Assert\Length(max: 1000, maxMessage: 'La description ne doit pas dépasser {{ limit }} caractères.')]
    public readonly ?string $description;

    public readonly ?Filiere $filiere;

    #[Assert\NotNull(message: 'Le quota est obligatoire.')]
    #[Assert\Range(
        notInRangeMessage: 'Le quota doit être compris entre {{ min }} et {{ max }} membres.',
        min: Group::QUOTA_MIN,
        max: Group::QUOTA_MAX,
    )]
    public readonly ?int $quota;

    /** @var string[] */
    #[Assert\Count(max: self::MAX_TAGS, maxMessage: 'Maximum {{ limit }} tags.')]
    #[Assert\All([
        new Assert\Length(max: self::MAX_TAG_LENGTH, maxMessage: 'Un tag ne doit pas dépasser {{ limit }} caractères.'),
        new Assert\Regex(pattern: '/^[\p{L}\p{N}.+#\/&-]+$/u', message: 'Un tag ne peut contenir que des lettres, chiffres et . + # / & - (sans espace).'),
    ])]
    public readonly array $tags;

    /** @param string[] $tags */
    public function __construct(
        string $nom = '',
        ?string $description = null,
        ?Filiere $filiere = null,
        ?int $quota = null,
        array $tags = [],
    ) {
        $this->nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? '');
        $description = $description !== null ? trim($description) : null;
        $this->description = $description === '' ? null : $description;
        $this->filiere = $filiere;
        $this->quota = $quota;
        $this->tags = self::normalizeTags($tags);
    }

    /** @return string[] */
    public static function normalizeTags(array $items): array
    {
        $result = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $tag = ltrim(trim((string) $item), '#');
            if ($tag === '') {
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
