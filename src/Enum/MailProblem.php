<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/**
 * Why a letter didn't go out, as far as the answer of the mail server tells. Each has a text that
 * says what to check. The answer itself is always shown too, because servers word it as they like.
 */
enum MailProblem: string
{
    case Missing = 'missing';
    case Settings = 'settings';
    case From = 'from';
    case UnknownServer = 'unknown_server';
    case ConnectionRefused = 'connection_refused';
    case NoAnswer = 'no_answer';
    case Closed = 'closed';
    case Certificate = 'certificate';
    case Encryption = 'encryption';
    case Login = 'login';
    case LoginNeeded = 'login_needed';
    case Sender = 'sender';
    case Recipient = 'recipient';
    case Relay = 'relay';
    case Unproven = 'unproven';
    case Machine = 'machine';
    case Letter = 'letter';
    case Later = 'later';
    case Other = 'other';

    /** The server never said no: there was no connection, or it broke. */
    public static function inConnection(string $error): self
    {
        return match (1) {
            // It offers only ways that we don't know.
            preg_match('/authenticator/i', $error) => self::Login,
            preg_match('/getaddrinfo|name or service not known|name resolution|no address associated/i', $error) => self::UnknownServer,
            preg_match('/connection refused/i', $error) => self::ConnectionRefused,
            preg_match('/certificate|fingerprint/i', $error) => self::Certificate,
            preg_match('/timed out|unreachable|no route/i', $error) => self::NoAnswer,
            preg_match('/\b(ssl|tls|starttls|crypto)\b/i', $error) => self::Encryption,
            default => self::Closed,
        };
    }

    /**
     * @param string $answer  what the server said, beginning with its code
     * @param string $command what it was answering, such as "RCPT TO:<...>", or nothing if it refused at once
     */
    public static function inAnswer(string $answer, string $command): self
    {
        // Addresses could hold any of the words below.
        $answer = (string) preg_replace('/\S+@\S+/', '', $answer);
        $says = static fn (string $pattern): bool => 1 === preg_match('/'.$pattern.'/i', $answer);
        $isFinal = str_starts_with($answer, '5');

        return match (true) {
            '' !== $command && str_starts_with($command, 'AUTH') => $isFinal ? self::Login : self::Later,
            $says('starttls') => self::Encryption,
            $says('^530|auth\w* (is )?(required|needed)|not authenticated|must (first )?(authenticate|log ?in)') => self::LoginNeeded,
            // These come before the temporary refusals: many servers send them as such, and waiting doesn't help.
            $says('\brelay(ing)?\b(?!\.[a-z])') => self::Relay,
            $says('\b5\.7\.2[0-9]\b|\b(dmarc|dkim|spf)\b') => self::Unproven,
            '.' === $command && $says('\b(message|content|virus|unsolicited)\b') => self::Letter,
            $says('block(ed|list)|black ?list|\brbl\b|spamhaus|reputation|client host|reverse|\bptr\b') => self::Machine,
            $says('\bsender\b|from address|\b[45]\.1\.[78]\b|not owned|send ?as') => self::Sender,
            !$isFinal => self::Later,
            '' === $command => self::Machine,
            str_starts_with($command, 'MAIL') => self::Sender,
            str_starts_with($command, 'RCPT') => self::Recipient,
            'DATA' === $command, '.' === $command => self::Letter,
            default => self::Other,
        };
    }
}
