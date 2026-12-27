<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Every language has every text, with the same placeholders. Also covers languages added later. */
final class TranslationsTest extends TestCase
{
    private const string DIRECTORY = __DIR__.'/../../translations/';

    /** @return iterable<string, array{string, string}> */
    public static function files(): iterable
    {
        foreach (glob(self::DIRECTORY.'*.yaml') ?: [] as $path) {
            [$domain, $locale] = explode('.', basename($path));
            if ('sl' !== $locale) {
                yield basename($path) => [$domain, $locale];
            }
        }
    }

    #[DataProvider('files')]
    public function testIsComplete(string $domain, string $locale): void
    {
        $slovenian = self::texts($domain, 'sl');
        $translated = self::texts($domain, $locale);

        self::assertSame([], array_values(array_diff(array_keys($slovenian), array_keys($translated))), 'Missing');
        self::assertSame([], array_values(array_diff(array_keys($translated), array_keys($slovenian))), 'No longer used');
        foreach ($slovenian as $key => $text) {
            self::assertNotSame('', $translated[$key], $key);
            self::assertSame(self::placeholders($text), self::placeholders($translated[$key]), $key);
            if (str_contains($domain, 'intl-icu')) {
                self::assertNotFalse(\MessageFormatter::formatMessage($locale, $translated[$key], []), $key.': '.intl_get_error_message());
            }
        }
    }

    public function testEveryEnabledLanguageHasItsFiles(): void
    {
        /** @var array{framework: array{enabled_locales: list<string>}} $config */
        $config = Yaml::parseFile(__DIR__.'/../../config/packages/framework.yaml');
        foreach ($config['framework']['enabled_locales'] as $locale) {
            self::assertFileExists(self::DIRECTORY.'messages+intl-icu.'.$locale.'.yaml');
            self::assertFileExists(self::DIRECTORY.'validators.'.$locale.'.yaml');
        }
    }

    /** @return array<string, string> */
    private static function texts(string $domain, string $locale): array
    {
        $texts = [];
        $tree = Yaml::parseFile(self::DIRECTORY.$domain.'.'.$locale.'.yaml');
        \assert(\is_array($tree));
        $leaves = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($tree));
        foreach ($leaves as $text) {
            $keys = [];
            for ($depth = 0; $depth <= $leaves->getDepth(); ++$depth) {
                $key = $leaves->getSubIterator($depth)->key();
                $keys[] = \is_scalar($key) ? (string) $key : '';
            }
            $texts[implode('.', $keys)] = \is_scalar($text) ? (string) $text : '';
        }

        return $texts;
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{([a-z_]+)[,}]|(\{\{ \w+ \}\})/', $text, $matches);
        $names = array_unique([...$matches[1], ...$matches[2]]);
        sort($names);

        return array_values(array_filter($names));
    }
}
