<?php

namespace App\Entity;

use App\Repository\GoogleCalendarLinkRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A student's Google Agenda connection (OAuth 2.0, scope "calendar.app.created").
 *  - tokens are ENCRYPTED (libsodium, key derived from APP_SECRET, see TokenCipher): a database dump
 *    alone gives no access to anyone's Google account;
 *  - calendarId: the secondary calendar "StudyConnect" the app created in the student's account.
 *    With this scope the app can only see and change that calendar, never the student's other events.
 */
#[ORM\Entity(repositoryClass: GoogleCalendarLinkRepository::class)]
#[ORM\Table(name: 'google_calendar_link')]
class GoogleCalendarLink
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $googleEmail;

    #[ORM\Column(type: Types::TEXT)]
    private string $refreshToken;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $accessToken = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $accessTokenExpiresAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $calendarId = null;

    #[ORM\Column]
    private \DateTimeImmutable $connectedAt;

    public function __construct(Etudiant $etudiant, string $encryptedRefreshToken, ?string $googleEmail)
    {
        $this->etudiant = $etudiant;
        $this->refreshToken = $encryptedRefreshToken;
        $this->googleEmail = $googleEmail;
        $this->connectedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function getGoogleEmail(): ?string { return $this->googleEmail; }
    public function getConnectedAt(): \DateTimeImmutable { return $this->connectedAt; }

    /** Encrypted value. */
    public function getRefreshToken(): string { return $this->refreshToken; }

    public function reconnect(string $encryptedRefreshToken, ?string $googleEmail): static
    {
        $this->refreshToken = $encryptedRefreshToken;
        $this->googleEmail = $googleEmail;
        $this->connectedAt = new \DateTimeImmutable();

        return $this;
    }

    /** Encrypted value (or null when none cached yet). */
    public function getAccessToken(): ?string { return $this->accessToken; }
    public function getAccessTokenExpiresAt(): ?\DateTimeImmutable { return $this->accessTokenExpiresAt; }

    public function setAccessToken(string $encrypted, \DateTimeImmutable $expiresAt): static
    {
        $this->accessToken = $encrypted;
        $this->accessTokenExpiresAt = $expiresAt;

        return $this;
    }

    public function getCalendarId(): ?string { return $this->calendarId; }
    public function setCalendarId(?string $calendarId): static { $this->calendarId = $calendarId; return $this; }
}
