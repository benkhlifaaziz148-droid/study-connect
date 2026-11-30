<?php

namespace App\Entity;

use App\Repository\MessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chat message of a work group (Module 4). Persisted in MySQL so the history survives;
 * delivered in real time through the Mercure hub.
 */
#[ORM\Entity(repositoryClass: MessageRepository::class)]
#[ORM\Table(name: 'message')]
// History is read per group, newest first: (groupe_id, id) makes that query an index scan.
#[ORM\Index(name: 'idx_message_groupe_id', columns: ['groupe_id', 'id'])]
class Message
{
    public const MAX_LENGTH = 2000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'groupe_id', nullable: false, onDelete: 'CASCADE')]
    private Group $groupe;

    // Kept when the author's account is deleted ("Ancien membre" is shown).
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $auteur;

    #[ORM\Column(type: Types::TEXT)]
    private string $contenu;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Group $groupe, Etudiant $auteur, string $contenu)
    {
        $this->groupe = $groupe;
        $this->auteur = $auteur;
        $this->contenu = $contenu;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getGroupe(): Group { return $this->groupe; }
    public function getAuteur(): ?Etudiant { return $this->auteur; }
    public function getContenu(): string { return $this->contenu; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
