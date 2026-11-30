<?php

namespace App\Entity;

use App\Enum\TypeRessource;
use App\Repository\RessourceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Pedagogical resource shared in a work group (Module 5): a DOCUMENT (file kept in a private
 * Docker volume, downloaded through the API) or a LIEN (web link).
 */
#[ORM\Entity(repositoryClass: RessourceRepository::class)]
#[ORM\Table(name: 'ressource')]
#[ORM\Index(name: 'idx_ressource_groupe_id', columns: ['groupe_id', 'id'])]
class Ressource
{
    public const TITLE_MAX = 150;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'groupe_id', nullable: false, onDelete: 'CASCADE')]
    private Group $groupe;

    // Kept if the author deletes their account ("Ancien membre").
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $auteur;

    #[ORM\Column(length: self::TITLE_MAX)]
    private string $titre;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 10, enumType: TypeRessource::class)]
    private TypeRessource $type;

    // LIEN only
    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $url = null;

    // DOCUMENT only: original name (shown, used for the download), random stored name, real MIME type, size in bytes.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $nomFichier = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cheminFichier = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $mimeType = null;

    #[ORM\Column(nullable: true)]
    private ?int $taille = null;

    /** @var string[] */
    #[ORM\Column(type: Types::JSON)]
    private array $tags = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Like> */
    #[ORM\OneToMany(targetEntity: Like::class, mappedBy: 'ressource', cascade: ['remove'], orphanRemoval: true, fetch: 'EXTRA_LAZY')]
    private Collection $likes;

    /** @var Collection<int, Commentaire> */
    #[ORM\OneToMany(targetEntity: Commentaire::class, mappedBy: 'ressource', cascade: ['remove'], orphanRemoval: true, fetch: 'EXTRA_LAZY')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $commentaires;

    public function __construct(Group $groupe, Etudiant $auteur, TypeRessource $type, string $titre)
    {
        $this->groupe = $groupe;
        $this->auteur = $auteur;
        $this->type = $type;
        $this->titre = $titre;
        $this->createdAt = new \DateTimeImmutable();
        $this->likes = new ArrayCollection();
        $this->commentaires = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getGroupe(): Group { return $this->groupe; }
    public function getAuteur(): ?Etudiant { return $this->auteur; }
    public function getType(): TypeRessource { return $this->type; }
    public function getTitre(): string { return $this->titre; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getUrl(): ?string { return $this->url; }
    public function setUrl(?string $url): static { $this->url = $url; return $this; }

    public function getNomFichier(): ?string { return $this->nomFichier; }
    public function getCheminFichier(): ?string { return $this->cheminFichier; }
    public function getMimeType(): ?string { return $this->mimeType; }
    public function getTaille(): ?int { return $this->taille; }

    public function setFichier(string $nomOriginal, string $chemin, string $mimeType, int $taille): static
    {
        $this->nomFichier = $nomOriginal;
        $this->cheminFichier = $chemin;
        $this->mimeType = $mimeType;
        $this->taille = $taille;

        return $this;
    }

    /** @return string[] */
    public function getTags(): array { return $this->tags; }
    /** @param string[] $tags */
    public function setTags(array $tags): static { $this->tags = array_values($tags); return $this; }

    /** @return Collection<int, Like> */
    public function getLikes(): Collection { return $this->likes; }

    /** @return Collection<int, Commentaire> */
    public function getCommentaires(): Collection { return $this->commentaires; }

    public function getNombreLikes(): int { return $this->likes->count(); }
    public function getNombreCommentaires(): int { return $this->commentaires->count(); }

    public function estDeAuteur(Etudiant $e): bool { return $this->auteur?->getId() === $e->getId(); }
}
