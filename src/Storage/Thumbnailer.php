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

    /** The middle of a photo as a small WebP. Nothing else of it is kept, and neither is what the camera noted. */
    public function square(string $source, int $side): ?string
    {
        if (is_file($source) && HeifDecoder::reads((string) mime_content_type($source))) {
            $info = @getimagesize($source);
            $copy = $this->directory.'/'.bin2hex(random_bytes(8)).'.jpg';
            try {
                $isRead = (false === $info || $info[0] * $info[1] <= self::MAX_PIXELS) && $this->heif->toJpeg($source, $copy);

                return $isRead ? $this->square($copy, $side) : null;
            } finally {
                $this->filesystem->remove($copy);
            }
        }
        $image = $this->read($source);
        if (null === $image) {
            return null;
        }

        [$width, $height] = [imagesx($image), imagesy($image)];
        $short = min($width, $height);
        $square = imagecreatetruecolor(max(1, $side), max(1, $side));
        imagealphablending($square, false);
        imagesavealpha($square, true);
        // In a tall photo of a person the head is above the middle.
        imagecopyresampled($square, $image, 0, 0, intdiv($width - $short, 2), intdiv($height - $short, 4), $side, $side, $short, $short);
        ob_start();
        $isWritten = imagewebp($square, null, 82);
        $contents = (string) ob_get_clean();

        return $isWritten && '' !== $contents ? $contents : null;
    }

    /** The large copy as a JPEG, which every mail program shows. It has nothing of what the camera noted, like the place. */
    public function jpeg(string $key): ?string
    {
        $path = $this->largePath($key);
        $large = is_file($path) ? @imagecreatefromwebp($path) : false;
        if (!$large instanceof \GdImage) {
            return null;
        }
        // A JPEG has no transparency, and without this it would turn black.
        $photo = imagecreatetruecolor(imagesx($large), imagesy($large));
        imagefill($photo, 0, 0, (int) imagecolorallocate($photo, 255, 255, 255));
        imagecopy($photo, $large, 0, 0, 0, 0, imagesx($large), imagesy($large));
        ob_start();
        $isWritten = imagejpeg($photo, null, 85);
        $contents = (string) ob_get_clean();

        return $isWritten && '' !== $contents ? $contents : null;
    }

    private function shrink(string $source, string $key): bool
    {
        // The thumbnail comes from the larger copy, so the original is decoded and scaled only once.
        $large = $this->read($source);

        return null !== $large && $this->write($large, $this->largePath($key)) && $this->write(self::scale($large, self::THUMBNAIL_SIDE), $this->path($key));
    }

    /** Upright, and no larger than fills a screen. Null when it is no image, or a harmful one. */
    private function read(string $source): ?\GdImage
    {
        $info = @getimagesize($source);
        if (false === $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS || !isset(self::DECODERS[$info[2]])) {
            return null;
        }

        $image = @(self::DECODERS[$info[2]])($source);
        if (!$image instanceof \GdImage) {
            return null;
        }

        $large = self::scale($image, self::LARGE_SIDE);
        unset($image);

        return \IMAGETYPE_JPEG === $info[2] ? $this->upright($large, $source) : $large;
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
