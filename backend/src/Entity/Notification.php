<?php

namespace App\Entity;

use App\Enum\TypeNotification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A notification for one student (Sprint 7): "Sami a écrit dans « Projet Web »", "Ines participe à…".
 *
 *  - texte/lien are written when the notification is created (simple to display, keeps the context
 *    even if the group or event is deleted later);
 *  - cle + compteur: repetitive notifications are GROUPED while unread (one "5 nouveaux messages dans
 *    « Projet Web »" instead of 5 lines). The same key on an unread notification updates it.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'idx_notification_destinataire', columns: ['destinataire_id', 'lue_le', 'id'])]
#[ORM\Index(name: 'idx_notification_cle', columns: ['destinataire_id', 'cle'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $destinataire;

    // Who did it (null: system reminder, or account deleted).
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $acteur;

    #[ORM\Column(length: 30, enumType: TypeNotification::class)]
    private TypeNotification $type;

    #[ORM\Column(length: 255)]
    private string $texte;

    // Path in the React app, e.g. "/groupes/7/discussion".
    #[ORM\Column(length: 255)]
    private string $lien;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $cle;

    #[ORM\Column]
    private int $compteur = 1;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lueLe = null;

    // Last activity (moved forward when grouped).
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Etudiant $destinataire, TypeNotification $type, ?Etudiant $acteur, string $texte, string $lien, ?string $cle = null)
    {
        $this->destinataire = $destinataire;
        $this->type = $type;
        $this->acteur = $acteur;
        $this->texte = mb_substr($texte, 0, 255);
        $this->lien = $lien;
        $this->cle = $cle;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getDestinataire(): Etudiant { return $this->destinataire; }
    public function getActeur(): ?Etudiant { return $this->acteur; }
    public function getType(): TypeNotification { return $this->type; }
    public function getTexte(): string { return $this->texte; }
    public function getLien(): string { return $this->lien; }
    public function getCle(): ?string { return $this->cle; }
    public function getCompteur(): int { return $this->compteur; }
    public function getLueLe(): ?\DateTimeImmutable { return $this->lueLe; }
    public function isLue(): bool { return $this->lueLe !== null; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    /** One more occurrence of a grouped notification. */
    public function regrouper(?Etudiant $acteur, string $texte): static
    {
        ++$this->compteur;
        $this->acteur = $acteur;
        $this->texte = mb_substr($texte, 0, 255);
        $this->createdAt = new \DateTimeImmutable();

        return $this;
    }

    public function marquerLue(): static
    {
        $this->lueLe ??= new \DateTimeImmutable();

        return $this;
    }
}
