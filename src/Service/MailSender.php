<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * Sends mail if the server is set up for it. Nothing here depends on mail arriving: whoever calls
 * this shows or keeps what the message says as well.
 */
final readonly class MailSender
{
    public function __construct(
        // Lazy, so that a mistake in MAILER_DSN doesn't break the pages that could send something.
        #[Autowire(lazy: true)]
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_DSN)%')]
        #[\SensitiveParameter]
        private string $dsn,
        #[Autowire('%env(MAIL_FROM)%')]
        private string $from,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->from && !str_starts_with($this->dsn, 'null:');
    }

    /** @return bool whether the mail server took the message */
    public function send(Email $message): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        try {
            $this->mailer->send($message->from(Address::create($this->from)));
        } catch (MailerException|MimeException $exception) {
            // Without its text, which can hold the address of the person.
            $this->logger->error('A message could not be sent: {kind}, code {code}. The test in Administration tells why.', ['kind' => $exception::class, 'code' => $exception->getCode()]);

            return false;
        }

        return true;
    }
}
