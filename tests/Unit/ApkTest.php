<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\AppRelease\Apk;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleRigs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ApkTest extends TestCase
{
    #[TestWith(['unbound512-0.1.0-beta.2.apk', '0.1.0-beta.2'])]
    #[TestWith(['unbound512-0.1.0-beta.2 (1).apk', '0.1.0-beta.2'])]
    #[TestWith(['unbound512-1.12.3.APK', '1.12.3'])]
    #[TestWith(['unbound512-0.1.0-dev.3c4d939.apk', '0.1.0-dev.3c4d939'])]
    #[TestWith(['unbound512.apk', null])]
    #[TestWith(['app-release.apk', null])]
    #[TestWith(['slika-2026.12.apk', null])]
    public function testTheVersionIsInTheName(string $filename, ?string $version): void
    {
        self::assertSame($version, Apk::versionIn($filename));
    }

    #[DataProvider('files')]
    public function testItKnowsAnApk(bool $isOne, string $contents): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'apk');
        try {
            file_put_contents($path, $contents);
            self::assertSame($isOne, Apk::isOne($path));
        } finally {
            unlink($path);
        }
    }

    /** @return iterable<string, array{bool, string}> */
    public static function files(): iterable
    {
        $apk = SampleFiles::apk();
        yield 'an app' => [true, $apk];
        yield 'with a comment at the end' => [true, substr($apk, 0, -2).pack('v', 5).'konec'];
        yield 'empty' => [false, ''];
        yield 'a PDF' => [false, SampleFiles::pdf()];
        yield 'another ZIP file' => [false, SampleRigs::zip(['Payload/Info.plist' => 'x'])];
        yield 'a bundle for the store' => [false, SampleRigs::zip(['base/manifest/AndroidManifest.xml' => 'x'])];
        yield 'one that broke off' => [false, substr($apk, 0, -30)];
        yield 'a list that is said to be elsewhere' => [false, substr($apk, 0, -6).pack('V', 0xFFFFFFF0).pack('v', 0)];
        yield 'a list that is said to be huge' => [false, substr($apk, 0, -10).pack('VV', 0xFFFFFFF0, 0).pack('v', 0)];
        yield 'only the beginning and the end' => [false, "PK\x03\x04PK\x05\x06".str_repeat("\xFF", 18)];
    }
}
