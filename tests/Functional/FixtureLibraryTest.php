<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Patch;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Tests\Support\FakeGdtfShare;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie;

final class FixtureLibraryTest extends AppTestCase
{
    private User $nina;
    private Patch $patch;

    protected function setUp(): void
    {
        parent::setUp();
        FakeGdtfShare::reset();
        $this->nina = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->patch = $this->patch($this->venue($this->nina, 'sever', true), $this->nina, 'sever', true);
        $this->signIn($this->nina);
    }

    public function testTheEditorOffersTheLibraryWithItsCredit(): void
    {
        $page = $this->get('/patches/'.$this->patch->getId().'/heads');

        self::assertSelectorTextContains('.library-credit', 'Powered by GDTF');
        self::assertSelectorExists('.library-credit img[alt="GDTF"]');
        self::assertSame('/fixtures/library', $page->filter('[data-controller~="library"]')->attr('data-library-url-value'));
        self::assertStringNotContainsString('library.', (string) $page->filter('[data-controller~="library"]')->attr('data-library-texts-value'));
    }

    public function testSigningInOpensIt(): void
    {
        $token = $this->token();
        self::assertSame(['open' => false, 'saved' => false, 'fixtures' => []], $this->ask('GET', '?q=wash'));

        $answer = $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => 'napačno'], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => 'GDTF Share tega uporabniškega imena ali gesla ne sprejme.'], $answer);
        self::assertSame(['open' => true], $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => FakeGdtfShare::PASSWORD], $token));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        self::assertNull($this->cookie(), 'Nothing is saved unless they ask for it.');
        self::assertSame(['open' => false], $this->ask('POST', '/close', token: $token));
    }

    /** The tests forget the list after each request, as if a day had passed. */
    public function testASavedSignInOpensItAgain(): void
    {
        $token = $this->token();
        $this->saveIt($token);
        $cookie = $this->cookie();
        self::assertNotNull($cookie);
        self::assertSame([true, 'strict', '/fixtures/library'], [$cookie->isHttpOnly(), $cookie->getSameSite(), $cookie->getPath()]);
        self::assertEqualsWithDelta(time() + 90 * 86400, (int) $cookie->getExpiresTime(), 3700);
        $inside = $cookie->getValue().base64_decode(strtr($cookie->getValue(), '-_', '+/'));
        foreach ([FakeGdtfShare::USER, FakeGdtfShare::PASSWORD, json_encode(FakeGdtfShare::PASSWORD), base64_encode(FakeGdtfShare::PASSWORD)] as $secret) {
            self::assertStringNotContainsString((string) $secret, $inside);
        }

        self::assertSame(['open' => false, 'saved' => true, 'fixtures' => []], $this->ask('GET', '?q=wash'));
        FakeGdtfShare::$asked = [];
        self::assertSame(['open' => true], $this->ask('POST', '', ['saved' => '1'], $token));
        self::assertSame(['POST login.php', 'GET getList.php'], FakeGdtfShare::$asked);
        self::assertNotSame($cookie->getValue(), $this->cookie()?->getValue(), 'It lasts from the last time.');
    }

    public function testItIsKeptWhenTheLibraryIsDownAndForgottenWhenRefused(): void
    {
        $token = $this->token();
        $this->saveIt($token);
        FakeGdtfShare::$isDown = true;
        self::assertSame(['message' => 'GDTF Share se ne odzove, kot bi se moral. Poskusi pozneje.'], $this->ask('POST', '', ['saved' => '1'], $token));
        self::assertNotNull($this->cookie());

        FakeGdtfShare::$isDown = false;
        FakeGdtfShare::$hasNewPassword = true;
        self::assertSame(['message' => 'GDTF Share tega uporabniškega imena ali gesla ne sprejme.'], $this->ask('POST', '', ['saved' => '1'], $token));
        self::assertNull($this->cookie());
    }

    public function testItIsForgottenOnSigningOut(): void
    {
        $token = $this->token();
        $this->saveIt($token);
        $this->ask('POST', '/close', token: $token);
        self::assertNull($this->cookie(), 'Out of the library.');

        $this->saveIt($token);
        $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => FakeGdtfShare::PASSWORD], $token);
        self::assertNull($this->cookie(), 'Signed in without the tick.');

        $this->saveIt($token);
        $this->client->submit($this->get('/account')->filter('form[action="/logout"]')->form());
        self::assertNull($this->cookie(), 'Out of the site.');
    }

    /** On a shared computer, or copied from another one. */
    public function testNobodyElseCanUseIt(): void
    {
        $this->saveIt($this->token());
        $cookie = $this->cookie();
        self::assertNotNull($cookie);
        $this->signIn($this->user('tine', ['sever' => CrewRole::Editor]));
        $this->client->getCookieJar()->set($cookie);
        FakeGdtfShare::$asked = [];

        self::assertFalse($this->ask('GET', '')['saved'] ?? null);
        self::assertSame(['message' => 'Shranjene prijave ni več mogoče prebrati. Prijavi se znova.'], $this->ask('POST', '', ['saved' => '1'], $this->token()));
        self::assertSame([], FakeGdtfShare::$asked);
        self::assertNull($this->cookie());
    }

    #[DataProvider('unreadable')]
    public function testAChangedCookieIsNotRead(string $value): void
    {
        $this->client->getCookieJar()->set(new Cookie('cug_gdtf', $value, path: '/fixtures/library'));
        self::assertSame(['open' => false, 'saved' => false, 'fixtures' => []], $this->ask('GET', ''));
    }

    /** @return iterable<string, array{string}> */
    public static function unreadable(): iterable
    {
        yield 'empty' => [''];
        yield 'not encoded' => ['š%$'];
        yield 'too short' => ['AAAA'];
        yield 'made up' => [str_repeat('A', 120)];
    }

    public function testItIsNotAskedWithoutTheToken(): void
    {
        $this->token();
        $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => FakeGdtfShare::PASSWORD]);
        self::assertFalse($this->client->getResponse()->isSuccessful());
        $this->ask('POST', '/close');
        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertSame([], FakeGdtfShare::$asked);
    }

    /** So that nobody tries out passwords from here. */
    public function testOnlySomeAttemptsAreLetThrough(): void
    {
        $token = $this->token();
        for ($i = 0; $i < 8; ++$i) {
            $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => 'napačno'], $token);
        }
        self::assertCount(8, FakeGdtfShare::$asked);
        self::assertSame(['message' => 'Preveč poskusov. Počakaj četrt ure.'], $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => FakeGdtfShare::PASSWORD], $token));
        self::assertCount(8, FakeGdtfShare::$asked);
    }

    public function testItCanBeTurnedOff(): void
    {
        $this->restartWith(['GDTF_SHARE_ENABLED' => 'false']);
        $this->signIn($this->again($this->nina));
        $this->get('/patches/'.$this->patch->getId().'/heads');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.library-credit');
        self::assertSelectorNotExists('[data-action="library#open"]');
        self::assertSelectorExists('input[type="file"][data-action="heads#openFile"]');
        $this->ask('GET', '?q=wash');
        self::assertResponseStatusCodeSame(404);
    }

    private function saveIt(string $token): void
    {
        self::assertSame(['open' => true], $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => FakeGdtfShare::PASSWORD, 'save' => '1'], $token));
    }

    private function cookie(): ?Cookie
    {
        return $this->client->getCookieJar()->get('cug_gdtf', '/fixtures/library');
    }

    private function token(): string
    {
        return (string) $this->get('/patches/'.$this->patch->getId().'/heads')->filter('[data-library-token-value]')->attr('data-library-token-value');
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<array-key, mixed>
     */
    private function ask(string $method, string $path, array $fields = [], ?string $token = null): array
    {
        $this->client->request($method, '/fixtures/library'.$path, $fields, server: null === $token ? [] : ['HTTP_X_TOKEN' => $token]);
        $answer = json_decode((string) $this->client->getInternalResponse()->getContent(), true);

        return \is_array($answer) ? $answer : [];
    }
}
