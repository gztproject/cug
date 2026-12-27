<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

/** One thing that would be different after an update, as the preview shows it. */
final readonly class Change
{
    /** How the values are to be shown. */
    public const string TEXT = 'text';
    public const string DAY = 'day';
    public const string COUNTRY = 'country';
    public const string CONDITION = 'condition';
    public const string EQUIPMENT_KIND = 'equipment_kind';
    public const string LINK_KIND = 'link_kind';
    public const string CONFIDENCE = 'confidence';

    /**
     * @param string           $key     the same at the next look, so that the choice can be found again
     * @param string           $label   a translation key
     * @param ?string          $context the space or item it belongs to
     * @param ?string          $before  null when there is nothing yet, so that nothing is lost
     * @param list<self>       $details what comes with a new space or item
     * @param \Closure(): void $apply
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $before,
        public string $after,
        public \Closure $apply,
        public ?string $context = null,
        public string $type = self::TEXT,
        public array $details = [],
    ) {
    }

    public function fills(): bool
    {
        return null === $this->before;
    }
}
