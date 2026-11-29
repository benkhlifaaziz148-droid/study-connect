<?php

namespace App\Entity;

use App\Enum\Filiere;
use App\Repository\GroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Work group (Module 3). Table "groupe" because GROUP is a reserved SQL word.
 * The status "ouvert / complet" is NOT stored: it is computed from members vs quota,
 * so it can never be out of date.
 */
#[ORM\Entity(repositoryClass: GroupRepository::class)]
#[ORM\Table(name: 'groupe')]
#[ORM\Index(name: 'idx_groupe_filiere', columns: ['filiere'])]
class Group
{
    public const QUOTA_MIN = 2;
    public const QUOTA_MAX = 20;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $nom;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    // null = "Toutes filières"
    #[ORM\Column(length: 20, nullable: true, enumType: Filiere::class)]
    private ?Filiere $filiere = null;

    // Maximum number of members, creator included.
    #[ORM\Column(type: Types::SMALLINT)]
    private int $quota;

    /** @var string[] e.g. ["PFE", "Symfony"] (stored without "#") */
    #[ORM\Column(type: Types::JSON)]
    private array $tags = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // Kept for history ("créé par …"); the group survives if the creator deletes their account.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $createur = null;

    /** @var Collection<int, Membership> EXTRA_LAZY: count() runs a COUNT query instead of loading every member. */
    #[ORM\OneToMany(targetEntity: Membership::class, mappedBy: 'groupe', cascade: ['persist', 'remove'], orphanRemoval: true, fetch: 'EXTRA_LAZY')]
    private Collection $memberships;

    public function __construct(Etudiant $createur)
    {
        $this->createur = $createur;
        $this->createdAt = new \DateTimeImmutable();
        $this->memberships = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getFiliere(): ?Filiere { return $this->filiere; }
    public function setFiliere(?Filiere $filiere): static { $this->filiere = $filiere; return $this; }

    public function getQuota(): int { return $this->quota; }
    public function setQuota(int $quota): static { $this->quota = $quota; return $this; }

    /** @return string[] */
    public function getTags(): array { return $this->tags; }
    /** @param string[] $tags */
    public function setTags(array $tags): static { $this->tags = array_values($tags); return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCreateur(): ?Etudiant { return $this->createur; }

    /** @return Collection<int, Membership> */
    public function getMemberships(): Collection { return $this->memberships; }

    public function addMembership(Membership $membership): static
    {
        if (!$this->memberships->contains($membership)) {
            $this->memberships->add($membership);
        }

        return $this;
    }

    public function removeMembership(Membership $membership): static
    {
        $this->memberships->removeElement($membership);

        return $this;
    }

    public function getMemberCount(): int { return $this->memberships->count(); }

    public function isFull(): bool { return $this->getMemberCount() >= $this->quota; }

    public function getStatut(): string { return $this->isFull() ? 'complet' : 'ouvert'; }
}
