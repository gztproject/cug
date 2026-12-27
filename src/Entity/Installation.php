<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** This installation's own id, under which others remember what came from here. A migration made its only row. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_installation', fields: ['only'])]
class Installation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /** Always true, so that there can't be a second row. */
    #[ORM\Column(name: 'only_one', options: ['default' => true])]
    private bool $only = true;

    public function __construct()
    {
        $this->id = Uuid::v4();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function isOnly(): bool
    {
        return $this->only;
    }
}
