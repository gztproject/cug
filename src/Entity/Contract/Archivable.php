<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity\Contract;

interface Archivable
{
    public function isArchived(): bool;

    public function archive(\DateTimeImmutable $at): void;

    public function restore(): void;
}
