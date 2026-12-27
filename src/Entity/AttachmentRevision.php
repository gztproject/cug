<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\PreviewType;
use App\Storage\HeifDecoder;
use App\Storage\StoredFile;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** One upload. Never changed afterwards; a new upload makes a new revision. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_attachment_revision', fields: ['attachment', 'number'])]
#[ORM\UniqueConstraint(name: 'uniq_revision_storage_key', fields: ['storageKey'])]
class AttachmentRevision implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'revisions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Attachment $attachment;

    #[ORM\Column]
    private int $number;

    /** Generated name on the file volume. Never shown. */
    #[ORM\Column(length: 80)]
    private string $storageKey;

    #[ORM\Column(length: 255)]
    private string $originalFilename;

    /** Read from the content, not taken from the browser. */
    #[ORM\Column(length: 255)]
    private string $mimeType;

    #[ORM\Column(type: 'bigint')]
    private int $size;

    #[ORM\Column(length: 64)]
    private string $sha256;

    #[ORM\Column(length: 10, enumType: PreviewType::class)]
    private PreviewType $previewType;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note;

    public function __construct(Attachment $attachment, int $number, StoredFile $file, string $originalFilename, ?string $note = null)
    {
        $this->id = Uuid::v7();
        $this->attachment = $attachment;
        $this->number = $number;
        $this->storageKey = $file->key;
        $this->mimeType = $file->mimeType;
        $this->size = $file->size;
        $this->sha256 = $file->sha256;
        $this->previewType = $file->previewType;
        $this->originalFilename = $originalFilename;
        $this->note = $note;
        $attachment->getRevisions()->add($this);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAttachment(): Attachment
    {
        return $this->attachment;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getOriginalFilename(): string
    {
        return $this->originalFilename;
    }

    /** As a label only. What the file really is, the server decides from its contents. */
    public function getExtension(): ?string
    {
        $extension = pathinfo($this->originalFilename, \PATHINFO_EXTENSION);

        return 1 === preg_match('/^[\p{L}\p{N}]{1,10}$/Du', $extension) ? mb_strtoupper($extension) : null;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getPreviewType(): PreviewType
    {
        return $this->previewType;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function isImage(): bool
    {
        return PreviewType::Image === $this->previewType;
    }

    /** Shown as a JPEG copy, because most browsers can't show the original. */
    public function isHeif(): bool
    {
        return $this->isImage() && HeifDecoder::reads($this->mimeType);
    }

    public function canBeShownInline(): bool
    {
        return PreviewType::None !== $this->previewType;
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %d', $this->attachment->getTitle(), $this->number);
    }

    public function getActivityScope(): Scoped
    {
        return $this->attachment;
    }
}
