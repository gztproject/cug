<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\Installation;
use Doctrine\ORM\EntityManagerInterface;

/** Under which id others remember what came from here. */
final readonly class InstallationId
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(): string
    {
        $installation = $this->entityManager->getRepository(Installation::class)->findOneBy([]);

        return $installation?->getId()->toRfc4122() ?? throw new \LogicException('The migrations add this row.');
    }
}
