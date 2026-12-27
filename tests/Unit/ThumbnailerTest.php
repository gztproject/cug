<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Storage\Thumbnailer;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ThumbnailerTest extends TestCase
{
    private const string KEY = 'ab/0123456789abcdef0123456789abcd';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/venuebook-'.bin2hex(random_bytes(6));
        new Filesystem()->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    /**
     * The sample has its red corner at the top left of the stored pixels. The orientation
     * says where the stored first row and first column are in the upright picture.
     */
    #[TestWith([1, 80, 40, 'top left'])]
    #[TestWith([2, 80, 40, 'top right'])]
    #[TestWith([3, 80, 40, 'bottom right'])]
    #[TestWith([4, 80, 40, 'bottom left'])]
    #[TestWith([5, 40, 80, 'top left'])]
    #[TestWith([6, 40, 80, 'top right'])]
    #[TestWith([7, 40, 80, 'bottom right'])]
    #[TestWith([8, 40, 80, 'bottom left'])]
    public function testTurnsPhotosUpright(int $orientation, int $width, int $height, string $redCorner): void
    {
        $image = $this->thumbnail(SampleFiles::photo(orientation: $orientation));

        self::assertSame([$width, $height], [imagesx($image), imagesy($image)]);
        foreach (['top left' => [5, 5], 'top right' => [$width - 6, 5], 'bottom left' => [5, $height - 6], 'bottom right' => [$width - 6, $height - 6]] as $corner => [$x, $y]) {
            $colour = imagecolorsforindex($image, (int) imagecolorat($image, $x, $y));
            self::assertSame($corner === $redCorner, $colour['red'] > $colour['blue'], $corner);
        }
    }

    public function testKeepsNoMetadata(): void
    {
        $photo = SampleFiles::photo();
        self::assertStringContainsString("Exif\0\0", $photo);
        $this->thumbnail($photo);

        $bytes = (string) file_get_contents($this->thumbnailer()->path(self::KEY));
        self::assertStringStartsWith('RIFF', $bytes);
        self::assertStringNotContainsStringIgnoringCase('exif', $bytes);
        self::assertStringNotContainsString('XMP', $bytes);
    }

    public function testLimitsTheSize(): void
    {
        $image = $this->thumbnail(SampleFiles::photo(1600, 1200));

        self::assertSame([640, 480], [imagesx($image), imagesy($image)]);
    }

    public function testOnlyTakesWhatItCanDecode(): void
    {
        self::assertFalse($this->make('<html><script>alert(1)</script></html>'));
        self::assertFalse($this->make('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>'));
        self::assertFalse($this->make(substr(SampleFiles::photo(), 0, 300)), 'a photo cut off in the middle');
        self::assertFalse($this->make(''));

        // A PNG header that claims 60000 by 60000 pixels.
        $header = 'IHDR'.pack('NN', 60000, 60000)."\x08\x02\0\0\0";
        self::assertFalse($this->make("\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header))));
        self::assertFileDoesNotExist($this->thumbnailer()->path(self::KEY));
    }

    private function thumbnail(string $contents): \GdImage
    {
        self::assertTrue($this->make($contents));
        $image = imagecreatefromwebp($this->thumbnailer()->path(self::KEY));
        self::assertInstanceOf(\GdImage::class, $image);

        return $image;
    }

    private function make(string $contents): bool
    {
        file_put_contents($this->directory.'/source', $contents);

        return $this->thumbnailer()->make($this->directory.'/source', self::KEY);
    }

    private function thumbnailer(): Thumbnailer
    {
        return new Thumbnailer($this->directory);
    }
}
