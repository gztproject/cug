<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Enum\Confidence;

/** A venue as the file has it. Null always means "not known". */
final readonly class VenueRecord
{
    /**
     * @param int                      $number     its place in the file, from 1
     * @param list<SpaceRecord>        $spaces
     * @param list<EquipmentRecord>    $equipment
     * @param list<LinkRecord>         $links
     * @param non-empty-list<Identity> $identities every name it goes by, the oldest first; the last is the one in this file
     * @param list<Problem>            $problems   with any of these, nothing else here may be used but the name and town
     */
    public function __construct(
        public int $number,
        public string $name,
        public ?string $address,
        public ?string $postalCode,
        public ?string $city,
        public ?string $country,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $website,
        public ?string $phone,
        public ?string $email,
        public ?string $access,
        public ?string $remarks,
        public array $spaces,
        public array $equipment,
        public array $links,
        public array $identities,
        public array $problems,
    ) {
    }

    public function own(): Identity
    {
        return $this->identities[array_key_last($this->identities)];
    }

    /** @return list<string> of its spaces, equipment and seating plans */
    public function partIds(): array
    {
        return [
            ...array_column($this->spaces, 'id'),
            ...array_column($this->equipment, 'id'),
            ...array_merge(...array_map(static fn (SpaceRecord $space): array => array_column($space->seating, 'id'), $this->spaces)),
        ];
    }

    /** Somebody along the way wasn't sure of it. */
    public function isUncertain(): bool
    {
        return array_any($this->identities, static fn (Identity $identity): bool => Confidence::Low === $identity->confidence);
    }
}
