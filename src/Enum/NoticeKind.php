<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What somebody can be told about. Each person chooses for each of them how, see App\Entity\User::wantsNotice(). */
enum NoticeKind: string
{
    // For whoever works.
    case Asked = 'asked';
    case Changed = 'changed';
    case Removed = 'removed';
    case Reminder = 'reminder';
    case Nudge = 'nudge';
    // For whoever leads a crew.
    case Declined = 'declined';
    case Accepted = 'accepted';
    case Unanswered = 'unanswered';
    case Incoming = 'incoming';

    public function label(): string
    {
        return 'notice.kind_'.$this->value;
    }

    /** Only whoever leads a crew is ever told this. */
    public function isForLeads(): bool
    {
        return \in_array($this, [self::Declined, self::Accepted, self::Unanswered, self::Incoming], true);
    }

    /**
     * What somebody gets who never chose.
     *
     * On the device: everything that asks for something or changes where one has to be. A yes of somebody else changes
     * nothing, so it is off. By mail: only what must not be missed by somebody who never turned notifications on.
     */
    public function isOnByDefault(NoticeChannel $channel): bool
    {
        return match ($channel) {
            NoticeChannel::Push => self::Accepted !== $this,
            NoticeChannel::Mail => \in_array($this, [self::Asked, self::Changed, self::Declined], true),
        };
    }
}
