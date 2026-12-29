<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Enum\NoticeKind;
use App\Repository\PendingNewsRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Something that happened to a performance that somebody works on, and that they still have to hear of.
 *
 * It waits here for a few quiet minutes, so that three corrections in a row are told once, and one
 * that is taken back is never told. App\Push\ChangeNews sends it and removes it.
 */
#[ORM\Entity(repositoryClass: PendingNewsRepository::class)]
#[ORM\Index(name: 'idx_pending_news_created', columns: ['created_at'])]
class PendingNews
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Performance $performance;

    #[ORM\Column(length: 12, enumType: NoticeKind::class)]
    private NoticeKind $kind;

    /**
     * How it was before, to say what is different once it is told: see App\Notice\Snapshot.
     *
     * @var array<string, string|null>
     */
    #[ORM\Column(type: 'json')]
    private array $before;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, string|null> $before */
    public function __construct(User $user, Performance $performance, NoticeKind $kind, \DateTimeImmutable $at, array $before = [])
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->performance = $performance;
        $this->kind = $kind;
        $this->before = $before;
        $this->createdAt = $at;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getPerformance(): Performance
    {
        return $this->performance;
    }

    public function getKind(): NoticeKind
    {
        return $this->kind;
    }

    /** @return array<string, string|null> */
    public function getBefore(): array
    {
        return $this->before;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
