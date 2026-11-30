<?php

namespace App\Entity;

use App\Enum\TypeEvenement;
use App\Repository\EvenementRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Event (Module 6): révision, atelier, soutenance… with start/end dates, a place or an online link
 * and an optional capacity.
 *  - groupe set  → reserved to the members of that group
 *  - groupe null → public event, visible to every student
 * Dates are always stored in UTC; the React app shows them in the student's time zone.
 */
#[ORM\Entity(repositoryClass: EvenementRepository::class)]
#[ORM\Table(name: 'evenement')]
#[ORM\Index(name: 'idx_evenement_debut', columns: ['debut'])]
class Evenement
{
    public const TITLE_MAX = 150;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'groupe_id', nullable: true, onDelete: 'CASCADE')]
    private ?Group $groupe;

    // Kept if the organizer's account disappears ("Ancien membre").
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $createur;

    #[ORM\Column(length: self::TITLE_MAX)]
    private string $titre;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 12, enumType: TypeEvenement::class)]
    private TypeEvenement $type;

    #[ORM\Column]
    private \DateTimeImmutable $debut;

    #[ORM\Column]
    private \DateTimeImmutable $fin;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $lieu = null;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $lienVisio = null;

    // null = unlimited
    #[ORM\Column(nullable: true)]
    private ?int $capacite = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Participation> */
    #[ORM\OneToMany(targetEntity: Participation::class, mappedBy: 'evenement', cascade: ['remove'], orphanRemoval: true, fetch: 'EXTRA_LAZY')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $participations;

    public function __construct(?Group $groupe, Etudiant $createur, TypeEvenement $type, string $titre, \DateTimeImmutable $debut, \DateTimeImmutable $fin)
    {
        $this->groupe = $groupe;
        $this->createur = $createur;
        $this->type = $type;
        $this->titre = $titre;
        $this->setDates($debut, $fin);
        $this->createdAt = new \DateTimeImmutable();
        $this->participations = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getGroupe(): ?Group { return $this->groupe; }
    public function getCreateur(): ?Etudiant { return $this->createur; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $titre): static { $this->titre = $titre; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getType(): TypeEvenement { return $this->type; }
    public function setType(TypeEvenement $type): static { $this->type = $type; return $this; }

    public function getDebut(): \DateTimeImmutable { return $this->debut; }
    public function getFin(): \DateTimeImmutable { return $this->fin; }

    public function setDates(\DateTimeImmutable $debut, \DateTimeImmutable $fin): static
    {
        $utc = new \DateTimeZone('UTC');
        $this->debut = $debut->setTimezone($utc);
        $this->fin = $fin->setTimezone($utc);

        return $this;
    }

    public function getLieu(): ?string { return $this->lieu; }
    public function setLieu(?string $lieu): static { $this->lieu = $lieu; return $this; }

    public function getLienVisio(): ?string { return $this->lienVisio; }
    public function setLienVisio(?string $lienVisio): static { $this->lienVisio = $lienVisio; return $this; }

    public function getCapacite(): ?int { return $this->capacite; }
    public function setCapacite(?int $capacite): static { $this->capacite = $capacite; return $this; }

    /** @return Collection<int, Participation> */
    public function getParticipations(): Collection { return $this->participations; }

    public function addParticipation(Participation $p): static
    {
        if (!$this->participations->contains($p)) {
            $this->participations->add($p);
        }

        return $this;
    }

    public function removeParticipation(Participation $p): static
    {
        $this->participations->removeElement($p);

        return $this;
    }

    public function getNombreParticipants(): int { return $this->participations->count(); }

    public function isComplet(): bool
    {
        return $this->capacite !== null && $this->getNombreParticipants() >= $this->capacite;
    }

    public function isTermine(?\DateTimeImmutable $now = null): bool
    {
        return $this->fin <= ($now ?? new \DateTimeImmutable());
    }

    public function estDuCreateur(Etudiant $e): bool { return $this->createur?->getId() === $e->getId(); }
}
