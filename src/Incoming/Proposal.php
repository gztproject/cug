<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;

/** Which show and venue an incoming event is probably about. Somebody always looks at it before anything is stored. */
final readonly class Proposal
{
    /**
     * @param ?Show        $show        a known one
     * @param string       $newShow     what the show would be called if it isn't known
     * @param ?Space       $space       the one that is meant, or the only one there is in that town
     * @param bool         $isGuess     whether only the town speaks for it
     * @param ?string      $town        as far as it is known
     * @param list<Space>  $nearby      everything else in that town
     * @param ?NewVenue    $newVenue    when the calendar names one that isn't known
     * @param ?Performance $performance that somebody has entered already
     * @param bool         $oneOff      whether it was an event without a show the last time that something was called like this
     */
    public function __construct(
        public ?Show $show,
        public string $newShow,
        public ?Space $space,
        public bool $isGuess,
        public ?string $town,
        public array $nearby,
        public ?NewVenue $newVenue,
        public ?Performance $performance,
        public bool $oneOff = false,
    ) {
    }

    /** Whether nothing is left open and nothing new is made, so that several can be confirmed at once. */
    public function isClear(): bool
    {
        return null !== $this->show && null !== $this->space && !$this->isGuess;
    }
}
