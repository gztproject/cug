<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CalendarLinkRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * An address under which Nextcloud, Google and others read somebody's calendar. They can't sign in,
 * so whoever has the address can read it. The database has only a hash of the secret part.
 */
#[ORM\Entity(repositoryClass: CalendarLinkRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_calendar_link_token', fields: ['tokenHash'])]
#[ORM\UniqueConstraint(name: 'uniq_calendar_link_crew', fields: ['user', 'crew'], options: ['where' => '(crew_id IS NOT NULL)'])]
#[ORM\UniqueConstraint(name: 'uniq_calendar_link_own', fields: ['user'], options: ['where' => '(crew_id IS NULL)'])]
class CalendarLink
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Everything of this crew. Without one: what the user is assigned to, in all their crews. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Crew $crew;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** To the hour. Tells the user whether anything still reads it. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastReadAt = null;

    public function __construct(User $user, ?Crew $crew = null)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->crew = $crew;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCrew(): ?Crew
    {
        return $this->crew;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastReadAt(): ?\DateTimeImmutable
    {
        return $this->lastReadAt;
    }

    /** @return bool whether there is something to save */
    public function markRead(\DateTimeImmutable $now): bool
    {
        if (null !== $this->lastReadAt && $this->lastReadAt > $now->modify('-1 hour')) {
            return false;
        }
        $this->lastReadAt = $now;

        return true;
    }

    /** @return string the secret part of a new address. The one before it stops working. */
    public function renew(\DateTimeImmutable $now): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->tokenHash = self::hash($token);
        $this->createdAt = $now;
        $this->lastReadAt = null;

        return $token;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
