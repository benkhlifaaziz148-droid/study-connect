<?php

namespace App\Entity;

use App\Enum\Annee;
use App\Enum\Filiere;
use App\Repository\EtudiantRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Étudiant = the authenticated user of the app.
 * Implementing UserInterface + PasswordAuthenticatedUserInterface is what lets
 * Symfony Security (and LexikJWT) log this entity in and put it inside a JWT.
 */
#[ORM\Entity(repositoryClass: EtudiantRepository::class)]
#[ORM\Table(name: 'etudiant')]
#[UniqueEntity(fields: ['email'], message: 'Cet email est déjà utilisé.')]
class Etudiant implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private string $nom;

    #[ORM\Column(length: 100)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private string $prenom;

    // Unique: the email is the login identifier. PRIVATE: only in "etudiant:read" (GET /api/me),
    // never in the public profile seen by other members ("etudiant:public").
    #[ORM\Column(length: 180, unique: true)]
    #[Groups(['etudiant:read'])]
    private string $email;

    // Bcrypt/Argon2 hash, never the plain password. Never serialized.
    #[ORM\Column(name: 'mot_de_passe', length: 255)]
    #[Ignore]
    private string $motDePasse;

    // Path of the profile picture (400x400 JPEG). REQUIRED: set at registration, can only be replaced.
    // (Nullable in PHP only for the few lines between `new Etudiant()` and setPhoto(); NOT NULL in the database.)
    #[ORM\Column(length: 255, nullable: false)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private ?string $photo = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private ?string $biographie = null;

    // string[] → stored as a JSON column, e.g. ["Symfony","React"]
    #[ORM\Column(type: Types::JSON)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private array $competences = [];

    // Association "filière" 0..* → 1 : every student has exactly one filière.
    #[ORM\Column(length: 20, enumType: Filiere::class)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private Filiere $filiere;

    // Association "année" 0..* → 1 : every student has exactly one année.
    #[ORM\Column(length: 2, enumType: Annee::class)]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private Annee $annee;

    // "Membre depuis …" on the profile page.
    #[ORM\Column]
    #[Groups(['etudiant:read', 'etudiant:public'])]
    private \DateTimeImmutable $createdAt;

    // Notification categories the student turned off (Sprint 7): "messages", "groupes", "evenements", "ressources".
    // Private setting: not in any serialization group.
    /** @var string[] */
    #[ORM\Column(type: Types::JSON)]
    private array $notificationsCoupees = [];

    // Extra roles: ["ROLE_ADMIN"] for an administrator (every account also has ROLE_USER).
    /** @var string[] */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    // Suspended by an administrator: can no longer log in, and existing tokens stop working (UserChecker).
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $suspenduLe = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }

    public function getPrenom(): string { return $this->prenom; }
    public function setPrenom(string $prenom): static { $this->prenom = $prenom; return $this; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): static { $this->email = mb_strtolower(trim($email)); return $this; }

    public function getMotDePasse(): string { return $this->motDePasse; }
    public function setMotDePasse(string $hash): static { $this->motDePasse = $hash; return $this; }

    public function getPhoto(): ?string { return $this->photo; }
    public function setPhoto(?string $photo): static { $this->photo = $photo; return $this; }

    public function getBiographie(): ?string { return $this->biographie; }
    public function setBiographie(?string $biographie): static { $this->biographie = $biographie; return $this; }

    /** @return string[] */
    public function getCompetences(): array { return $this->competences; }
    /** @param string[] $competences */
    public function setCompetences(array $competences): static { $this->competences = array_values($competences); return $this; }

    public function getFiliere(): Filiere { return $this->filiere; }
    public function setFiliere(Filiere $filiere): static { $this->filiere = $filiere; return $this; }

    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $annee): static { $this->annee = $annee; return $this; }

    /** @return string[] */
    public function getNotificationsCoupees(): array { return $this->notificationsCoupees; }
    /** @param string[] $categories */
    public function setNotificationsCoupees(array $categories): static { $this->notificationsCoupees = array_values(array_unique($categories)); return $this; }
    public function veutNotifications(string $categorie): bool { return !\in_array($categorie, $this->notificationsCoupees, true); }

    // ---- Symfony Security contract -------------------------------------

    /** The value used to log in and stored in the JWT payload ("username"). */
    #[Ignore]
    public function getUserIdentifier(): string { return $this->email; }

    /** ROLE_USER for everyone, + ROLE_ADMIN for administrators. */
    #[Ignore]
    public function getRoles(): array { return array_values(array_unique(['ROLE_USER', ...$this->roles])); }

    /** @param string[] $roles */
    public function setRoles(array $roles): static { $this->roles = array_values(array_unique(array_diff($roles, ['ROLE_USER']))); return $this; }

    /** In GET /api/me: the React app shows the "Administration" menu. */
    #[Groups(['etudiant:read'])]
    #[SerializedName('estAdmin')]
    public function isAdmin(): bool { return \in_array('ROLE_ADMIN', $this->roles, true); }

    public function setAdmin(bool $admin): static
    {
        return $this->setRoles($admin ? [...$this->roles, 'ROLE_ADMIN'] : array_diff($this->roles, ['ROLE_ADMIN']));
    }

    #[Ignore]
    public function getSuspenduLe(): ?\DateTimeImmutable { return $this->suspenduLe; }
    #[Ignore]
    public function isSuspendu(): bool { return $this->suspenduLe !== null; }
    public function suspendre(): static { $this->suspenduLe ??= new \DateTimeImmutable(); return $this; }
    public function reactiver(): static { $this->suspenduLe = null; return $this; }

    /** Symfony reads the hash through this method when checking a login. */
    #[Ignore]
    public function getPassword(): string { return $this->motDePasse; }

    #[\Deprecated]
    public function eraseCredentials(): void {}
}
