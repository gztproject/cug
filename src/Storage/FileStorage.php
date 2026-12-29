<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Storage;

use App\Enum\PreviewType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;

/** Keeps uploaded files under generated names, outside the web root. Never unpacks or runs them. */
final readonly class FileStorage
{
    public function __construct(
        #[Autowire('%app.data_dir%/files')]
        private string $directory,
        private Thumbnailer $thumbnailer,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function store(File $file): StoredFile
    {
        $name = str_replace('-', '', Uuid::v4()->toRfc4122());
        $key = substr($name, 0, 2).'/'.substr($name, 2);

        $sha256 = hash_file('sha256', $file->getPathname());
        $size = $file->getSize();
        if (false === $sha256 || false === $size) {
            throw new \RuntimeException('The uploaded file can\'t be read.');
        }
        $mimeType = $file->getMimeType() ?? 'application/octet-stream';

        $path = $this->path($key);
        $this->filesystem->mkdir(\dirname($path), 0o750);
        $file->move(\dirname($path), basename($path));
        $this->filesystem->chmod($path, 0o640);

        return new StoredFile($key, $mimeType, $size, $sha256, $this->previewType($path, $key, $mimeType));
    }

    public function path(string $key): string
    {
        return $this->directory.'/'.self::assertKey($key);
    }

    public function remove(string $key): void
    {
        $this->filesystem->remove($this->path($key));
        $this->thumbnailer->remove($key);
    }

    /** Thumbnails are not in the backup, so make a missing one again. */
    public function thumbnailPath(string $key): ?string
    {
        $path = $this->thumbnailer->path($key);

        return is_file($path) || $this->thumbnailer->make($this->path($key), $key) ? $path : null;
    }

    /** The copy that fills a screen. Photos from before the galleries get theirs the first time somebody looks. */
    public function largePath(string $key): ?string
    {
        $path = $this->thumbnailer->largePath($key);

        return is_file($path) || $this->thumbnailer->make($this->path($key), $key) ? $path : null;
    }

    /** The JPEG copy of a HEIC photo. Not in the backup either. */
    public function copyPath(string $key): ?string
    {
        $path = $this->thumbnailer->copyPath($key);

        return is_file($path) || ($this->thumbnailer->make($this->path($key), $key) && is_file($path)) ? $path : null;
    }

    /** The contents of a JPEG to give to somebody outside. */
    public function plainPhoto(string $key): ?string
    {
        return null === $this->largePath($key) ? null : $this->thumbnailer->jpeg($key);
    }

    /** @return iterable<string> */
    public function keys(): iterable
    {
        foreach (Finder::create()->files()->in($this->directory) as $file) {
            yield $file->getRelativePathname();
        }
    }

    public static function assertKey(string $key): string
    {
        if (1 !== preg_match('#^[0-9a-f]{2}/[0-9a-f]{30}$#D', $key)) {
            throw new \InvalidArgumentException('Not a storage key.');
        }

        return $key;
    }

    private function previewType(string $path, string $key, string $mimeType): PreviewType
    {
        if (str_starts_with($mimeType, 'image/')) {
            return $this->thumbnailer->make($path, $key) ? PreviewType::Image : PreviewType::None;
        }

        return 'application/pdf' === $mimeType && str_starts_with((string) file_get_contents($path, length: 5), '%PDF-')
            ? PreviewType::Pdf
            : PreviewType::None;
    }
}
