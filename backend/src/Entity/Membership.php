<?php

namespace App\Entity;

use App\Enum\GroupRole;
use App\Repository\MembershipRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Student ↔ group link, with a role. The UNIQUE constraint makes a double membership
 * impossible even if two requests arrive at the same time.
 */
#[ORM\Entity(repositoryClass: MembershipRepository::class)]
#[ORM\Table(name: 'membership')]
#[ORM\UniqueConstraint(name: 'uniq_membership_etudiant_groupe', columns: ['etudiant_id', 'groupe_id'])]
class Membership
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(inversedBy: 'memberships')]
    #[ORM\JoinColumn(name: 'groupe_id', nullable: false, onDelete: 'CASCADE')]
    private Group $groupe;

    #[ORM\Column(length: 10, enumType: GroupRole::class)]
    private GroupRole $role;

    #[ORM\Column]
    private \DateTimeImmutable $joinedAt;

    public function __construct(Etudiant $etudiant, Group $groupe, GroupRole $role = GroupRole::MEMBRE)
    {
        $this->etudiant = $etudiant;
        $this->groupe = $groupe;
        $this->role = $role;
        $this->joinedAt = new \DateTimeImmutable();
        $groupe->addMembership($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function getGroupe(): Group { return $this->groupe; }
    public function getRole(): GroupRole { return $this->role; }
    public function setRole(GroupRole $role): static { $this->role = $role; return $this; }
    public function isAdmin(): bool { return $this->role === GroupRole::ADMIN; }
    public function getJoinedAt(): \DateTimeImmutable { return $this->joinedAt; }
}
