<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/**
 * Reads a show of Linux Show Player: JSON with "meta", "session" and "cues".
 *
 * The file may come from anyone, so nothing in it is trusted, and nothing in it is ever run. What
 * is missing or senseless in a cue is taken as the program's default, because the program leaves
 * defaults out as well. The names were read in the source of version 0.6.5; none of its code is here.
 */
final class ShowFileReader
{
    public const string EXTENSION = 'lsp';
    public const int MAX_BYTES = 8 * 1024 * 1024;
    public const int MAX_CUES = 2000;

    /** Far above any real show. Millions of tiny lists would fit in the file, but not in memory once read. */
    private const int MAX_NESTED = 200_000;
    private const int MAX_TEXT = 20_000;
    private const int MAX_TARGETS = 200;

    /** @throws InvalidShowFile */
    public function read(string $bytes): ShowFile
    {
        if (\strlen($bytes) > self::MAX_BYTES || substr_count($bytes, '[') + substr_count($bytes, '{') > self::MAX_NESTED) {
            throw new InvalidShowFile('cue.refused.too_large');
        }
        $data = json_decode(str_starts_with($bytes, "\u{FEFF}") ? substr($bytes, 3) : $bytes, true, 64);
        if (!\is_array($data) || !\is_array($data['cues'] ?? null) || !\is_array($data['session'] ?? null)) {
            throw new InvalidShowFile('cue.refused.not_a_show');
        }
        $cues = array_values(array_filter($data['cues'], \is_array(...)));
        if (\count($cues) > self::MAX_CUES) {
            throw new InvalidShowFile('cue.refused.too_large');
        }
        // The program puts each at its index, whatever the order in the file. Those without one come last.
        $order = array_map(static fn (array $cue): int => ($index = self::whole($cue, 'index', -1)) < 0 ? \PHP_INT_MAX : $index, $cues);
        $positions = range(0, max(0, \count($cues) - 1));
        if ([] !== $cues) {
            array_multisort($order, $positions, $cues);
        }
        $places = [];
        foreach ($cues as $place => $cue) {
            $places[self::text($cue, 'id')] ??= $place + 1;
        }
        $read = [];
        foreach ($cues as $place => $cue) {
            $read[] = $this->cue($cue, $place + 1, $places, \count($cues));
        }
        $meta = \is_array($data['meta'] ?? null) ? $data['meta'] : [];
        $version = self::text($meta, 'version', 40);

        return new ShowFile('' === $version ? null : $version, 'CartLayout' === self::text($data['session'], 'layout_type'), $read);
    }

    /**
     * @param array<array-key, mixed> $cue
     * @param array<string, int>      $places by id
     */
    private function cue(array $cue, int $position, array $places, int $count): Cue
    {
        $type = self::text($cue, '_type_', 80);

        return new Cue(
            self::text($cue, 'id', 80),
            $position,
            $type,
            self::text($cue, 'name', 500),
            trim((string) preg_replace('/<br\s*\/?>/i', "\n", self::text($cue, 'description', self::MAX_TEXT))),
            self::seconds($cue, 'pre_wait'),
            self::seconds($cue, 'post_wait'),
            self::text($cue, 'next_action', 40) ?: 'DoNothing',
            max(0, self::whole($cue, 'duration')),
            self::seconds($cue, 'fadein_duration'),
            self::seconds($cue, 'fadeout_duration'),
            self::text($cue, 'default_start_action', 40) ?: 'Start',
            self::text($cue, 'default_stop_action', 40) ?: 'Stop',
            $this->colour(self::text($cue, 'stylesheet')),
            \is_array($cue['media'] ?? null) ? $this->audio($cue['media']) : null,
            [...$this->targets($type, $cue, $position, $places, $count), ...$this->triggers($cue, $places)],
            $this->detail($type, $cue),
        );
    }

    /**
     * What the cue itself does to others.
     *
     * @param array<array-key, mixed> $cue
     * @param array<string, int>      $places
     *
     * @return list<CueTarget>
     */
    private function targets(string $type, array $cue, int $position, array $places, int $count): array
    {
        if ('IndexActionCue' === $type) {
            // The program counts from 0, and a cue that points to itself does nothing.
            $target = self::whole($cue, 'target_index') + (false === ($cue['relative'] ?? true) ? 1 : $position);

            return [new CueTarget($target < 1 || $target > $count || $target === $position ? null : $target, self::text($cue, 'action', 40) ?: 'Stop')];
        }
        if ('CollectionCue' === $type) {
            return $this->pairs($cue['targets'] ?? null, $places, null);
        }
        if ('SeekCue' === $type || 'VolumeControl' === $type) {
            return [new CueTarget($places[self::text($cue, 'target_id', 80)] ?? null, $type)];
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $cue
     * @param array<string, int>      $places
     *
     * @return list<CueTarget>
     */
    private function triggers(array $cue, array $places): array
    {
        $targets = [];
        foreach (\is_array($cue['triggers'] ?? null) ? $cue['triggers'] : [] as $when => $pairs) {
            array_push($targets, ...$this->pairs($pairs, $places, mb_substr((string) $when, 0, 40)));
        }

        return \array_slice($targets, 0, self::MAX_TARGETS);
    }

    /**
     * [[id, action], ...].
     *
     * @param array<string, int> $places
     *
     * @return list<CueTarget>
     */
    private function pairs(mixed $pairs, array $places, ?string $when): array
    {
        $targets = [];
        foreach (\array_slice(\is_array($pairs) ? $pairs : [], 0, self::MAX_TARGETS) as $pair) {
            if (\is_array($pair) && \is_string($pair[0] ?? null) && \is_string($pair[1] ?? null)) {
                $targets[] = new CueTarget($places[$pair[0]] ?? null, mb_substr($pair[1], 0, 40), $when);
            }
        }

        return $targets;
    }

    /** @param array<array-key, mixed> $media */
    private function audio(array $media): CueAudio
    {
        $elements = \is_array($media['elements'] ?? null) ? $media['elements'] : [];
        $input = \is_array($elements['UriInput'] ?? null) ? $elements['UriInput'] : [];
        $volume = \is_array($elements['Volume'] ?? null) ? $elements['Volume'] : [];
        $uri = self::text($input, 'uri', 4000);
        $path = $uri;
        $scheme = 1 === preg_match('~^([a-z][a-z0-9+.-]+):~i', $uri, $found) ? strtolower($found[1]) : null;
        if ('file' === $scheme) {
            $path = self::clean(rawurldecode((string) preg_replace('~^file:(//[^/]*)?~i', '', $uri)));
        }
        $inside = null === $scheme && 1 !== preg_match('~^([a-z]:|[/\\\\])~i', $path) && !\in_array('..', explode('/', str_replace('\\', '/', $path)), true);
        $level = self::number($volume, 'volume', 1.0) * self::number($volume, 'normal_volume', 1.0);

        return new CueAudio(
            $path,
            $inside,
            true === ($volume['mute'] ?? false) || $level < 0.00001 ? null : round(20 * log10($level), 1) + 0.0,
            self::whole($media, 'loop'),
            max(0, self::whole($media, 'start_time')),
            max(0, self::whole($media, 'stop_time')),
        );
    }

    /** @param array<array-key, mixed> $cue */
    private function detail(string $type, array $cue): string
    {
        return match ($type) {
            'CommandCue' => self::text($cue, 'command', 2000),
            'MidiCue' => self::text($cue, 'message', 500),
            'OscCue' => self::text($cue, 'path', 500),
            'StopAll' => self::text($cue, 'action', 40) ?: 'Stop',
            'SeekCue' => (string) max(0, self::whole($cue, 'time')),
            'VolumeControl' => ($level = self::number($cue, 'volume', 0.0)) < 0.00001 ? '' : (string) round(20 * log10($level), 1),
            default => '',
        };
    }

    /** The program keeps Qt's style rules. Only a background in hexadecimal is understood here. */
    private function colour(string $stylesheet): ?string
    {
        if (1 !== preg_match('/background(?:-color)?\s*:\s*#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $stylesheet, $found)) {
            return null;
        }
        $digits = strtolower($found[1]);

        return '#'.(3 === \strlen($digits) ? $digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2] : $digits);
    }

    /** @param array<array-key, mixed> $from */
    private static function text(array $from, string $key, int $limit = self::MAX_TEXT): string
    {
        $value = $from[$key] ?? '';

        return \is_string($value) ? mb_substr(self::clean($value), 0, $limit) : '';
    }

    /** Lines stay, whatever else can't be shown goes. */
    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/[^\P{Cc}\n\t]+/u', '', mb_scrub(str_replace(["\r\n", "\r"], "\n", $text), 'UTF-8')));
    }

    /** @param array<array-key, mixed> $from */
    private static function number(array $from, string $key, float $default = 0.0): float
    {
        $value = $from[$key] ?? $default;

        return (\is_int($value) || \is_float($value)) && is_finite((float) $value) ? min(1e12, max(-1e12, (float) $value)) : $default;
    }

    /** @param array<array-key, mixed> $from */
    private static function seconds(array $from, string $key): float
    {
        return round(max(0.0, self::number($from, $key)), 2);
    }

    /** @param array<array-key, mixed> $from */
    private static function whole(array $from, string $key, int $default = 0): int
    {
        return (int) self::number($from, $key, $default);
    }
}
