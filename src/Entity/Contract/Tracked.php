<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity\Contract;

use App\Entity\User;
use Symfony\Component\Uid\Uuid;

/** A record that remembers who made and changed it, and that shows up in the activity log. */
interface Tracked
{
    public function getId(): Uuid;

    public function stampCreated(\DateTimeImmutable $at, ?User $by): void;

    public function stampUpdated(\DateTimeImmutable $at, ?User $by): void;

    /**
     * What the activity log calls this record. Null for personal data, which
     * must not outlive its record.
     */
    public function getActivityLabel(): ?string;

    /** The record whose visibility decides whether the label may be written to the log. */
    public function getActivityScope(): ?Scoped;
}
