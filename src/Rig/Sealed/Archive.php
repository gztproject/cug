<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig\Sealed;

/**
 * Reads single entries of a ZIP into memory, never onto the disk.
 *
 * Names in the archive are only compared with names that the scene mentions, so a path in one of
 * them leads nowhere. What an entry says about its size is not believed: unpacking stops at a limit.
 */
final class Archive
{
    private const int MAX_ENTRIES = 20_000;
    private const int MAX_DIRECTORY = 16 * 1024 * 1024;
    /** Everything together that is unpacked from one file. */
    private const int MAX_UNPACKED = 1024 * 1024 * 1024;
    /** Packed data can grow a thousandfold, so only a little is unpacked at once. */
    private const int CHUNK = 8192;

    /** @var resource */
    private $file;
    /** @var array<string, array{offset: int, packed: int, method: int}> by name in lower case */
    private array $entries = [];
    private int $unpacked = 0;

    public function __construct(string $path)
    {
        $file = @fopen($path, 'r');
        $this->file = false === $file ? throw Refused::notARig() : $file;
        $size = (int) (fstat($this->file)['size'] ?? 0);
        // The directory is at the end, before a comment of at most 64 kB.
        $tail = $this->bytes(max(0, $size - 65_557), min($size, 65_557));
        $at = strrpos($tail, "PK\x05\x06");
        if (false === $at || \strlen($tail) < $at + 22) {
            throw Refused::notARig();
        }
        ['count' => $count, 'length' => $length, 'offset' => $offset] = self::unpack('vcount/Vlength/Voffset', $tail, $at + 10);
        if ($count > self::MAX_ENTRIES || $length > self::MAX_DIRECTORY) {
            throw Refused::tooLarge();
        }
        $this->list($this->bytes($offset, $length), $count);
    }

    /** The name as it is in the scene, or null when there is no such file. */
    public function find(string ...$names): ?string
    {
        foreach ($names as $name) {
            if (isset($this->entries[mb_strtolower($name)])) {
                return mb_strtolower($name);
            }
        }

        return null;
    }

    /**
     * @param int  $limit  refuses what is longer
     * @param ?int $enough stops after about so many bytes
     */
    public function read(string $name, int $limit, ?int $enough = null): string
    {
        $entry = $this->entries[mb_strtolower($name)] ?? throw Refused::notARig();
        $header = $this->bytes($entry['offset'], 30);
        if (30 !== \strlen($header) || !str_starts_with($header, "PK\x03\x04")) {
            throw Refused::notARig();
        }
        ['name' => $nameLength, 'extra' => $extraLength] = self::unpack('vname/vextra', $header, 26);
        $offset = $entry['offset'] + 30 + $nameLength + $extraLength;
        $inflate = 8 === $entry['method'] ? inflate_init(\ZLIB_ENCODING_RAW) : null;
        if (false === $inflate) {
            throw Refused::notARig();
        }
        $contents = '';
        for ($done = 0; $done < $entry['packed'] && (null === $enough || \strlen($contents) < $enough); $done += self::CHUNK) {
            $chunk = $this->bytes($offset + $done, min(self::CHUNK, $entry['packed'] - $done));
            if ('' === $chunk) {
                break;
            }
            $piece = null === $inflate ? $chunk : @inflate_add($inflate, $chunk);
            if (false === $piece) {
                throw Refused::notARig();
            }
            $contents .= $piece;
            $this->unpacked += \strlen($piece);
            if (\strlen($contents) > $limit || $this->unpacked > self::MAX_UNPACKED) {
                throw Refused::tooLarge();
            }
        }

        return $contents;
    }

    private function list(string $directory, int $count): void
    {
        for ($at = 0, $number = 0; $number < $count && \strlen($directory) >= $at + 46; ++$number) {
            if ("PK\x01\x02" !== substr($directory, $at, 4)) {
                throw Refused::notARig();
            }
            $entry = self::unpack('vflags/vmethod/Vtime/Vsum/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vinternal/Vexternal/Voffset', $directory, $at + 8);
            $name = substr($directory, $at + 46, $entry['name']);
            // Encrypted files and other ways of packing aren't allowed in an MVR.
            if (0 === ($entry['flags'] & 1) && \in_array($entry['method'], [0, 8], true)) {
                $this->entries[mb_strtolower(mb_scrub($name, 'UTF-8'))] ??= ['offset' => $entry['offset'], 'packed' => $entry['packed'], 'method' => $entry['method']];
            }
            $at += 46 + $entry['name'] + $entry['extra'] + $entry['comment'];
        }
    }

    private function bytes(int $offset, int $length): string
    {
        return $length < 1 || 0 !== fseek($this->file, $offset) ? '' : (string) stream_get_contents($this->file, $length);
    }

    /** @return array<string, int> */
    private static function unpack(string $format, string $bytes, int $offset): array
    {
        $values = [];
        foreach (@unpack($format, $bytes, $offset) ?: throw Refused::notARig() as $name => $value) {
            $values[(string) $name] = \is_int($value) ? $value : 0;
        }

        return $values;
    }
}
