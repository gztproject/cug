<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\ActivityEntry;
use App\Entity\AppRelease;
use App\Entity\AttachmentRevision;
use App\Entity\Contract\Archivable;
use App\Entity\Contract\Attached;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Crew;
use App\Entity\PatchRevision;
use App\Entity\User;
use App\Entity\VenueOrigin;
use App\Enum\ActivityAction;
use App\Enum\Visibility;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/** Stamps records with who and when, and writes the activity log, in the same transaction as the change itself. */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class TrackChangesListener
{
    /** Bookkeeping that says nothing about what a person did. */
    private const UNREMARKABLE_FIELDS = ['createdAt', 'createdBy', 'updatedAt', 'updatedBy', 'lastLoginAt', 'avatarKey', 'announcedAt', 'answerToldAt', 'movedFrom', 'remindedAt', 'nudgedAt', 'chasedAt', 'notices', 'nextReadAt', 'lastReadAt', 'failures', 'problem', 'etag'];

    public function __construct(
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $entityManager = $event->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();
        $now = $this->clock->now();
        $actor = $this->currentUser($entityManager);

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            if (!$entity instanceof Tracked) {
                continue;
            }
            $entity->stampCreated($now, $actor);
            $this->recompute($entityManager, $entity);
            $action = match (true) {
                $entity instanceof AttachmentRevision, $entity instanceof PatchRevision, $entity instanceof AppRelease => ActivityAction::Published,
                $entity instanceof VenueOrigin => ActivityAction::Imported,
                default => ActivityAction::Created,
            };
            $this->log($entityManager, $entity, $action, $now, $actor);
        }

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof Tracked) {
                continue;
            }
            $changes = $unitOfWork->getEntityChangeSet($entity);
            $fields = array_values(array_diff(array_keys($changes), self::UNREMARKABLE_FIELDS));
            if ([] === $fields) {
                continue;
            }
            $entity->stampUpdated($now, $actor);
            $this->recompute($entityManager, $entity);
            $this->log($entityManager, $entity, $this->updateAction($entity, $changes), $now, $actor, $fields);
        }

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Tracked) {
                $this->log($entityManager, $entity, ActivityAction::Deleted, $now, $actor);
            }
        }
    }

    /** @param array<string, array{mixed, mixed}|PersistentCollection<int, object>> $changes */
    private function updateAction(Tracked $entity, array $changes): ActivityAction
    {
        if ($entity instanceof VenueOrigin) {
            return ActivityAction::Imported;
        }
        if (!$entity instanceof Archivable || !isset($changes['archivedAt'])) {
            return ActivityAction::Changed;
        }

        return $entity->isArchived() ? ActivityAction::Archived : ActivityAction::Restored;
    }

    /** @param list<string> $fields */
    private function log(EntityManagerInterface $entityManager, Tracked $entity, ActivityAction $action, \DateTimeImmutable $now, ?User $actor, array $fields = []): void
    {
        $scope = $entity->getActivityScope();
        $label = null === $scope || $this->isVisibleToEveryone($scope) ? $entity->getActivityLabel() : null;
        $crew = $scope?->getCrew();

        $entry = new ActivityEntry(
            $now,
            $actor,
            $action,
            new \ReflectionClass($entityManager->getClassMetadata($entity::class)->getName())->getShortName(),
            $entity->getId(),
            null === $label ? null : mb_substr($label, 0, 400),
            $crew instanceof Crew && $entityManager->contains($crew) ? $crew : null,
            $fields,
        );
        $entityManager->persist($entry);
        $entityManager->getUnitOfWork()->computeChangeSet($entityManager->getClassMetadata(ActivityEntry::class), $entry);
    }

    private function isVisibleToEveryone(Scoped $scope): bool
    {
        $scopes = $scope instanceof Attached ? [$scope, ...$scope->getHomes()] : [$scope];

        return array_all($scopes, static fn (Scoped $scope): bool => Visibility::Everyone === $scope->getVisibility());
    }

    private function recompute(EntityManagerInterface $entityManager, Tracked $entity): void
    {
        $entityManager->getUnitOfWork()->recomputeSingleEntityChangeSet($entityManager->getClassMetadata($entity::class), $entity);
    }

    private function currentUser(EntityManagerInterface $entityManager): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User && $entityManager->contains($user) ? $user : null;
    }
}
