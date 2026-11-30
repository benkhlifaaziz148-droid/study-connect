<?php

namespace App\Entity;

use App\Repository\ParticipationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * "Je participe": student ↔ event. UNIQUE (etudiant, evenement) → one registration per student.
 * googleSyncedAt: when the event was last written to the student's Google Agenda (null = not there).
 */
#[ORM\Entity(repositoryClass: ParticipationRepository::class)]
#[ORM\Table(name: 'participation')]
#[ORM\UniqueConstraint(name: 'uniq_participation_etudiant_evenement', columns: ['etudiant_id', 'evenement_id'])]
class Participation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(inversedBy: 'participations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Evenement $evenement;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $googleSyncedAt = null;

    public function __construct(Etudiant $etudiant, Evenement $evenement)
    {
        $this->etudiant = $etudiant;
        $this->evenement = $evenement;
        $this->createdAt = new \DateTimeImmutable();
        $evenement->addParticipation($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function getEvenement(): Evenement { return $this->evenement; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getGoogleSyncedAt(): ?\DateTimeImmutable { return $this->googleSyncedAt; }
    public function isSynchronise(): bool { return $this->googleSyncedAt !== null; }

    public function markSynchronise(bool $synced = true): static
    {
        $this->googleSyncedAt = $synced ? new \DateTimeImmutable() : null;

        return $this;
    }
}
