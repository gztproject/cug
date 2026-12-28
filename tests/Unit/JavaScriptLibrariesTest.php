<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader;
use Symfony\Component\AssetMapper\ImportMap\ImportMapEntry;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageStorage;
use Symfony\Component\Finder\Finder;

/** The libraries are in the repository, so nothing fetches what is missing or old. */
final class JavaScriptLibrariesTest extends TestCase
{
    private const string ROOT = __DIR__.'/../..';
    private const array LICENCES = [
        '@fontsource-variable/inter' => 'Inter-OFL-1.1.txt',
        '@hotwired/stimulus' => 'Stimulus-MIT.txt',
        '@hotwired/turbo' => 'Turbo-MIT.txt',
        'leaflet' => 'Leaflet-BSD-2-Clause.txt',
    ];

    public function testEveryLibraryIsThereInItsVersionAndNothingElseIs(): void
    {
        $storage = new RemotePackageStorage(self::ROOT.'/assets/vendor');
        $installed = self::installed();
        $expected = ['installed.php'];
        $versions = [];
        foreach (self::libraries() as $library) {
            $versions[$library->importName] = $library->version;
            $expected[] = self::inside($storage->getDownloadPath((string) $library->packageModuleSpecifier, $library->type));
            foreach ($installed[$library->importName]['extraFiles'] ?? [] as $file) {
                $expected[] = $library->getPackageName().$file;
            }
        }
        self::assertNotSame([], $versions);
        self::assertEquals($versions, array_map(static fn (array $one): string => $one['version'], $installed), 'Run importmap:install and commit assets/vendor.');

        $files = [];
        foreach (new Finder()->files()->ignoreDotFiles(false)->in($storage->getStorageDir()) as $file) {
            self::assertGreaterThan(0, $file->getSize(), $file->getRelativePathname());
            $files[] = $file->getRelativePathname();
        }
        self::assertEqualsCanonicalizing($expected, $files);
    }

    public function testEveryLibraryComesWithItsLicence(): void
    {
        $packages = array_values(array_unique(array_map(static fn (ImportMapEntry $library): string => $library->getPackageName(), self::libraries())));
        self::assertEqualsCanonicalizing(array_keys(self::LICENCES), $packages);

        $readme = (string) file_get_contents(self::ROOT.'/README.md');
        foreach (self::LICENCES as $file) {
            self::assertStringContainsString('Copyright', (string) file_get_contents(self::ROOT.'/LICENSES/'.$file));
            self::assertStringContainsString('(LICENSES/'.$file.')', $readme);
        }
    }

    /** @return list<ImportMapEntry> */
    private static function libraries(): array
    {
        $reader = new ImportMapConfigReader(self::ROOT.'/importmap.php', new RemotePackageStorage(self::ROOT.'/assets/vendor'));

        return array_values(array_filter(iterator_to_array($reader->getEntries(), false), static fn (ImportMapEntry $entry): bool => $entry->isRemotePackage()));
    }

    /** @return array<string, array{version: string, extraFiles: list<string>}> */
    private static function installed(): array
    {
        /** @var array<string, array{version: string, extraFiles: list<string>}> $installed */
        $installed = require self::ROOT.'/assets/vendor/installed.php';

        return $installed;
    }

    private static function inside(string $path): string
    {
        return substr($path, \strlen(self::ROOT.'/assets/vendor/'));
    }
}
