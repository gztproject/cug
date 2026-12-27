<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\CrewRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Asks somebody into a crew. Whoever has the link may accept it once, with an account they have or
 * a new one. It is deleted then, because the membership says the rest.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_invitation_token', fields: ['tokenHash'])]
#[ORM\UniqueConstraint(name: 'uniq_invitation_crew_email', fields: ['crew', 'email'])]
class Invitation implements Tracked
{
    use TrackedTrait;

    public const string LIFETIME = '+14 days';
    /** In a letter from a stranger it looks like spam, or is. */
    public const string WEB_ADDRESS = '~https?:|www\.~i';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Crew $crew;

    /** How the letter greets them. */
    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[Assert\Regex(self::WEB_ADDRESS, message: 'invitation.no_web_address', match: false)]
    private string $name = '';

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(length: 10, enumType: CrewRole::class)]
    private CrewRole $role = CrewRole::Editor;

    /** SHA-256 of what is in the link. The link itself is only shown when it is made. */
    #[ORM\Column(length: 64)]
    private string $tokenHash = '';

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    /**
     * Belongs to the person who is invited, and is linked with their account when they accept.
     * Deleting the contact deletes everything about the person, and so this too.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Contact $contact = null;

    public function __construct(Crew $crew)
    {
        $this->id = Uuid::v7();
        $this->crew = $crew;
        $this->expiresAt = new \DateTimeImmutable('@0');
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCrew(): Crew
    {
        return $this->crew;
    }

    public function setCrew(Crew $crew): static
    {
        $this->crew = $crew;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getRole(): CrewRole
    {
        return $this->role;
    }

    public function setRole(CrewRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): static
    {
        $this->contact = $contact;

        return $this;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /** @return string the token for the link. An earlier one stops working. */
    public function renew(\DateTimeImmutable $now): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->tokenHash = self::hash($token);
        $this->expiresAt = $now->modify(self::LIFETIME);

        return $token;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Without the name and address, which are personal. */
    public function getActivityLabel(): string
    {
        return $this->crew->getName();
    }

    public function getActivityScope(): ?Scoped
    {
        return null;
    }
}
