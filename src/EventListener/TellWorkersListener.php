<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Entity\PendingNews;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Answer;
use App\Enum\NoticeKind;
use App\Notice\Snapshot;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Notes what the people on a performance have to hear of: that it moved, changed or is off, or that they were taken off it.
 *
 * It listens to what is saved and not to one form, because a performance also changes when a shared calendar does.
 * Before the listener that writes the log, which then sees who is asked again.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 10)]
final readonly class TellWorkersListener
{
    private const array DAYS = ['startsOn', 'endsOn'];
    private const array REST = ['callTime', 'startTime', 'endTime', 'space', 'placeName', 'placeAddress'];
    private const array WHETHER = ['status', 'archivedAt'];

    public function __construct(
        private Security $security,
        private ClockInterface $clock,
        private SiteTime $time,
    ) {
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $entityManager = $event->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();
        $actor = $this->security->getUser();
        $actor = $actor instanceof User ? $actor : null;

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Performance) {
                $this->changed($entityManager, $entity, $unitOfWork->getEntityChangeSet($entity), $actor);
            }
        }
        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Assignment) {
                $this->takenOff($entityManager, $entity, $actor);
            }
        }
        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Assignment) {
                $this->putBack($entityManager, $entity);
            }
        }
    }

    /** @param array<string, mixed> $changes */
    private function changed(EntityManagerInterface $entityManager, Performance $performance, array $changes, ?User $actor): void
    {
        $dayMoved = self::has($changes, ...self::DAYS);
        // A new day is told with the question that follows it, which says where and when as well.
        $otherNews = self::has($changes, ...self::WHETHER) || (!$dayMoved && self::has($changes, ...self::REST));
        if ((!$dayMoved && !$otherNews) || ($performance->getEndsOn() ?? $performance->getStartsOn()) < $this->time->today()) {
            return;
        }

        $now = $this->clock->now();
        $before = Snapshot::before($performance, $changes);
        $firstDay = \is_array($changes['startsOn'] ?? null) && $changes['startsOn'][0] instanceof \DateTimeImmutable ? $changes['startsOn'][0] : null;
        foreach ($entityManager->getRepository(Assignment::class)->findBy(['performance' => $performance]) as $assignment) {
            $user = $assignment->getUser();
            $heardOfIt = null !== $assignment->getAnnouncedAt();
            $wasComing = !$assignment->isDeclined();
            // What they said was about another day. Whoever moves it is there on the new one.
            if ($dayMoved && !$assignment->isFor($actor)) {
                $assignment->ask($now, $heardOfIt ? $firstDay : null);
                $entityManager->getUnitOfWork()->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(Assignment::class), $assignment);
            }
            if ($otherNews && null !== $user && $user !== $actor && $heardOfIt && $wasComing) {
                $this->note($entityManager, new PendingNews($user, $performance, NoticeKind::Changed, $now, $before));
            }
        }
    }

    /** Only somebody who knew that they were on it, and was still expected. */
    private function takenOff(EntityManagerInterface $entityManager, Assignment $assignment, ?User $actor): void
    {
        $user = $assignment->getUser();
        $performance = $assignment->getPerformance();
        if (null === $user || $user === $actor || null === $assignment->getAnnouncedAt() || $assignment->isDeclined() || $performance->isCancelled() || !$assignment->stillCounts($this->time->today())) {
            return;
        }
        $this->note($entityManager, new PendingNews($user, $performance, NoticeKind::Removed, $this->clock->now()));
    }

    /** Taken off by mistake and ticked again before they heard of it: then they hear of neither. */
    private function putBack(EntityManagerInterface $entityManager, Assignment $assignment): void
    {
        $user = $assignment->getUser();
        $pending = $entityManager->getRepository(PendingNews::class);
        if (null === $user || Answer::Asked === $assignment->getAnswer() || !$pending->isWaitingToHearOfRemoval($user, $assignment->getPerformance())) {
            return;
        }
        $assignment->markAnnounced($this->clock->now());
        $entityManager->getUnitOfWork()->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(Assignment::class), $assignment);
    }

    /** @param array<string, mixed> $changes */
    private static function has(array $changes, string ...$fields): bool
    {
        return array_any($fields, static fn (string $field): bool => isset($changes[$field]));
    }

    private function note(EntityManagerInterface $entityManager, PendingNews $news): void
    {
        $entityManager->persist($news);
        $entityManager->getUnitOfWork()->computeChangeSet($entityManager->getClassMetadata(PendingNews::class), $news);
    }
}
