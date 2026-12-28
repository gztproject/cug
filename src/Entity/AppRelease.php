<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Repository\AppReleaseRepository;
use App\Storage\StoredFile;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** A version of the Unbound 512 app for Android, as long as no store has it. The newest one is offered. */
#[ORM\Entity(repositoryClass: AppReleaseRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_app_release_version', fields: ['version'])]
#[ORM\UniqueConstraint(name: 'uniq_app_release_storage_key', fields: ['storageKey'])]
class AppRelease implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 40)]
    private string $version;

    /** What is new, for whoever downloads it. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note;

    /** Generated name on the file volume. Never shown. */
    #[ORM\Column(length: 80)]
    private string $storageKey;

    #[ORM\Column]
    private int $size;

    #[ORM\Column(length: 64)]
    private string $sha256;

    public function __construct(string $version, StoredFile $file, ?string $note = null)
    {
        $this->id = Uuid::v7();
        $this->version = $version;
        $this->storageKey = $file->key;
        $this->size = $file->size;
        $this->sha256 = $file->sha256;
        $this->note = $note;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getFilename(): string
    {
        return 'unbound512-'.$this->version.'.apk';
    }

    public function getActivityLabel(): string
    {
        return 'Unbound 512 '.$this->version;
    }

    public function getActivityScope(): ?Scoped
    {
        return null;
    }
}
