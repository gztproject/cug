<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\Answer;
use App\Repository\AssignmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Somebody of a crew works at a performance.
 *
 * It is the crew's own business and counts only while that crew keeps the show: if the show goes
 * to another crew, that one doesn't get to see who worked for the first.
 */
#[ORM\Entity(repositoryClass: AssignmentRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_assignment', fields: ['performance', 'crew', 'user'])]
#[ORM\UniqueConstraint(name: 'uniq_assignment_contact', fields: ['performance', 'crew', 'contact'])]
#[ORM\Index(name: 'idx_assignment_answer', fields: ['answer'])]
class Assignment implements Tracked
{
    use TrackedTrait;

    public const int TASK_LENGTH = 80;
    public const int REASON_LENGTH = 300;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Performance $performance;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Crew $crew;

    /** Whoever works: somebody with an account, or else a contact of the crew, never both. The database checks that. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?User $user = null;

    /** Somebody who works with the crew and has no account. They become the user once they have one. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Contact $contact = null;

    #[ORM\Column(length: 10, enumType: Answer::class)]
    private Answer $answer = Answer::Asked;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    /** The person, or whoever leads the crew and heard it from them. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $answeredBy = null;

    /** Why not, if they said. */
    #[ORM\Column(length: self::REASON_LENGTH, nullable: true)]
    private ?string $reason = null;

    /** When whoever leads the crew was told what the person answered. Empty while that is still to do, see App\Push\AnswerNews. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $answerToldAt = null;

    /** What they do there, such as "light desk". */
    #[ORM\Column(length: self::TASK_LENGTH, nullable: true)]
    private ?string $task;

    /** When this person was told, or when it turned out that there was no need to, see App\Push\WorkNews. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $announcedAt = null;

    /** The day they knew about, while they are still to hear that it moved. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $movedFrom = null;

    /** When they were reminded the evening before, see App\Push\ReminderNews for this and the two below. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $remindedAt = null;

    /** When they were told once more that their answer is missing. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $nudgedAt = null;

    /** When whoever leads the crew was told that the answer is still missing. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $chasedAt = null;

    public function __construct(Performance $performance, Crew $crew, User|Contact $person, ?string $task = null)
    {
        $this->id = Uuid::v7();
        $this->performance = $performance;
        $this->crew = $crew;
        if ($person instanceof User) {
            $this->user = $person;
        } else {
            $this->contact = $person;
        }
        $this->task = $task;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPerformance(): Performance
    {
        return $this->performance;
    }

    public function getCrew(): Crew
    {
        return $this->crew;
    }

    /** Nobody, for somebody without an account. */
    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function getPerson(): User|Contact
    {
        return $this->user ?? $this->contact ?? throw new \LogicException('An assignment is always somebody\'s.');
    }

    public function isFor(?User $user): bool
    {
        return null !== $user && $this->user === $user;
    }

    /** Somebody without an account got one. What was said for them stays said. */
    public function handOverTo(User $user): void
    {
        $this->user = $user;
        $this->contact = null;
    }

    public function getAnswer(): Answer
    {
        return $this->answer;
    }

    public function isDeclined(): bool
    {
        return Answer::Declined === $this->answer;
    }

    public function getAnsweredAt(): ?\DateTimeImmutable
    {
        return $this->answeredAt;
    }

    public function getAnsweredBy(): ?User
    {
        return $this->answeredBy;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * Yes or no, from the person or from somebody who heard it from them.
     *
     * Whoever leads the crew is told what people say themselves, not what a lead typed in.
     */
    public function answerWith(Answer $answer, User $by, \DateTimeImmutable $at, ?string $reason = null): void
    {
        if (Answer::Asked === $answer) {
            $this->ask($at);

            return;
        }
        $reason = null === $reason ? '' : mb_substr(trim($reason), 0, self::REASON_LENGTH);
        $this->answer = $answer;
        $this->answeredAt = $at;
        $this->answeredBy = $by;
        $this->reason = Answer::Declined === $answer && '' !== $reason ? $reason : null;
        $this->answerToldAt = $this->isFor($by) ? null : $at;
    }

    /**
     * Asks again, as after the day has changed: what they said was about another day.
     *
     * @param \DateTimeImmutable|null $movedFrom the day they knew about, if they had heard of it
     */
    public function ask(\DateTimeImmutable $at, ?\DateTimeImmutable $movedFrom = null): void
    {
        $this->answer = Answer::Asked;
        $this->answeredAt = null;
        $this->answeredBy = null;
        $this->reason = null;
        $this->answerToldAt = $at;
        // The first day they knew about, if it moves twice before they hear of it.
        $this->movedFrom ??= $movedFrom;
        $this->announcedAt = null;
        $this->remindedAt = null;
        $this->nudgedAt = null;
        $this->chasedAt = null;
    }

    public function getMovedFrom(): ?\DateTimeImmutable
    {
        return $this->movedFrom;
    }

    /** Still part of what the crew plans: its own show, in its calendar, and not over. Not whether the date is on. */
    public function stillCounts(\DateTimeImmutable $today): bool
    {
        $performance = $this->performance;

        return !$performance->isArchived()
            && $performance->getShow()->getCrew() === $this->crew
            && $this->crew->isCalendarEnabled()
            && ($performance->getEndsOn() ?? $performance->getStartsOn()) >= $today;
    }

    public function getRemindedAt(): ?\DateTimeImmutable
    {
        return $this->remindedAt;
    }

    public function markReminded(\DateTimeImmutable $at): void
    {
        $this->remindedAt = $at;
    }

    public function markNudged(\DateTimeImmutable $at): void
    {
        $this->nudgedAt = $at;
    }

    public function markChased(\DateTimeImmutable $at): void
    {
        $this->chasedAt = $at;
    }

    public function getAnswerToldAt(): ?\DateTimeImmutable
    {
        return $this->answerToldAt;
    }

    public function markAnswerTold(\DateTimeImmutable $at): void
    {
        $this->answerToldAt = $at;
    }

    public function getTask(): ?string
    {
        return $this->task;
    }

    public function setTask(?string $task): static
    {
        $this->task = $task;

        return $this;
    }

    public function getAnnouncedAt(): ?\DateTimeImmutable
    {
        return $this->announcedAt;
    }

    public function markAnnounced(\DateTimeImmutable $at): void
    {
        $this->announcedAt = $at;
        $this->movedFrom = null;
    }

    /** Without the person's name. */
    public function getActivityLabel(): string
    {
        return $this->performance->getActivityLabel();
    }

    public function getActivityScope(): Scoped
    {
        return $this->performance->getShow();
    }
}
