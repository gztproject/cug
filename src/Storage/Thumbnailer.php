<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Storage;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Makes two WebP copies of a photo: a thumbnail for lists, and a larger one that fills a screen without
 * loading the original. GD writes the pixels only, so location and other metadata of the original never end
 * up in them. A HEIC photo also gets a JPEG copy in full size, because most browsers can't show the original.
 */
final readonly class Thumbnailer
{
    private const THUMBNAIL_SIDE = 640;
    private const LARGE_SIDE = 1920;

    /** Small files can claim enormous dimensions. This much takes about 200 MB to decode. */
    private const MAX_PIXELS = 50_000_000;

    private const DECODERS = [
        \IMAGETYPE_JPEG => 'imagecreatefromjpeg',
        \IMAGETYPE_PNG => 'imagecreatefrompng',
        \IMAGETYPE_GIF => 'imagecreatefromgif',
        \IMAGETYPE_WEBP => 'imagecreatefromwebp',
        \IMAGETYPE_AVIF => 'imagecreatefromavif',
    ];

    public function __construct(
        #[Autowire('%app.data_dir%/thumbnails')]
        private string $directory,
        private HeifDecoder $heif = new HeifDecoder(),
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    /** @return bool false when the file is not an image that this server can really decode */
    public function make(string $source, string $key): bool
    {
        if (!is_file($source) || !HeifDecoder::reads((string) mime_content_type($source))) {
            return $this->shrink($source, $key);
        }

        $info = @getimagesize($source);
        if (false !== $info && $info[0] * $info[1] > self::MAX_PIXELS) {
            return false;
        }
        $copy = $this->copyPath($key);
        if ($this->heif->toJpeg($source, $copy) && $this->shrink($copy, $key)) {
            return true;
        }
        $this->filesystem->remove($copy);

        return false;
    }

    public function path(string $key): string
    {
        return $this->directory.'/'.FileStorage::assertKey($key).'.webp';
    }

    public function largePath(string $key): string
    {
        return $this->directory.'/'.FileStorage::assertKey($key).'.large.webp';
    }

    /** Where the JPEG copy of a HEIC photo is. Other photos have none. */
    public function copyPath(string $key): string
    {
        return $this->directory.'/'.FileStorage::assertKey($key).'.jpg';
    }

    public function remove(string $key): void
    {
        $this->filesystem->remove([$this->path($key), $this->largePath($key), $this->copyPath($key)]);
    }

    private function shrink(string $source, string $key): bool
    {
        $info = @getimagesize($source);
        if (false === $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS || !isset(self::DECODERS[$info[2]])) {
            return false;
        }

        $image = @(self::DECODERS[$info[2]])($source);
        if (!$image instanceof \GdImage) {
            return false;
        }

        // The thumbnail comes from the larger copy, so the original is decoded and scaled only once.
        $large = self::scale($image, self::LARGE_SIDE);
        unset($image);
        if (\IMAGETYPE_JPEG === $info[2]) {
            $large = $this->upright($large, $source);
        }

        return $this->write($large, $this->largePath($key)) && $this->write(self::scale($large, self::THUMBNAIL_SIDE), $this->path($key));
    }

    private static function scale(\GdImage $image, int $longestSide): \GdImage
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $longestSide / max($width, $height));
        $scaled = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagecopyresampled($scaled, $image, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled), $width, $height);

        return $scaled;
    }

    /** Somebody else may ask for the same copy while it is being written, so it only gets its name once it is whole. */
    private function write(\GdImage $image, string $target): bool
    {
        $this->filesystem->mkdir(\dirname($target), 0o750);
        $unfinished = $target.'.'.bin2hex(random_bytes(6));
        if (!imagewebp($image, $unfinished, 80)) {
            $this->filesystem->remove($unfinished);

            return false;
        }
        $this->filesystem->rename($unfinished, $target, true);

        return true;
    }

    /** Phones store photos sideways and note the turn in the metadata, which the thumbnail won't have. */
    private function upright(\GdImage $image, string $source): \GdImage
    {
        $exif = @exif_read_data($source, 'IFD0');
        $orientation = \is_array($exif) ? $exif['Orientation'] ?? 1 : 1;

        $degrees = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if (0 !== $degrees) {
            $turned = imagerotate($image, $degrees, 0);
            $image = false === $turned ? $image : $turned;
        }
        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, \IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }
}
