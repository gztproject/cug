<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Twig\AppExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

final class AppExtensionTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        $this->locale = \Locale::getDefault();
    }

    protected function tearDown(): void
    {
        \Locale::setDefault($this->locale);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function sizes(): iterable
    {
        yield 'nothing' => ['sl', 0, '0 B'];
        yield 'bytes' => ['sl', 999, '999 B'];
        yield 'one place below ten' => ['sl', 1_500, '1,5 kB'];
        yield 'the same in English' => ['en', 1_500, '1.5 kB'];
        yield 'always one place' => ['sl', 2_000_000, '2,0 MB'];
        yield 'whole from ten on' => ['sl', 208_400, '208 kB'];
        yield 'the largest unit' => ['sl', 1_234_000_000_000, '1.234 GB'];
    }

    #[DataProvider('sizes')]
    public function testAFileSizeIsWrittenAsTheLanguageDoes(string $locale, int $bytes, string $written): void
    {
        \Locale::setDefault($locale);
        $extension = new AppExtension(self::createStub(HtmlSanitizerInterface::class));

        self::assertSame($written, $extension->fileSize($bytes));
    }
}
