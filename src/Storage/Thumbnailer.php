<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Storage;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Makes small WebP copies of photos. GD writes the pixels only, so location and
 * other metadata of the original never end up in a thumbnail. A HEIC photo also gets
 * a JPEG copy in full size, because most browsers can't show the original.
 */
final readonly class Thumbnailer
{
    private const MAX_SIDE = 640;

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

    /** Where the JPEG copy of a HEIC photo is. Other photos have none. */
    public function copyPath(string $key): string
    {
        return $this->directory.'/'.FileStorage::assertKey($key).'.jpg';
    }

    public function remove(string $key): void
    {
        $this->filesystem->remove([$this->path($key), $this->copyPath($key)]);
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

        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        unset($image);

        if (\IMAGETYPE_JPEG === $info[2]) {
            $small = $this->upright($small, $source);
        }

        $target = $this->path($key);
        $this->filesystem->mkdir(\dirname($target), 0o750);

        return imagewebp($small, $target, 80);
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
