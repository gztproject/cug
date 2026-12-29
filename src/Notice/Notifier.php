<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Notice;

use App\Entity\User;
use App\Enum\NoticeChannel;
use App\Enum\NoticeKind;
use App\Push\News;
use App\Push\Pusher;
use App\Service\MailSender;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Tells one person one thing, in their language and in the ways they chose for that kind of news:
 * as a notification on their devices, by mail, both or not at all.
 */
final readonly class Notifier
{
    public function __construct(
        private Pusher $pusher,
        private MailSender $mail,
        private LocaleSwitcher $localeSwitcher,
        private UrlGeneratorInterface $urls,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale,
    ) {
    }

    /**
     * @param callable(): News $write called in the language of whoever gets it, and only if they want it
     *
     * @return bool whether they wanted to be told
     */
    public function tell(User $user, NoticeKind $kind, callable $write): bool
    {
        $byPush = $user->wantsNotice($kind, NoticeChannel::Push);
        $byMail = $user->wantsNotice($kind, NoticeChannel::Mail) && $this->mail->isConfigured() && '' !== $user->getEmail();
        if (!$user->isActive() || (!$byPush && !$byMail)) {
            return false;
        }

        $locale = $user->getLocale() ?? $this->defaultLocale;
        $news = $this->localeSwitcher->runWithLocale($locale, $write);
        if ($byPush) {
            $this->pusher->send($user, $news);
        }
        if ($byMail) {
            $this->mail->send(new TemplatedEmail()
                ->to(new Address($user->getEmail(), $user->getName()))
                ->subject($news->title)
                ->locale($locale)
                ->textTemplate('mail/notice.txt.twig')
                ->context([
                    'news' => $news,
                    'kind' => $kind,
                    'link' => rtrim($this->urls->generate('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL), '/').$news->path,
                    'settings' => $this->urls->generate('app_account', ['_fragment' => 'notices'], UrlGeneratorInterface::ABSOLUTE_URL),
                ]));
        }

        return true;
    }
}
