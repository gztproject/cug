<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PushDeviceRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A browser or phone on which somebody turned notifications on. The browser's maker gives it an
 * address to send them to, and the browser itself the keys that only it can read them with.
 */
#[ORM\Entity(repositoryClass: PushDeviceRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_push_device_endpoint', fields: ['endpointHash'])]
class PushDevice
{
    public const int LONGEST_ENDPOINT = 1000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'text')]
    private string $endpoint;

    #[ORM\Column(length: 64)]
    private string $endpointHash;

    #[ORM\Column(length: 100)]
    private string $publicKey;

    #[ORM\Column(length: 40)]
    private string $authToken;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $endpoint)
    {
        $this->id = Uuid::v7();
        $this->endpoint = $endpoint;
        $this->endpointHash = self::hash($endpoint);
    }

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /** Also when somebody else used this browser before. */
    public function belongTo(User $user, string $publicKey, string $authToken, \DateTimeImmutable $at): void
    {
        $this->user = $user;
        $this->publicKey = $publicKey;
        $this->authToken = $authToken;
        $this->createdAt = $at;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getPublicKey(): string
    {
        return $this->publicKey;
    }

    public function getAuthToken(): string
    {
        return $this->authToken;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
