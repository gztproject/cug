<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\FeedbackStatus;
use App\Enum\FeedbackVerdict;
use App\Enum\VenueTopic;
use App\Repository\VenueFeedbackRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Somebody's answer to "Is this still current?".
 *
 * Anyone who can see the venue may answer, viewers included. It never changes the
 * venue's details: whoever keeps the venue reads it and decides.
 */
#[ORM\Entity(repositoryClass: VenueFeedbackRepository::class)]
#[ORM\Index(name: 'idx_feedback_venue_status', fields: ['venue', 'status'])]
class VenueFeedback implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(length: 10, enumType: FeedbackVerdict::class)]
    private FeedbackVerdict $verdict;

    #[ORM\Column(length: 10, enumType: FeedbackStatus::class)]
    private FeedbackStatus $status;

    #[ORM\Column(length: 12, nullable: true, enumType: VenueTopic::class)]
    private ?VenueTopic $topic = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\NotBlank(groups: ['report'])]
    #[Assert\Length(max: 4000, groups: ['report'])]
    private ?string $message = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $resolvedBy = null;

    private function __construct(Venue $venue, FeedbackVerdict $verdict, FeedbackStatus $status)
    {
        $this->id = Uuid::v7();
        $this->venue = $venue;
        $this->verdict = $verdict;
        $this->status = $status;
    }

    /** Nothing to decide, so it is settled at once. */
    public static function stillCurrent(Venue $venue): self
    {
        return new self($venue, FeedbackVerdict::Current, FeedbackStatus::Accepted);
    }

    public static function somethingChanged(Venue $venue): self
    {
        return new self($venue, FeedbackVerdict::Changed, FeedbackStatus::Open);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getVerdict(): FeedbackVerdict
    {
        return $this->verdict;
    }

    public function getStatus(): FeedbackStatus
    {
        return $this->status;
    }

    public function getTopic(): ?VenueTopic
    {
        return $this->topic;
    }

    public function setTopic(?VenueTopic $topic): static
    {
        $this->topic = $topic;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function getResolvedBy(): ?User
    {
        return $this->resolvedBy;
    }

    public function isOpen(): bool
    {
        return FeedbackStatus::Open === $this->status;
    }

    public function resolve(FeedbackStatus $status, \DateTimeImmutable $at, User $by): void
    {
        if (FeedbackStatus::Open === $status) {
            throw new \InvalidArgumentException('Feedback is settled by accepting or dismissing it.');
        }
        if (!$this->isOpen()) {
            throw new \DomainException('This feedback is already settled.');
        }

        $this->status = $status;
        $this->resolvedAt = $at;
        $this->resolvedBy = $by;
    }

    public function getActivityLabel(): string
    {
        return $this->venue->getName();
    }

    public function getActivityScope(): Scoped
    {
        return $this->venue;
    }
}
