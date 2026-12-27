<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class LoginTest extends AppTestCase
{
    public function testSigningInAndOut(): void
    {
        $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->get('/contacts');
        $this->client->followRedirect();
        $this->signInWith('Nina@Example.org ', self::PASSWORD);
        self::assertResponseRedirects('http://localhost/contacts', 302, 'Back to the page they wanted.');

        $page = $this->get('/account');
        self::assertResponseIsSuccessful();
        $this->client->submit($page->filter('form[action="/logout"]')->form());
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testAWrongPasswordAndAnUnknownAddressLookTheSame(): void
    {
        $this->user('nina');
        $messages = [];
        foreach (['nina@example.org', 'nihce@example.org'] as $address) {
            $this->get('/login');
            $this->signInWith($address, 'napačno');
            $messages[] = $this->client->followRedirect()->filter('[role="alert"]')->text();
        }

        self::assertSame($messages[0], $messages[1]);
        self::assertNotSame('', $messages[0]);
    }

    public function testTooManyAttemptsAreStopped(): void
    {
        $this->user('nina');
        for ($attempt = 0; $attempt < 6; ++$attempt) {
            $this->get('/login');
            $this->signInWith('nina@example.org', 'napačno');
        }
        $this->get('/login');
        $this->signInWith('nina@example.org', self::PASSWORD);

        self::assertResponseRedirects('http://localhost/login', message: 'Even the right password has to wait.');
        self::assertStringContainsString('Preveč', $this->client->followRedirect()->filter('[role="alert"]')->text());
    }

    public function testADisabledAccountStaysOutAndIsPutOut(): void
    {
        $user = $this->user('nina');
        $this->signIn($user);
        $this->get('/');
        self::assertResponseIsSuccessful();

        $this->again($user)->setActive(false);
        $this->em()->flush();
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login', message: 'An open session ends too.');

        $this->get('/login');
        $this->signInWith('nina@example.org', self::PASSWORD);
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLocalLoginCanBeSwitchedOff(): void
    {
        $this->user('nina');
        $token = (string) $this->get('/login')->filter('form input[name="_csrf_token"]')->attr('value');
        $cookies = $this->client->getCookieJar()->all();

        $this->restartWith(['LOCAL_LOGIN_ENABLED' => 'false']);
        array_map($this->client->getCookieJar()->set(...), $cookies);
        self::assertCount(0, $this->get('/login')->filter('input[type="password"]'));

        // Hiding the form is not enough: a request sent anyway is refused.
        $this->client->request('POST', '/login', ['_username' => 'nina@example.org', '_password' => self::PASSWORD, '_csrf_token' => $token]);
        $this->client->followRedirect();
        self::assertRouteSame('app_login');
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login');
    }

    /** The way in when the identity provider is down. */
    public function testALoginLinkFromTheConsoleWorksOnce(): void
    {
        $user = $this->user('nina', password: false);
        $this->restartWith(['LOCAL_LOGIN_ENABLED' => 'false']);

        $command = new CommandTester(new Application(self::bootedKernel())->find('app:user:login-link'));
        self::assertSame(0, $command->execute(['email' => 'nina@example.org', '--make-admin' => true]));
        self::assertSame(1, preg_match('#https?://\S+#', $command->getDisplay(), $match));
        $link = (string) preg_replace('#^https?://[^/]+#', '', $match[0] ?? '');

        $this->get($link);
        self::assertResponseRedirects('http://localhost/');
        $this->signInToAdminView($this->again($user));
        $this->get('/admin/user');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->again($user)->isAdmin());

        $this->client->getCookieJar()->clear();
        $this->get($link);
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login', message: 'The link has been used.');
    }

    public function testChangingThePasswordEndsOtherSessions(): void
    {
        $user = $this->user('nina');
        $this->signIn($user);
        $other = $this->client->getCookieJar()->all();
        $this->client->getCookieJar()->clear();
        $this->signIn($user);

        $this->get('/account');
        $this->submit('change_password', ['current' => 'napačno', 'new' => ['first' => 'precej boljše geslo 73', 'second' => 'precej boljše geslo 73']]);
        self::assertResponseStatusCodeSame(422);
        $this->submit('change_password', ['current' => self::PASSWORD, 'new' => ['first' => 'kratko', 'second' => 'kratko']]);
        self::assertResponseStatusCodeSame(422);
        $this->submit('change_password', ['current' => self::PASSWORD, 'new' => ['first' => 'precej boljše geslo 73', 'second' => 'precej boljše geslo 73']]);
        self::assertResponseStatusCodeSame(303);
        $this->get('/account');
        self::assertResponseIsSuccessful();

        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $other);
        $this->get('/account');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testASessionEndsHoweverBusyItIs(): void
    {
        $this->restartWith(['SESSION_LIFETIME' => '1']);
        $this->signIn($this->user('nina'));
        $this->get('/');
        self::assertResponseIsSuccessful();
        sleep(2);
        $this->get('/');
        self::assertResponseRedirects('/login');
    }

    private function signInWith(string $address, string $password): void
    {
        $this->client->submit($this->client->getCrawler()->filter('form input[name="_password"]')->ancestors()->filter('form')->form(), ['_username' => $address, '_password' => $password]);
    }

    private static function bootedKernel(): \Symfony\Component\HttpKernel\KernelInterface
    {
        return self::$kernel ?? throw new \LogicException('There is no kernel.');
    }
}
