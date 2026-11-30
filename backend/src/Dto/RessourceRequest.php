<?php

namespace App\Dto;

use App\Entity\Ressource;
use App\Enum\TypeRessource;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Fields of POST /api/groupes/{id}/ressources (multipart/form-data: the file goes in "fichier").
 * type DOCUMENT → a file is required (checked by RessourceFileStorage); type LIEN → a valid http(s) URL.
 * Tags: "#Symfony" → "Symfony", duplicates removed, 8 max, no spaces.
 */
final class RessourceRequest
{
    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    #[Assert\Length(min: 3, max: Ressource::TITLE_MAX, minMessage: 'Le titre doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le titre ne doit pas dépasser {{ limit }} caractères.')]
    public readonly string $titre;

    #[Assert\Length(max: 2000, maxMessage: 'La description ne doit pas dépasser {{ limit }} caractères.')]
    public readonly ?string $description;

    #[Assert\NotNull(message: 'Choisissez le type : document ou lien.')]
    public readonly ?TypeRessource $type;

    #[Assert\Length(max: 2048)]
    #[Assert\Url(message: "L'adresse n'est pas une URL valide (http:// ou https://).", protocols: ['http', 'https'], requireTld: true)]
    public readonly ?string $url;

    /** @var string[] */
    #[Assert\Count(max: 8, maxMessage: 'Maximum {{ limit }} tags.')]
    #[Assert\All([
        new Assert\Length(max: 20, maxMessage: 'Un tag ne doit pas dépasser {{ limit }} caractères.'),
        new Assert\Regex(pattern: '/^[\p{L}\p{N}.+#\/&-]+$/u', message: 'Un tag ne peut contenir que des lettres, chiffres et . + # / & - (sans espace).'),
    ])]
    public readonly array $tags;

    /** @param string[]|string $tags array, or "a, b, c" */
    public function __construct(
        string $titre = '',
        ?string $description = null,
        ?TypeRessource $type = null,
        ?string $url = null,
        array|string $tags = [],
    ) {
        $this->titre = trim(preg_replace('/\s+/u', ' ', $titre) ?? '');
        $description = $description !== null ? trim($description) : null;
        $this->description = $description === '' ? null : $description;
        $this->type = $type;
        $url = $url !== null ? trim($url) : null;
        $this->url = $url === '' ? null : $url;
        $this->tags = GroupRequest::normalizeTags(\is_string($tags) ? explode(',', $tags) : $tags);
    }

    #[Assert\Callback]
    public function validateLink(ExecutionContextInterface $context): void
    {
        if ($this->type === TypeRessource::LIEN && $this->url === null) {
            $context->buildViolation("L'adresse du lien est obligatoire.")->atPath('url')->addViolation();
        }
    }
}
