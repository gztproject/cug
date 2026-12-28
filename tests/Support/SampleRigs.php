<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

/** Invented rigs as MVR files, and archives that try to do harm. */
final class SampleRigs
{
    private const string UNTURNED = '{1,0,0}{0,1,0}{0,0,1}';

    /** Four lights on two bars above a small stage. */
    public static function hall(): string
    {
        return self::rig(
            self::layer('Luči', self::fixture('1', 'Profil 1', '1', [-2000, -1000, 5000], more: '<Position>bar-1</Position>'), self::fixture('2', 'Profil 2', '1.25', [2000, -1000, 5000], more: '<Position>bar-1</Position>'), self::fixture('11', 'Talna', '513', [0, 1500, 200], self::upsideDown()), self::fixture('', 'Brez vsega', null, [0, 1000, 4500]))
            .self::layer('Oder', self::object('Praktikabel', 'oder.glb', [-1000, 0, 0]), self::object('Cev', 'cev.3ds', [-3000, -1000, 5100], 'Truss')),
            ['oder.glb' => self::glb([0, 0, -1], [2, 0.4, 0]), 'cev.3ds' => self::model3ds([[0, -25, -25], [6000, 25, 25]])],
            '<Position uuid="BAR-1" name="Prvi cug"/>',
        );
    }

    /**
     * @param array<string, string> $files
     */
    public static function rig(string $layers, array $files = [], string $auxiliary = ''): string
    {
        $scene = '<?xml version="1.0" encoding="UTF-8"?><GeneralSceneDescription verMajor="1" verMinor="6" provider="Izmislek" providerVersion="1"><Scene><AUXData>'.$auxiliary.'</AUXData><Layers>'.$layers.'</Layers></Scene></GeneralSceneDescription>';

        return self::zip(['GeneralSceneDescription.xml' => $scene, ...$files]);
    }

    public static function layer(string $name, string ...$objects): string
    {
        return '<Layer uuid="l" name="'.$name.'"><ChildList>'.implode('', $objects).'</ChildList></Layer>';
    }

    /** @param array{int, int, int} $at */
    public static function fixture(string $id, string $name, ?string $address, array $at, string $turned = self::UNTURNED, string $more = ''): string
    {
        return '<Fixture uuid="f'.$id.'" name="'.$name.'"><Matrix>'.$turned.self::place($at).'</Matrix><GDTFSpec>Izmislek@Profil 750.gdtf</GDTFSpec><GDTFMode>Osnovni</GDTFMode>'
            .(null === $address ? '' : '<Addresses><Address break="0">'.$address.'</Address></Addresses>').'<FixtureID>'.$id.'</FixtureID>'.$more.'</Fixture>';
    }

    /** @param array{int, int, int} $at */
    public static function object(string $name, string $file, array $at, string $element = 'SceneObject', string $turned = self::UNTURNED): string
    {
        return '<'.$element.' uuid="o" name="'.$name.'"><Matrix>'.$turned.self::place($at).'</Matrix><Geometries><Geometry3D fileName="'.$file.'"/></Geometries></'.$element.'>';
    }

    public static function upsideDown(): string
    {
        return '{1,0,0}{0,-1,0}{0,0,-1}';
    }

    /**
     * Only what says how large it is.
     *
     * @param list<int|float>      $low
     * @param list<int|float>      $high in metres, with the height in the middle
     * @param array<string, mixed> $node
     */
    public static function glb(array $low, array $high, array $node = []): string
    {
        $json = json_encode(['asset' => ['version' => '2.0'], 'nodes' => [['mesh' => 0, ...$node]], 'meshes' => [['primitives' => [['attributes' => ['POSITION' => 0]]]]], 'accessors' => [['min' => $low, 'max' => $high]]], \JSON_THROW_ON_ERROR);

        return 'glTF'.pack('VVV', 2, 20 + \strlen($json), \strlen($json)).'JSON'.$json.str_repeat("\1", 5000);
    }

    /** @param list<array{int|float, int|float, int|float}> $points in millimetres */
    public static function model3ds(array $points): string
    {
        $block = static fn (int $id, string $contents): string => pack('vV', $id, 6 + \strlen($contents)).$contents;
        $corners = pack('v', \count($points));
        foreach ($points as $point) {
            $corners .= pack('g3', ...$point);
        }

        return $block(0x4D4D, $block(0x0002, pack('V', 3)).$block(0x3D3D, $block(0x4000, "Cev\0".$block(0x4100, $block(0x4110, $corners)))));
    }

    /**
     * @param array<string, string> $files
     * @param ?int                  $claims what the archive says about the size of every file
     */
    public static function zip(array $files, bool $packed = true, ?int $claims = null): string
    {
        $contents = '';
        $directory = '';
        foreach ($files as $name => $file) {
            $data = $packed ? (string) gzdeflate($file) : $file;
            $about = pack('vvvVVV', $packed ? 8 : 0, 0, 0, crc32($file), \strlen($data), $claims ?? \strlen($file)).pack('vv', \strlen($name), 0);
            $directory .= "PK\1\2".pack('vvv', 20, 20, 0x800).$about.pack('vvvVV', 0, 0, 0, 0, \strlen($contents)).$name;
            $contents .= "PK\3\4".pack('vv', 20, 0x800).$about.$name.$data;
        }

        return $contents.$directory."PK\5\6".pack('vvvvVVv', 0, 0, \count($files), \count($files), \strlen($directory), \strlen($contents), 0);
    }

    /** @param array{int, int, int} $at */
    private static function place(array $at): string
    {
        return '{'.implode(',', $at).'}';
    }
}
