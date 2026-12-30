<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/**
 * Makes a new venue file out of an existing one and what somebody changed in its heads.
 *
 * Everything else stays as it was, also what this server doesn't know. A type is never changed:
 * what its channels do comes from fixture files that aren't here.
 */
final readonly class VenueFileEditor
{
    /** The app's own limit for ids. */
    private const int MAX_ID = 2 ** 50;

    public function __construct(private VenueFileReader $reader)
    {
    }

    /**
     * @param ?string $separate the name when it becomes a patch of its own, with an id of its own
     *
     * @throws InvalidVenueFile
     */
    public function edit(string $bytes, HeadChanges $changes, \DateTimeInterface $now, ?string $separate = null): string
    {
        $content = $this->reader->read($bytes);
        if (null === $content->heads) {
            throw new InvalidVenueFile('patch.no_preview', ['version' => $content->version]);
        }
        $file = json_decode(str_starts_with($bytes, "\u{FEFF}") ? substr($bytes, 3) : $bytes, flags: \JSON_THROW_ON_ERROR);
        \assert($file instanceof \stdClass && $file->patch instanceof \stdClass && \is_array($file->patch->heads) && \is_array($file->patch->types));
        $patch = $file->patch;
        $heads = array_values($file->patch->heads);
        $types = array_values($file->patch->types);

        foreach ($changes->changed as $position => $values) {
            $head = $heads[$position] ?? null;
            if (!$head instanceof \stdClass) {
                throw new InvalidVenueFile('patch.editor.unreadable');
            }
            $this->apply($head, $values, $content->types);
        }
        $free = 1 + max([0, ...array_filter(array_map(static fn (mixed $head): int => $head instanceof \stdClass && \is_int($head->id ?? null) ? $head->id : 0, $heads), static fn (int $id): bool => $id < self::MAX_ID)]);
        $gone = [];
        foreach ($changes->removed as $position) {
            $head = $heads[$position] ?? null;
            if (!$head instanceof \stdClass) {
                throw new InvalidVenueFile('patch.editor.unreadable');
            }
            // As the app does it. What RDM found has a key of its own there, which outlives the head.
            if (!isset($head->rdm) && \is_int($head->id)) {
                $gone['h'.$head->id] = true;
            }
            unset($heads[$position]);
        }
        foreach ($changes->added as $values) {
            $head = (object) ['id' => $free++, 'name' => $values['name'], 'address' => $values['address'], 'universe' => $values['universe']];
            if (isset($values['number'])) {
                $head->number = $values['number'];
            }
            $head->type = match (true) {
                $values['type'] instanceof SimpleHead => $this->simple($types, $values['type']),
                $values['type'] instanceof LibraryHead => $this->library($types, $values['type'], $content->types),
                default => $values['type'],
            };
            $heads[] = $head;
        }
        $patch->heads = array_values($heads);
        $kept = \count($heads) - \count($changes->added);
        $patch->types = $types;
        $this->forget($patch, $gone);
        $file->saved = \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
        if (null !== $separate) {
            // With the same id the app would take it for the same patch, and one would replace the other.
            $file->id = bin2hex(random_bytes(8));
            $file->name = mb_substr($separate, 0, VenueFileReader::MAX_NAME);
        }

        $edited = json_encode($file, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
        $result = $this->reader->read($edited);
        // One whose channels no longer fit is refused only if it was touched. A file may have had such a head before.
        foreach ($result->heads ?? [] as $head) {
            if ($head->position >= $kept && null !== $head->address) {
                $this->mustFit($head->name, $head->address, $head->channels);
            }
        }

        return $edited;
    }

    /**
     * @param array{name?: string, universe?: int, address?: int, number?: ?int} $values
     * @param list<?HeadType>                                                    $types
     */
    private function apply(\stdClass $head, array $values, array $types): void
    {
        foreach ($values as $key => $value) {
            if (null === $value) {
                unset($head->{$key});
            } else {
                $head->{$key} = $value;
            }
        }
        if (isset($values['address']) && \is_string($head->name) && \is_int($head->type)) {
            $this->mustFit($head->name, $values['address'], $types[$head->type]->channels ?? 1);
        }
    }

    private function mustFit(string $name, int $address, int $channels): void
    {
        $last = $address + $channels - 1;
        if ($last > VenueFileReader::SLOTS) {
            throw new InvalidVenueFile('patch.editor.too_far', ['name' => $name, 'last' => $last, 'limit' => VenueFileReader::SLOTS]);
        }
    }

    /**
     * @param list<mixed> $types
     *
     * @return int where it is, after adding it if it wasn't there
     */
    private function simple(array &$types, SimpleHead $simple): int
    {
        foreach ($types as $index => $type) {
            if ($type instanceof \stdClass && ($type->name ?? null) === $simple->label() && ($type->roles ?? null) === $simple->roles() && 2 === \count(get_object_vars($type))) {
                return $index;
            }
        }
        $types[] = (object) ['name' => $simple->label(), 'roles' => $simple->roles()];

        return \count($types) - 1;
    }

    /**
     * @param list<mixed>     $types
     * @param list<?HeadType> $known what the types that were there before are
     */
    private function library(array &$types, LibraryHead $head, array $known): int
    {
        foreach ($types as $index => $type) {
            if ($head->is($type, isset($known[$index]) ? $known[$index]->channels : null)) {
                return $index;
            }
        }
        $types[] = $head->toType();

        return \count($types) - 1;
    }

    /**
     * Takes heads that are gone out of groups and marks.
     *
     * @param array<string, true> $keys
     */
    private function forget(\stdClass $patch, array $keys): void
    {
        if ([] === $keys) {
            return;
        }
        foreach (\is_array($patch->groups ?? null) ? $patch->groups : [] as $group) {
            if ($group instanceof \stdClass && \is_array($group->members ?? null)) {
                $group->members = array_values(array_filter($group->members, static fn (mixed $member): bool => !\is_string($member) || !isset($keys[$member])));
            }
        }
        if (($patch->panTilt ?? null) instanceof \stdClass) {
            foreach (array_keys($keys) as $key) {
                unset($patch->panTilt->{$key});
            }
        }
    }
}
