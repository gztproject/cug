<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Enum\Confidence;
use Symfony\Component\Uid\Uuid;

/** One name that a venue goes by: its number at some source, and what that source says about its facts. */
final readonly class Identity
{
    /**
     * @param list<string> $sources
     * @param list<string> $attribution
     */
    public function __construct(
        public string $sourceId,
        public string $sourceName,
        public string $recordId,
        public ?Confidence $confidence = null,
        public ?\DateTimeImmutable $checkedOn = null,
        public ?string $notes = null,
        public array $sources = [],
        public array $attribution = [],
    ) {
    }

    public function key(): string
    {
        return self::keyOf($this->sourceId, $this->recordId);
    }

    public static function keyOf(string $sourceId, string $recordId): string
    {
        return $sourceId.'/'.$recordId;
    }

    public function sourceUuid(): Uuid
    {
        return Uuid::fromString($this->sourceId);
    }

    public function recordUuid(): Uuid
    {
        return Uuid::fromString($this->recordId);
    }
}
