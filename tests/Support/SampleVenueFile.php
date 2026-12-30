<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Venue files as the Unbound 512 app writes them, with an invented rig. */
final class SampleVenueFile
{
    public const string ID = '0123456789abcdef';

    /**
     * @param array<string, mixed> $changes  to the envelope
     * @param array<string, mixed> $patch    to the patch
     * @param array<string, mixed> $lastHead to the last head
     */
    public static function json(string $name = 'Hišni rig', array $changes = [], array $patch = [], array $lastHead = []): string
    {
        $channel = ['dimmer', 'Dimmer', 0, 255, 0];

        return json_encode([
            'format' => 'unbound512-venue',
            'version' => 1,
            'id' => self::ID,
            'name' => $name,
            'notes' => "Stikalo za zavese je levo.\nVprašaj Izmišljeno Osebo.",
            'saved' => '2026-12-27T18:00:00.000Z',
            'patch' => [
                'universe' => 1,
                'types' => [
                    // A simple type, one from a library, and one whose channels stayed at home.
                    ['name' => 'RGBW', 'roles' => ['red', 'green', 'blue', 'white']],
                    ['name' => 'Izmislek Spot 300', 'lib' => ['source' => 'QLC+', 'brand' => 'Izmislek', 'model' => 'Spot 300', 'mode' => 'Razširjeni'], 'channels' => array_fill(0, 16, $channel)],
                    ['name' => 'Izmislek Žarek', 'console' => 'izmislek_zarek_m1', 'lib' => ['source' => 'Your GDTF file', 'brand' => 'Izmislek', 'model' => 'Žarek', 'mode' => 'Mode 1'], 'count' => 24],
                ],
                'heads' => [
                    ['id' => 1, 'name' => 'Žarek levo', 'address' => 101, 'universe' => 2, 'number' => 21, 'type' => 2],
                    ['id' => 2, 'name' => 'Par 2', 'address' => 5, 'universe' => 1, 'type' => 0],
                    ['id' => 3, 'name' => 'Par 1', 'address' => 1, 'universe' => 1, 'number' => 7, 'type' => 0],
                    [...['id' => 4, 'name' => 'Spot <b>1</b>', 'address' => 33, 'universe' => 1, 'number' => 11, 'type' => 1, 'rdm' => ['uid' => '7FF0:00000001', 'model' => 257, 'personality' => 2]], ...$lastHead],
                ],
                'groups' => [['id' => 1, 'name' => 'Front', 'members' => ['h2', 'h3']]],
                'panTilt' => ['h1' => 3],
                ...$patch,
            ],
            // From a later app, unknown here. It has to come back all the same.
            'nekaj_novega' => ['a' => 1.0],
            ...$changes,
        ], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The example that the Unbound 512 app tests against, copied from the app's repository as it is (MIT,
     * made up by hand): every kind of head that version 2 has, and fields that neither side knows. Both
     * sides have to read it alike, so don't change it here. Take a new copy when the app changes its own.
     */
    public static function ofTheApp(): string
    {
        return (string) file_get_contents(__DIR__.'/files/version-2.u512venue');
    }

    public static function upload(string $contents, string $name = 'Hišni rig.u512venue'): UploadedFile
    {
        return SampleFiles::upload($name, $contents);
    }
}
