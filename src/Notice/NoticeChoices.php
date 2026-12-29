<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Notice;

use App\Entity\User;
use App\Enum\NoticeChannel;
use App\Enum\NoticeKind;
use App\Service\MailSender;
use Twig\Attribute\AsTwigFunction;

/** Which choices about notifications a person has: the profile page shows them and saves no others. */
final readonly class NoticeChoices
{
    public function __construct(private MailSender $mail)
    {
    }

    /** @return list<NoticeKind> nothing for somebody whose crews don't use the calendar, since all of it comes from there */
    #[AsTwigFunction('notice_kinds')]
    public function kindsFor(User $user): array
    {
        if ([] === $user->getCalendarCrews()) {
            return [];
        }
        $leads = [] !== $user->getLedCalendarCrews();

        return array_values(array_filter(NoticeKind::cases(), static fn (NoticeKind $kind): bool => $leads || !$kind->isForLeads()));
    }

    /** @return list<NoticeChannel> mail only where the site can send it */
    #[AsTwigFunction('notice_channels')]
    public function channels(): array
    {
        return $this->mail->isConfigured() ? NoticeChannel::cases() : [NoticeChannel::Push];
    }
}
