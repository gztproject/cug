<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Notice;

use App\Calendar\DateFormat;
use App\Entity\Performance;
use App\Entity\Space;
use App\Enum\PerformanceStatus;

/**
 * What about a performance matters to somebody who works on it, apart from the day: whether it is on, where and at what time.
 *
 * Kept from before a change, and compared once the change is told. Whatever was put back meanwhile is then no news.
 */
final class Snapshot
{
    public const string CANCELLED = 'cancelled';
    public const string CONFIRMED = 'confirmed';
    public const string OPTION = 'option';
    /** Archived, which takes it out of every calendar. */
    public const string GONE = 'gone';
    public const string VENUE = 'venue';
    public const string TIMES = 'times';

    /** @return array<string, string|null> */
    public static function of(Performance $performance): array
    {
        return self::from($performance->getStatus(), $performance->isArchived(), self::place($performance->getSpace(), $performance->getPlaceName(), $performance->getPlaceAddress()), $performance->getCallTime(), $performance->getStartTime(), $performance->getEndTime());
    }

    /**
     * How it was before the changes that are about to be saved.
     *
     * @param array<string, mixed> $changes field => [before, after], as the unit of work has them
     *
     * @return array<string, string|null>
     */
    public static function before(Performance $performance, array $changes): array
    {
        $old = static fn (string $field, mixed $now): mixed => \is_array($changes[$field] ?? null) ? $changes[$field][0] : $now;
        $status = $old('status', $performance->getStatus());
        // As it came from the database, which is the word and not the case.
        $status = \is_string($status) ? PerformanceStatus::tryFrom($status) : $status;
        $space = $old('space', $performance->getSpace());
        $text = static fn (string $field, ?string $now): ?string => \is_string($value = $old($field, $now)) ? $value : null;
        $time = static fn (string $field, ?\DateTimeImmutable $now): ?\DateTimeImmutable => ($value = $old($field, $now)) instanceof \DateTimeImmutable ? $value : null;

        return self::from(
            $status instanceof PerformanceStatus ? $status : $performance->getStatus(),
            null !== $old('archivedAt', $performance->isArchived() ? true : null),
            self::place($space instanceof Space ? $space : null, $text('placeName', $performance->getPlaceName()), $text('placeAddress', $performance->getPlaceAddress())),
            $time('callTime', $performance->getCallTime()),
            $time('startTime', $performance->getStartTime()),
            $time('endTime', $performance->getEndTime()),
        );
    }

    /**
     * @param array<string, string|null> $before
     *
     * @return list<self::*> what is different now, the weightiest first
     */
    public static function differences(array $before, Performance $performance): array
    {
        $now = self::of($performance);
        $what = [];
        if (null !== $now['gone'] && null === ($before['gone'] ?? null)) {
            return [self::GONE];
        }
        if ($now['status'] !== ($before['status'] ?? null) || (null === $now['gone'] && null !== ($before['gone'] ?? null))) {
            $what[] = match ($performance->getStatus()) {
                PerformanceStatus::Cancelled => self::CANCELLED,
                PerformanceStatus::Confirmed => self::CONFIRMED,
                PerformanceStatus::Option => self::OPTION,
            };
        }
        if ($now['space'] !== ($before['space'] ?? null)) {
            $what[] = self::VENUE;
        }
        if ($now['times'] !== ($before['times'] ?? null)) {
            $what[] = self::TIMES;
        }

        return $what;
    }

    /** The space, or where it is instead. */
    private static function place(?Space $space, ?string $name, ?string $address): ?string
    {
        return null === $space ? implode(', ', array_filter([$name, $address])) ?: null : $space->getId()->toRfc4122();
    }

    /** @return array<string, string|null> */
    private static function from(PerformanceStatus $status, bool $gone, ?string $place, ?\DateTimeImmutable ...$times): array
    {
        return [
            'status' => $status->value,
            'gone' => $gone ? '1' : null,
            'space' => $place,
            'times' => implode('|', array_map(static fn (?\DateTimeImmutable $time): string => $time?->format(DateFormat::TIME) ?? '', $times)),
        ];
    }
}
