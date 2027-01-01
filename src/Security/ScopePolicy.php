<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use App\Entity\Contact;
use App\Entity\Contract\Attached;
use App\Entity\Contract\Scoped;
use App\Entity\Scope;
use App\Entity\User;
use App\Enum\Visibility;
use Doctrine\ORM\QueryBuilder;

/** The one place that says who sees and who changes a record: once for objects, once for queries. */
final class ScopePolicy
{
    public function canView(Scoped $record, User $user): bool
    {
        foreach ($record instanceof Attached ? $record->getHomes() : [] as $home) {
            if (!$this->canView($home, $user)) {
                return false;
            }
        }

        return Visibility::Everyone === $record->getVisibility() || $this->isKeeper($record, $user);
    }

    public function canEdit(Scoped $record, User $user): bool
    {
        if (!$this->canView($record, $user)) {
            return false;
        }

        $crew = $record->getCrew();
        if (null !== $crew) {
            return $user->isEditorOf($crew);
        }

        return $this->owns($record, $user)
            && (Visibility::Owner === $record->getVisibility() || $user->mayShareWithEveryone());
    }

    /**
     * Permanent deletion is for administrators in their view, with two exceptions: what only the owner can see is
     * the owner's to delete, and a contact is personal data, which must never wait for an administrator.
     */
    public function canDelete(Scoped $record, User $user, bool $inAdminView = false): bool
    {
        if (!$this->canView($record, $user)) {
            return false;
        }

        return $inAdminView
            || (Visibility::Owner === $record->getVisibility() && $this->owns($record, $user))
            || ($record instanceof Contact && $this->canEdit($record, $user));
    }

    /** Whether everybody who keeps $record also sees a place of $owner with this $scope. */
    public function keeperSees(Scoped $record, Scope $scope, User $owner): bool
    {
        if ($scope->everyone) {
            return true;
        }

        $crew = $record->getCrew();
        if (null === $scope->crew) {
            return null === $crew && $record->getOwner()->getId()->equals($owner->getId());
        }

        return null === $crew ? $record->getOwner()->isMemberOf($scope->crew) : $crew->getId()->equals($scope->crew->getId());
    }

    /**
     * The same rule as canView(), without the part about where a file or patch hangs.
     *
     * @param bool $orNone for a record that may be missing, such as the venue of a performance: where there is none, nothing is hidden
     */
    public function restrict(QueryBuilder $query, string $alias, User $user, bool $orNone = false): QueryBuilder
    {
        return $query
            ->andWhere(\sprintf('('.($orNone ? '%1$s.id IS NULL OR ' : '').'%1$s.visibility = :scope_everyone OR %1$s.crew IN (:scope_crews) OR (%1$s.crew IS NULL AND %1$s.owner = :scope_user))', $alias))
            ->setParameter('scope_everyone', Visibility::Everyone->value)
            ->setParameter('scope_crews', array_map(static fn ($crew) => $crew->getId()->toRfc4122(), $user->getCrews()))
            ->setParameter('scope_user', $user->getId()->toRfc4122());
    }

    /** @return array{string, array<string, mixed>} the same rule as SQL, for the search */
    public function toSql(string $alias, User $user): array
    {
        return [
            \sprintf("(%1\$s.visibility = 'everyone' OR %1\$s.crew_id IN (:scope_crews) OR (%1\$s.crew_id IS NULL AND %1\$s.owner_id = :scope_user))", $alias),
            [
                'scope_crews' => array_map(static fn ($crew) => $crew->getId()->toRfc4122(), $user->getCrews()),
                'scope_user' => $user->getId()->toRfc4122(),
            ],
        ];
    }

    private function isKeeper(Scoped $record, User $user): bool
    {
        $crew = $record->getCrew();

        return null !== $crew ? $user->isMemberOf($crew) : $this->owns($record, $user);
    }

    private function owns(Scoped $record, User $user): bool
    {
        return $record->getOwner()->getId()->equals($user->getId());
    }
}
