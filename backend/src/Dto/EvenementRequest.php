<?php

namespace App\Dto;

use App\Entity\Evenement;
use App\Enum\TypeEvenement;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Body of POST /api/evenements and PUT /api/evenements/{id} (JSON).
 * Dates: ISO 8601 with a time zone ("2026-12-05T13:00:00.000Z", sent by the React app).
 * groupeId: one of my groups, or null for a public event (ignored on update: an event never changes group).
 */
final class EvenementRequest
{
    public const MAX_DURATION_DAYS = 7;

    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    #[Assert\Length(min: 3, max: Evenement::TITLE_MAX, minMessage: 'Le titre doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le titre ne doit pas dépasser {{ limit }} caractères.')]
    public readonly string $titre;

    #[Assert\Length(max: 2000, maxMessage: 'La description ne doit pas dépasser {{ limit }} caractères.')]
    public readonly ?string $description;

    #[Assert\NotNull(message: 'Choisissez le type d’événement.')]
    public readonly ?TypeEvenement $type;

    public readonly ?\DateTimeImmutable $debut;
    public readonly ?\DateTimeImmutable $fin;

    #[Assert\Length(max: 150, maxMessage: 'Le lieu ne doit pas dépasser {{ limit }} caractères.')]
    public readonly ?string $lieu;

    #[Assert\Length(max: 2048)]
    #[Assert\Url(message: "Le lien de la visio n'est pas une URL valide (https://…).", protocols: ['http', 'https'], requireTld: true)]
    public readonly ?string $lienVisio;

    #[Assert\Range(notInRangeMessage: 'La capacité doit être comprise entre {{ min }} et {{ max }} personnes.', min: 2, max: 500)]
    public readonly ?int $capacite;

    #[Assert\Positive]
    public readonly ?int $groupeId;

    private bool $badDebut = false;
    private bool $badFin = false;

    public function __construct(
        string $titre = '',
        ?string $description = null,
        ?TypeEvenement $type = null,
        ?string $debut = null,
        ?string $fin = null,
        ?string $lieu = null,
        ?string $lienVisio = null,
        int|string|null $capacite = null,
        int|string|null $groupeId = null,
    ) {
        $this->titre = trim(preg_replace('/\s+/u', ' ', $titre) ?? '');
        $this->description = self::blankToNull($description);
        $this->type = $type;
        [$this->debut, $this->badDebut] = self::parseDate($debut);
        [$this->fin, $this->badFin] = self::parseDate($fin);
        $this->lieu = self::blankToNull($lieu !== null ? preg_replace('/\s+/u', ' ', $lieu) : null);
        $this->lienVisio = self::blankToNull($lienVisio);
        $this->capacite = $capacite === null || $capacite === '' ? null : (int) $capacite;
        $this->groupeId = $groupeId === null || $groupeId === '' ? null : (int) $groupeId;
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->debut === null) {
            $context->buildViolation($this->badDebut ? 'Date de début invalide.' : 'La date de début est obligatoire.')->atPath('debut')->addViolation();
        }
        if ($this->fin === null) {
            $context->buildViolation($this->badFin ? 'Date de fin invalide.' : 'La date de fin est obligatoire.')->atPath('fin')->addViolation();
        }
        if ($this->debut === null || $this->fin === null) {
            return;
        }
        if ($this->fin <= $this->debut) {
            $context->buildViolation('La fin doit être après le début.')->atPath('fin')->addViolation();
        } elseif ($this->fin > $this->debut->modify('+' . self::MAX_DURATION_DAYS . ' days')) {
            $context->buildViolation('Un événement dure au maximum ' . self::MAX_DURATION_DAYS . ' jours.')->atPath('fin')->addViolation();
        }
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    /** @return array{0: ?\DateTimeImmutable, 1: bool} [date, given but invalid] */
    private static function parseDate(?string $value): array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return [null, false];
        }
        // A time zone is required: "2026-12-05T14:00" alone would be ambiguous.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            return [null, true];
        }
        try {
            return [(new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC')), false];
        } catch (\Exception) {
            return [null, true];
        }
    }
}
