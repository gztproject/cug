<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Api;

use App\Entity\Crew;
use App\Entity\Scope;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Enum\Visibility;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Reads "visibility" and "crew_id" of a new record, within the limits that the form on the site has too. */
final readonly class ScopeReader
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param InputBag<bool|float|int|string> $fields
     * @param Scope                           $default what the form would start with
     */
    public function read(InputBag $fields, User $user, Scope $default): Scope
    {
        $crews = $user->getCrews(CrewRole::Editor);
        $crew = $default->crew;
        $crewId = $fields->getString('crew_id');
        if ('' !== $crewId) {
            $crew = array_find($crews, static fn (Crew $candidate): bool => $candidate->getId()->toRfc4122() === strtolower($crewId))
                ?? throw $this->refuse('crew_id', 'api.crew_not_yours');
        }

        $visibility = $fields->getString('visibility');
        if ('' === $visibility) {
            return new Scope($crew, $default->everyone);
        }

        return match (Visibility::tryFrom($visibility)) {
            Visibility::Everyone => $user->mayShareWithEveryone() ? new Scope($crew, true) : throw $this->refuse('visibility', 'api.may_not_share'),
            Visibility::Crew => null !== $crew ? new Scope($crew) : throw $this->refuse('visibility', 'api.no_crew'),
            Visibility::Owner => '' === $crewId ? new Scope() : throw $this->refuse('crew_id', 'api.crew_not_yours'),
            null => throw $this->refuse('visibility', 'api.unknown_visibility'),
        };
    }

    private function refuse(string $field, string $reason): Problem
    {
        return Problem::invalid([['field' => $field, 'detail' => $this->translator->trans($reason)]]);
    }
}
