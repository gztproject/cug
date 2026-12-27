<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use App\Enum\MailProblem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;

/** With a mail server of its own, which refuses in every way that the page explains. */
final class MailCheckTest extends AppTestCase
{
    private const string PASSWORD_THERE = 'poštni ključ/42';

    private ?Process $server = null;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('alma', admin: true);
    }

    protected function tearDown(): void
    {
        $this->server?->stop(0);
        parent::tearDown();
    }

    public function testALetterThatIsTaken(): void
    {
        $this->useServer([]);
        $page = $this->get('/admin/mail');
        self::assertSame('alma@example.org', $page->filter('#mail_check_to')->attr('value'));
        self::assertStringContainsString('posta@example.org', $page->filter('.facts')->text());
        self::assertStringNotContainsString('ključ', $page->html());

        $this->submit('mail_check', ['to' => 'preizkus@example.org']);
        self::assertResponseRedirects('/admin/mail');
        $page = $this->client->followRedirect();
        self::assertSame('Strežnik je prevzel pismo za preizkus@example.org.', $page->filter('.notice h2')->text());
        self::assertSame('250 2.0.0 Ok: queued as 4XyZ12', $page->filter('.transcript')->first()->text());
        $conversation = $page->filter('.transcript')->last()->text(normalizeWhitespace: false);
        self::assertStringContainsString("> AUTH LOGIN\n< 334 VXNlcm5hbWU6\n> …\n< 334 UGFzc3dvcmQ6\n> …\n< 235 2.7.0", $conversation);
        self::assertStringContainsString("> MAIL FROM:<cug@example.org>\n< 250 2.1.0 Ok\n> RCPT TO:<preizkus@example.org>", $conversation);
        $this->assertNoPassword($page->html());

        self::assertCount(0, $this->get('/admin/mail')->filter('.notice'), 'Shown once.');
    }

    /** @return iterable<string, array{array<string, string>, MailProblem, string}> */
    public static function refusals(): iterable
    {
        yield 'password' => [['AUTH' => '535 5.7.8 Error: authentication failed'], MailProblem::Login, '535 5.7.8 Error: authentication failed'];
        yield 'password, on several lines' => [['AUTH' => "535-5.7.8 Username and Password not accepted.\r\n535 5.7.8 More at example.org"], MailProblem::Login, "535-5.7.8 Username and Password not accepted.\n535 5.7.8 More at example.org"];
        yield 'password, repeated by the server' => [['AUTH' => '535 5.7.8 Not good: {line}'], MailProblem::Login, '535 5.7.8 Not good: AUTH PLAIN …'];
        yield 'signing in for now' => [['AUTH' => '454 4.7.0 Temporary authentication failure'], MailProblem::Later, '454 4.7.0 Temporary authentication failure'];
        yield 'sender' => [['MAIL' => '550 5.7.1 Not yours'], MailProblem::Sender, '550 5.7.1 Not yours'];
        yield 'sender, when it hears the recipient' => [['RCPT' => '553 5.7.1 <cug@example.org>: Sender address rejected: not owned by user posta@example.org'], MailProblem::Sender, 'not owned by user'];
        yield 'recipient' => [['RCPT' => '550 5.1.1 <alma@example.org>: Recipient address rejected: User unknown'], MailProblem::Recipient, 'User unknown'];
        yield 'other domains' => [['RCPT' => '454 4.7.1 <alma@example.org>: Relay access denied'], MailProblem::Relay, 'Relay access denied'];
        yield 'greylisting' => [['RCPT' => '450 4.2.0 <alma@example.org>: Greylisted, try again later'], MailProblem::Later, 'Greylisted'];
        yield 'letter' => [['.' => '554 5.7.1 This message looks like spam'], MailProblem::Letter, 'looks like spam'];
        yield 'domain without DMARC' => [['.' => '550 5.7.26 This mail is unauthenticated: the domain has no SPF or DKIM'], MailProblem::Unproven, '5.7.26'];
        yield 'everything from here' => [['greeting' => '554 5.7.1 Service unavailable; client host blocked using zen.example.org'], MailProblem::Machine, 'client host blocked'];
        // The mail library words this in two ways, depending on whether it reads before or after the server is gone.
        yield 'hanging up' => [['greeting' => ''], MailProblem::Closed, ''];
        yield 'hanging up on a wrong password' => [['AUTH' => '535 5.7.8 Goodbye', 'RSET' => ''], MailProblem::Login, '535 5.7.8 Goodbye'];
    }

    /** @param array<string, string> $answers */
    #[DataProvider('refusals')]
    public function testARefusal(array $answers, MailProblem $problem, string $answer): void
    {
        $this->useServer($answers);
        $this->assertExplained($problem, $answer);
    }

    public function testWithoutAServerThere(): void
    {
        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($free);
        $address = (string) stream_socket_get_name($free, false);
        fclose($free);
        $this->useSettings('smtp://'.$address);
        $this->assertExplained(MailProblem::ConnectionRefused, 'Connection refused');

        $this->useSettings('smtp://posta.invalid:587');
        $this->assertExplained(MailProblem::UnknownServer, 'getaddrinfo');
    }

    public function testEncryption(): void
    {
        $port = $this->startServer([], 'tls');
        $this->useSettings('smtps://127.0.0.1:'.$port);
        self::assertStringContainsString('od začetka povezave', $this->get('/admin/mail')->filter('.facts')->text());
        $this->assertExplained(MailProblem::Certificate, 'certificate verify failed');

        $this->server->stop(0);
        $port = $this->startServer([]);
        $this->useSettings('smtps://127.0.0.1:'.$port);
        $this->assertExplained(MailProblem::Encryption, 'SSL');
    }

    /** A mistake in .env must not break the pages that send mail: somebody has to be able to find it. */
    #[TestWith(['smtp://posta:moj#ključ@posta.example.org:587', 'cug@example.org', MailProblem::Settings])]
    #[TestWith(['smtp://posta:moj/ključ@posta.example.org:587', 'cug@example.org', MailProblem::Settings])]
    #[TestWith(['posta.example.org', 'cug@example.org', MailProblem::Settings])]
    #[TestWith(['smtp://posta.example.org:587', 'CUG', MailProblem::From])]
    #[TestWith(['smtp://posta.example.org:587', '', MailProblem::Missing])]
    #[TestWith(['null://null', 'cug@example.org', MailProblem::Missing])]
    public function testMistakesInTheSettings(string $dsn, string $from, MailProblem $problem): void
    {
        $crew = $this->crew('sever');
        $this->useSettings($dsn, $from);
        $page = $this->get('/admin/mail');
        self::assertResponseIsSuccessful();
        self::assertSame($this->title($problem), $page->filter('.notice h2')->text());
        self::assertCount(0, $page->filter('form[name=mail_check]'));
        self::assertStringNotContainsString('ključ', $page->html());

        $this->get('/admin/invite');
        $this->submit('invitation', ['name' => 'Jure', 'email' => 'jure@example.org', 'crew' => $crew->getId()->toRfc4122(), 'role' => 'viewer']);
        self::assertResponseRedirects('/crews/'.$crew->getId().'#invitations');
        $notice = $this->client->followRedirect()->filter('#invitations .notice');
        self::assertStringContainsString('Pošta ni bila poslana', $notice->text());
        self::assertSame('/admin/mail', $notice->filter('a')->attr('href'));
    }

    public function testOnlyForAdministratorsOfTheSite(): void
    {
        $this->useSettings('smtp://posta.example.org:587');
        $this->submitWithBadAddress();
        $this->client->getCookieJar()->clear();
        $this->signIn($this->user('eva', ['sever' => CrewRole::Administrator]));
        $this->get('/admin/mail');
        self::assertResponseStatusCodeSame(403);
    }

    private function submitWithBadAddress(): void
    {
        $this->get('/admin/mail');
        foreach (['', 'alma', "alma@example.org\nBcc: vid@example.org"] as $address) {
            $this->submit('mail_check', ['to' => $address]);
            self::assertResponseStatusCodeSame(422, $address);
        }
    }

    private function assertExplained(MailProblem $problem, string $answer): void
    {
        $this->get('/admin/mail');
        $this->submit('mail_check', []);
        self::assertResponseRedirects('/admin/mail');
        $page = $this->client->followRedirect();
        self::assertSame($this->title($problem), $page->filter('.notice h2')->text());
        self::assertStringContainsString($answer, $page->filter('.transcript')->first()->text(normalizeWhitespace: false));
        $this->assertNoPassword($page->html());
    }

    private function assertNoPassword(string $page): void
    {
        $name = 'posta@example.org';
        // Without the end of each, which depends on what stands before it.
        foreach ([self::PASSWORD_THERE, rawurlencode(self::PASSWORD_THERE), base64_encode(self::PASSWORD_THERE), substr(base64_encode($name."\0".$name."\0".self::PASSWORD_THERE), 0, 20)] as $secret) {
            self::assertStringNotContainsString($secret, $page);
        }
    }

    private function title(MailProblem $problem): string
    {
        return static::getContainer()->get('translator')->trans('mail_check.problem.'.$problem->value.'.title', locale: 'sl');
    }

    /** @param array<string, string> $answers */
    private function useServer(array $answers): void
    {
        $this->useSettings('smtp://posta%40example.org:'.rawurlencode(self::PASSWORD_THERE).'@127.0.0.1:'.$this->startServer($answers));
    }

    private function useSettings(string $dsn, string $from = 'CUG <cug@example.org>'): void
    {
        $this->restartWith(['MAILER_DSN' => $dsn, 'MAIL_FROM' => $from]);
        $this->signInToAdminView($this->again($this->admin));
    }

    /** @param array<string, string> $answers */
    private function startServer(array $answers, string $encryption = ''): int
    {
        $this->server = new Process([\PHP_BINARY, __DIR__.'/../Support/mail-server.php', json_encode($answers, \JSON_THROW_ON_ERROR | \JSON_FORCE_OBJECT), $encryption]);
        $this->server->start();
        $this->server->waitUntil(static fn (string $type, string $output): bool => str_contains($output, "\n"));

        return (int) $this->server->getOutput();
    }
}
