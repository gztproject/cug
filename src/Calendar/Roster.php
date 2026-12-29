<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Calendar;

use App\Entity\Contact;
use App\Entity\Crew;
use App\Entity\User;
use App\Repository\ContactRepository;
use App\Repository\CrewMembershipRepository;

/**
 * Who can be put on a performance of a crew: its members, and the people who work with it without an account.
 *
 * The second kind are contacts that the crew keeps. They are told nothing and answer nothing themselves, so
 * whoever leads the crew does both for them.
 */
final readonly class Roster
{
    public function __construct(
        private CrewMembershipRepository $memberships,
        private ContactRepository $contacts,
    ) {
    }

    /** @return array<string, User|Contact> by id, in the order of their names */
    public function of(Crew $crew): array
    {
        $people = [...$this->memberships->findPeople($crew), ...$this->contacts->findWorkingWith($crew)];
        uasort($people, static fn (User|Contact $a, User|Contact $b): int => strcasecmp($a->getName(), $b->getName()));

        return $people;
    }

    /**
     * For the menu in the calendar.
     *
     * @return array<string, array{name: string, outside: bool}> by id; outside means without an account
     */
    public function names(Crew $crew): array
    {
        return array_map(static fn (User|Contact $person): array => ['name' => $person->getName(), 'outside' => $person instanceof Contact], $this->of($crew));
    }
}
