<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity\Contract;

use App\Entity\Crew;
use App\Entity\User;
use App\Enum\Visibility;

/**
 * A record that somebody keeps and may share.
 *
 * It is kept by a crew, or by its owner alone when there is no crew. The keeper
 * may change it; the visibility says who else may see it.
 */
interface Scoped
{
    public function getOwner(): User;

    public function getCrew(): ?Crew;

    public function getVisibility(): Visibility;
}
