<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Patch\VenueFile;
use App\Storage\StoredFile;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** One published venue file, byte for byte. Never changed afterwards; publishing again makes a new revision. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_patch_revision', fields: ['patch', 'number'])]
#[ORM\UniqueConstraint(name: 'uniq_patch_revision_storage_key', fields: ['storageKey'])]
class PatchRevision implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'revisions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Patch $patch;

    #[ORM\Column]
    private int $number;

    /** Generated name on the file volume. Never shown. */
    #[ORM\Column(length: 80)]
    private string $storageKey;

    #[ORM\Column]
    private int $size;

    #[ORM\Column(length: 64)]
    private string $sha256;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note;

    #[ORM\Column]
    private int $formatVersion;

    /** Null when the file is of a version this server can't read. */
    #[ORM\Column(nullable: true)]
    private ?int $headCount;

    /** @var ?list<int> */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $universes;

    public function __construct(Patch $patch, int $number, StoredFile $file, VenueFile $content, ?string $note = null)
    {
        $this->id = Uuid::v7();
        $this->patch = $patch;
        $this->number = $number;
        $this->storageKey = $file->key;
        $this->size = $file->size;
        $this->sha256 = $file->sha256;
        $this->note = $note;
        $this->formatVersion = $content->version;
        $this->headCount = null === $content->heads ? null : \count($content->heads);
        $this->universes = $content->universes();
        $patch->getRevisions()->add($this);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPatch(): Patch
    {
        return $this->patch;
    }

    public function getNumber(): int
    {
        return $this->number;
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

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getFormatVersion(): int
    {
        return $this->formatVersion;
    }

    public function getHeadCount(): ?int
    {
        return $this->headCount;
    }

    /** @return ?list<int> */
    public function getUniverses(): ?array
    {
        return $this->universes;
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %d', $this->patch->getName(), $this->number);
    }

    public function getActivityScope(): Scoped
    {
        return $this->patch;
    }
}
