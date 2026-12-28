<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Patch;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Tests\Support\FakeGdtfShare;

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
        self::assertSame(['open' => false, 'fixtures' => []], $this->ask('GET', '?q=wash'));

        $answer = $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => 'napačno'], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => 'GDTF Share tega uporabniškega imena ali gesla ne sprejme.'], $answer);
        self::assertSame(['open' => true], $this->ask('POST', '', ['user' => FakeGdtfShare::USER, 'password' => FakeGdtfShare::PASSWORD], $token));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        self::assertSame(['open' => false], $this->ask('POST', '/close', token: $token));
        self::assertSame(['open' => false, 'fixtures' => []], $this->ask('GET', '?q=wash'));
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
