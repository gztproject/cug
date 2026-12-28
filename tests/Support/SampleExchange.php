<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/** Exchange files with invented venues. */
final class SampleExchange
{
    public const string SOURCE = 'a3bb189e-8bf9-4888-9912-ace4e6543002';

    /**
     * @param ?list<mixed>         $venues
     * @param array<string, mixed> $changes to the file itself
     */
    public static function json(?array $venues = null, array $changes = []): string
    {
        return json_encode([
            'format' => 'cug-exchange',
            'version' => 1,
            'exported_at' => '2026-12-27T20:00:00Z',
            'source' => ['id' => self::SOURCE, 'name' => 'Izmišljena zbirka'],
            'venues' => $venues ?? [self::venue()],
            ...$changes,
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function venue(array $changes = []): array
    {
        return ['id' => self::id(), 'name' => 'Dom kulture Izmislek', 'city' => 'Izmislek', 'spaces' => [self::space()], ...$changes];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function space(array $changes = []): array
    {
        return ['id' => self::id(), ...$changes];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function item(array $changes = []): array
    {
        return ['id' => self::id(), 'category' => 'Profilni reflektorji', 'manufacturer' => 'ETC', 'model' => 'Source Four 26°', 'quantity' => 12, ...$changes];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function link(array $changes = []): array
    {
        return ['title' => 'Tloris odra', 'url' => 'https://example.org/tloris.pdf', 'kind' => 'plan', 'format' => 'PDF', ...$changes];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function seating(array $changes = []): array
    {
        return ['id' => self::id(), 'name' => 'Običajna', 'remarks' => null, 'sections' => [['name' => 'Parter', 'side' => 'centre', 'rows' => '1-3: 1-12 | 13-24', 'accessible' => '3: 1', 'restricted' => '']], ...$changes];
    }

    public static function id(): string
    {
        return Uuid::v4()->toRfc4122();
    }

    public static function upload(string $json, string $name = 'zbirka.cug.json'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cug');
        \assert(\is_string($path));
        file_put_contents($path, $json);

        return new UploadedFile($path, $name, 'application/json', test: true);
    }
}
