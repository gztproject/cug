<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** What a request with this key has made, so that sending it again makes nothing new. Written by App\Api\IdempotencyKeys. */
#[ORM\Entity]
class IdempotencyKey
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly User $user,
        #[ORM\Id]
        #[ORM\Column(name: 'idempotency_key', length: 255)]
        public readonly string $key,
        /** Tells a retry from another request that reuses the key by mistake. */
        #[ORM\Column(length: 64)]
        public readonly string $fingerprint,
        #[ORM\Column]
        public readonly \DateTimeImmutable $createdAt,
        /** Null only while the request is running. */
        #[ORM\Column(type: UuidType::NAME, nullable: true)]
        public readonly ?Uuid $resource = null,
    ) {
    }
}
