<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * "J'aime" on a resource. Table "ressource_like" (LIKE is a reserved SQL word).
 * UNIQUE (etudiant, ressource): one like per student and resource, even with concurrent clicks.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ressource_like')]
#[ORM\UniqueConstraint(name: 'uniq_like_etudiant_ressource', columns: ['etudiant_id', 'ressource_id'])]
class Like
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(inversedBy: 'likes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ressource $ressource;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Etudiant $etudiant, Ressource $ressource)
    {
        $this->etudiant = $etudiant;
        $this->ressource = $ressource;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function getRessource(): Ressource { return $this->ressource; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
