<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Enum\MailProblem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * Sends a letter and tells what the mail server said about it, for administrators of the site.
 * Never tells the password, nor anything else that was sent for signing in.
 */
final readonly class MailCheck
{
    /** What may be repeated of our side of the conversation. The rest is a name or password in base64. */
    private const string HARMLESS = '/^((EHLO|HELO) \S+|(MAIL FROM|RCPT TO):<.*|STARTTLS|DATA|RSET|NOOP|QUIT|\.)$/';

    public function __construct(
        #[Autowire(service: 'mailer.transport_factory')]
        private Transport $transports,
        #[Autowire('%env(MAILER_DSN)%')]
        #[\SensitiveParameter]
        private string $dsn,
        #[Autowire('%env(MAIL_FROM)%')]
        private string $from,
    ) {
    }

    /** What is wrong before anything is sent. */
    public function findProblemInSettings(): ?MailProblem
    {
        if ('' === $this->from || '' === $this->dsn || str_starts_with($this->dsn, 'null:')) {
            return MailProblem::Missing;
        }

        try {
            $this->connect();
        } catch (MailerException) {
            return MailProblem::Settings;
        }

        try {
            Address::create($this->from);
        } catch (MimeException) {
            return MailProblem::From;
        }

        return null;
    }

    /** @return array{server: string, username: string, encrypted: ?bool, from: string} without the password; encrypted is null where it isn't known */
    public function describeSettings(): array
    {
        $transport = $this->connect();
        $stream = $transport instanceof EsmtpTransport ? $transport->getStream() : null;

        return [
            'server' => $stream instanceof SocketStream ? $stream->getHost().':'.$stream->getPort() : (string) $transport,
            'username' => $transport instanceof EsmtpTransport ? $transport->getUsername() : '',
            'encrypted' => $stream instanceof SocketStream ? $stream->isTLS() : null,
            'from' => $this->from,
        ];
    }

    /**
     * @return array{problem: ?MailProblem, answer: string, conversation: list<string>} the answer is the server's
     *                                                                                  own, or the error if it gave none
     */
    public function send(Email $letter): array
    {
        try {
            $sent = $this->connect()->send($letter->from(Address::create($this->from)));
            $conversation = self::read($sent?->getDebug() ?? '');

            return ['problem' => null, 'answer' => self::findLastAnswer($conversation, '2')[0], 'conversation' => $conversation];
        } catch (TransportExceptionInterface $exception) {
            $conversation = self::read($exception instanceof TransportException ? $exception->getDebug() : '');
            [$answer, $command] = self::findLastAnswer($conversation, '45');
            // Some servers hang up on a wrong password, which must not look like a broken connection.
            if ('' === $answer || (0 === $exception->getCode() && !str_starts_with($command, 'AUTH'))) {
                $error = mb_scrub($exception->getMessage());

                return ['problem' => MailProblem::inConnection($error), 'answer' => $error, 'conversation' => $conversation];
            }

            return ['problem' => MailProblem::inAnswer($answer, $command), 'answer' => $answer, 'conversation' => $conversation];
        }
    }

    /** A connection of its own, so that the conversation is a whole one. */
    private function connect(): TransportInterface
    {
        return $this->transports->fromString($this->dsn);
    }

    /**
     * @return list<string> lines beginning with "> " for ours and "< " for the server's
     */
    private static function read(string $debug): array
    {
        preg_match_all('/^\[[^]]*] ([<>]) (.*)$/m', mb_scrub($debug), $matches, \PREG_SET_ORDER);
        $lines = $secrets = [];
        foreach ($matches as [, $side, $text]) {
            $text = rtrim($text);
            if ('>' === $side && 1 !== preg_match(self::HARMLESS, $text)) {
                // "AUTH LOGIN" is followed by lines of their own, "AUTH PLAIN" by everything at once.
                $isStart = 1 === preg_match('/^AUTH ([A-Z0-9-]+)(?: (.+))?$/', $text, $start);
                $secrets[] = $isStart ? $start[2] ?? '' : $text;
                $text = $isStart ? 'AUTH '.$start[1].(isset($start[2]) ? ' …' : '') : '…';
            }
            $lines[] = $side.' '.$text;
        }

        // Some servers repeat what they didn't understand. The longest first, because one can be a part of another.
        $secrets = array_filter($secrets, static fn (string $secret): bool => '' !== $secret);
        usort($secrets, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        return str_replace($secrets, '…', $lines);
    }

    /**
     * @param list<string> $conversation
     * @param string       $kinds        first digits of the codes that count
     *
     * @return array{string, string} the last such answer, which can have several lines, and the command before it
     */
    private static function findLastAnswer(array $conversation, string $kinds): array
    {
        $answer = [];
        $command = '';
        $isWhole = false;
        foreach (array_reverse($conversation) as $line) {
            if ([] === $answer) {
                if (1 === preg_match('/^< ['.$kinds.']\d\d(?!-)/', $line)) {
                    $answer[] = substr($line, 2);
                }
            } elseif (str_starts_with($line, '> ') && '> …' !== $line) {
                $command = substr($line, 2);
                break;
            } elseif ('> …' === $line) {
                $isWhole = true;
            } elseif (!$isWhole) {
                array_unshift($answer, substr($line, 2));
            }
        }

        return [implode("\n", $answer), $command];
    }
}
