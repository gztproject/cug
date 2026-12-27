<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Storage\HeifDecoder;
use App\Storage\Thumbnailer;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

final class ThumbnailerTest extends TestCase
{
    private const string KEY = 'ab/0123456789abcdef0123456789abcd';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/cug-'.bin2hex(random_bytes(6));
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

    #[TestWith(['turned', 80, 160, 'right'])]
    #[TestWith(['tiles', 128, 256, 'right'])]
    #[TestWith(['two', 160, 80, 'left'])]
    public function testMakesAnUprightJpegOfAHeicPhoto(string $name, int $width, int $height, string $redCorner): void
    {
        $thumbnail = $this->thumbnail(SampleFiles::heic($name));
        $copy = $this->thumbnailer()->copyPath(self::KEY);
        $jpeg = imagecreatefromjpeg($copy);
        self::assertInstanceOf(\GdImage::class, $jpeg);

        foreach ([$thumbnail, $jpeg] as $image) {
            self::assertSame([$width, $height], [imagesx($image), imagesy($image)]);
            foreach (['left' => 5, 'right' => $width - 6] as $corner => $x) {
                $colour = imagecolorsforindex($image, (int) imagecolorat($image, $x, 5));
                self::assertSame($corner === $redCorner, $colour['red'] > $colour['blue'], $corner);
            }
        }
        // It is turned already, so browsers mustn't turn it once more.
        $exif = exif_read_data($copy);
        self::assertIsArray($exif);
        self::assertSame(1, $exif['Orientation'] ?? 1);
        self::assertSame(['ab', 'ab/'.basename($copy), 'ab/'.basename($copy, '.jpg').'.large.webp', 'ab/'.basename($copy, '.jpg').'.webp', 'source'], $this->leftBehind());

        $this->thumbnailer()->remove(self::KEY);
        self::assertSame(['ab', 'source'], $this->leftBehind());
    }

    public function testKeepsTheColourProfileOfAHeicPhoto(): void
    {
        $this->thumbnail(SampleFiles::heic());

        self::assertStringContainsString("ICC_PROFILE\0", (string) file_get_contents($this->thumbnailer()->copyPath(self::KEY)));
    }

    public function testABrokenHeicPhotoLeavesNothingBehind(): void
    {
        self::assertFalse($this->make(substr(SampleFiles::heic(), 0, 700)));
        self::assertFalse($this->make(substr(SampleFiles::heic(), 0, 100)));
        // A header that claims 60000 by 60000 pixels.
        self::assertFalse($this->make(str_replace('ispe'.pack('N3', 0, 160, 80), 'ispe'.pack('N3', 0, 60000, 60000), SampleFiles::heic(), $count)));
        self::assertSame(1, $count);

        self::assertNotContains('ab/'.basename(self::KEY).'.jpg', $this->leftBehind());
        self::assertNotContains('ab/'.basename(self::KEY).'.webp', $this->leftBehind());
        self::assertLessThanOrEqual(2, \count($this->leftBehind()));
    }

    public function testWithoutTheDecoderAHeicPhotoHasNoPreview(): void
    {
        file_put_contents($this->directory.'/source', SampleFiles::heic());
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertFalse(new Thumbnailer($this->directory, new HeifDecoder(logger: $logger, program: '/usr/bin/no-such-program'))->make($this->directory.'/source', self::KEY));
    }

    public function testKeepsNoMetadata(): void
    {
        $photo = SampleFiles::photo();
        self::assertStringContainsString("Exif\0\0", $photo);
        $this->thumbnail($photo);

        foreach ([$this->thumbnailer()->path(self::KEY), $this->thumbnailer()->largePath(self::KEY)] as $path) {
            $bytes = (string) file_get_contents($path);
            self::assertStringStartsWith('RIFF', $bytes);
            self::assertStringNotContainsStringIgnoringCase('exif', $bytes);
            self::assertStringNotContainsString('XMP', $bytes);
        }
    }

    public function testLimitsTheSize(): void
    {
        $image = $this->thumbnail(SampleFiles::photo(2400, 1200, orientation: 6));
        $large = imagecreatefromwebp($this->thumbnailer()->largePath(self::KEY));

        self::assertSame([320, 640], [imagesx($image), imagesy($image)]);
        self::assertInstanceOf(\GdImage::class, $large);
        self::assertSame([960, 1920], [imagesx($large), imagesy($large)]);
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

    /** @return list<string> */
    private function leftBehind(): array
    {
        $paths = [];
        foreach (new Finder()->in($this->directory)->sortByName() as $file) {
            $paths[] = $file->getRelativePathname();
        }

        return $paths;
    }

    private function thumbnailer(): Thumbnailer
    {
        return new Thumbnailer($this->directory);
    }
}
