<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Comment on a resource (Module 5). Plain text, shown as text (never HTML). */
#[ORM\Entity]
#[ORM\Table(name: 'commentaire')]
class Commentaire
{
    public const MAX_LENGTH = 1000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'commentaires')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ressource $ressource;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $auteur;

    #[ORM\Column(type: Types::TEXT)]
    private string $contenu;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Ressource $ressource, Etudiant $auteur, string $contenu)
    {
        $this->ressource = $ressource;
        $this->auteur = $auteur;
        $this->contenu = $contenu;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRessource(): Ressource { return $this->ressource; }
    public function getAuteur(): ?Etudiant { return $this->auteur; }
    public function getContenu(): string { return $this->contenu; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
