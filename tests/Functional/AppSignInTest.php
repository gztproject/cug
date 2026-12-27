<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use PHPUnit\Framework\Attributes\TestWith;

/** How a phone gets in, stays in and is put out again. */
final class AppSignInTest extends AppTestCase
{
    use AppClientTrait;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
    }

    public function testAPhoneSignsInThroughTheBrowser(): void
    {
        $this->get($this->authorizePath(['state' => 'stanje-1']));
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->client->submitForm('Prijava', ['_username' => 'nina@example.org', '_password' => self::PASSWORD]);
        $page = $this->client->followRedirect();

        self::assertSelectorTextSame('h1', 'Naj Unbound 512 dostopa do CUG?');
        self::assertSelectorTextContains('main', 'Nina, nina@example.org');
        self::assertCount(2, $page->filter('main li'));
        self::assertStringContainsString("form-action 'self' si.gzt.unbound512:;", $this->client->getResponse()->headers->get('Content-Security-Policy').';');

        $this->client->submitForm('Dovoli');
        $target = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('si.gzt.unbound512:/oauth/callback?', $target);
        parse_str((string) parse_url($target, \PHP_URL_QUERY), $answer);
        self::assertSame('stanje-1', $answer['state'] ?? null);
        self::assertIsString($answer['code'] ?? null);

        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $answer['code'], 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER, 'device_name' => " Telefon\n na odru "]);
        self::assertResponseIsSuccessful();
        self::assertSame('Bearer', $tokens['token_type']);
        self::assertEqualsWithDelta(900, $tokens['expires_in'], 2);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        // The code works once.
        $this->token(['grant_type' => 'authorization_code', 'code' => $answer['code'], 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER]);
        self::assertResponseStatusCodeSame(400);

        $this->get('/account');
        self::assertSelectorTextContains('#devices .row-title', 'Telefon na odru');
        self::assertSelectorTextContains('#devices .row-detail', 'Unbound 512, povezano');

        // The database alone gets nobody in.
        $kept = implode(' ', $this->column('SELECT identifier FROM oauth2_refresh_token UNION SELECT identifier FROM oauth2_access_token UNION SELECT identifier FROM oauth2_authorization_code'));
        foreach ([$tokens['refresh_token'], $tokens['access_token'], $answer['code']] as $secret) {
            self::assertStringNotContainsString((string) $secret, $kept);
        }
    }

    public function testRefusingSendsThePhoneBackWithNothing(): void
    {
        $this->signIn($this->editor);
        $this->get($this->authorizePath(['state' => 'x']));
        $this->client->submitForm('Zavrni');
        $target = (string) $this->client->getResponse()->headers->get('Location');

        self::assertStringStartsWith('si.gzt.unbound512:/oauth/callback?', $target);
        self::assertStringContainsString('error=access_denied', $target);
        self::assertStringNotContainsString('code=', $target);
        self::assertSame(0, $this->rows('connected_device'));
    }

    /** A page elsewhere could send the form in the user's name. */
    public function testAnAnswerWithoutTheTokenOfThePageIsAskedAgain(): void
    {
        $this->signIn($this->editor);
        $this->client->request('POST', $this->authorizePath(), ['decision' => 'allow', '_token' => 'izmišljen']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Naj Unbound 512');
        self::assertSame(0, $this->rows('oauth2_authorization_code'));
    }

    /** @param array<string, ?string> $changes */
    #[TestWith([['redirect_uri' => 'https://drugje.example.org/oauth/callback']])]
    #[TestWith([['redirect_uri' => 'si.gzt.unbound512:/oauth/callback/']])]
    #[TestWith([['redirect_uri' => 'si.gzt.unbound512:/oauth/callback?x=1']])]
    #[TestWith([['redirect_uri' => 'si.gzt.unbound512://oauth/callback']])]
    #[TestWith([['client_id' => 'druga-aplikacija']])]
    #[TestWith([['response_type' => 'token']])]
    #[TestWith([['code_challenge' => null]])]
    #[TestWith([['code_challenge_method' => 'plain']])]
    public function testAWrongRequestEndsOnAPageAndNotAtTheApp(array $changes): void
    {
        $this->signIn($this->editor);
        $this->get($this->authorizePath($changes));

        self::assertTrue($this->client->getResponse()->isClientError());
        self::assertSelectorTextSame('h1', 'Prijava aplikacije ni uspela');
        self::assertSelectorNotExists('main form');
    }

    #[TestWith(['authorization_code'])]
    #[TestWith(['password'])]
    #[TestWith(['client_credentials'])]
    public function testNoOtherWayToAToken(string $grant): void
    {
        $code = $this->code($this->editor);
        // Whoever catches the code on its way to the app doesn't know the verifier.
        $this->token(['grant_type' => $grant, 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => str_repeat('x', 43), 'username' => 'nina@example.org', 'password' => self::PASSWORD]);

        self::assertTrue($this->client->getResponse()->isClientError());
        self::assertSame(0, $this->rows('device_token'));
    }

    public function testRenewingKeepsThePhoneAndReplacesItsTokens(): void
    {
        $first = $this->connect($this->editor);
        $second = $this->renew($first);
        self::assertResponseIsSuccessful();
        self::assertNotSame($first['refresh_token'], $second['refresh_token']);

        self::assertSame(401, $this->api($first, '/me'));
        self::assertSame(200, $this->api($second, '/me'));
        self::assertSame(1, $this->rows('connected_device'));
    }

    /** The answer got lost on the way, and the phone was out of reach for hours after that. */
    public function testAPhoneThatNeverGotItsNewTokenMayUseTheOldOneAgain(): void
    {
        $first = $this->connect($this->editor);
        $this->renew($first);
        $this->pass('3 hours');

        $third = $this->renew($first);
        self::assertResponseIsSuccessful();
        self::assertSame(200, $this->api($third, '/me'));
        self::assertSame(1, $this->rows('connected_device'));
    }

    public function testACopiedTokenPutsThePhoneOut(): void
    {
        $first = $this->connect($this->editor);
        $second = $this->renew($first);
        self::assertSame(200, $this->api($second, '/me'));

        // Twice at the same moment is only a clumsy app.
        $this->renew($first);
        self::assertResponseIsSuccessful();

        $this->pass('2 minutes');
        $this->renew($first);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->rows('connected_device'));
        self::assertSame(401, $this->api($second, '/me'));
        $this->renew($second);
        self::assertResponseStatusCodeSame(400);
    }

    /** Somebody else has the token that never arrived. Whoever comes second shows it. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testALostTokenThatTurnsUpPutsThePhoneOut(bool $phoneFirst): void
    {
        $first = $this->connect($this->editor);
        $lost = $this->renew($first);
        $this->pass('3 hours');
        $own = $this->renew($first);
        self::assertResponseIsSuccessful();

        [$one, $other] = $phoneFirst ? [$own, $lost] : [$lost, $own];
        $one = $this->renew($one);
        self::assertResponseIsSuccessful();
        self::assertSame(200, $this->api($one, '/me'));

        $this->renew($other);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->rows('connected_device'));
        self::assertSame(401, $this->api($one, '/me'));
    }

    public function testAPhoneSignsInAgainAfterNinetyDays(): void
    {
        $tokens = $this->connect($this->editor);
        $this->pass('89 days');
        $tokens = $this->renew($tokens);
        self::assertResponseIsSuccessful();
        $this->pass('2 days');
        $this->renew($tokens);
        self::assertResponseStatusCodeSame(400);

        $this->signIn($this->editor);
        $this->get('/account');
        self::assertSelectorTextContains('#devices', 'Ni povezanih naprav.');
    }

    public function testDisconnectingWorksAtOnceAndOnlyForOnesOwn(): void
    {
        $mine = $this->connect($this->editor);
        $other = $this->connect($this->editor);
        [$id] = $this->column('SELECT id FROM connected_device ORDER BY id LIMIT 1');
        $this->signIn($this->user('tine', ['sever' => CrewRole::Editor]));
        $venue = $this->venue($this->again($this->editor), 'sever', true);
        $this->client->request('POST', '/account/devices/'.$id.'/disconnect', ['_token' => $this->actionToken($venue)]);
        self::assertResponseStatusCodeSame(404);

        $this->signIn($this->editor);
        $this->client->request('POST', '/account/devices/'.$id.'/disconnect', ['_token' => 'izmišljen']);
        self::assertSame(2, $this->rows('connected_device'));
        $this->client->request('POST', '/account/devices/'.$id.'/disconnect', ['_token' => $this->actionToken($venue)]);
        self::assertResponseRedirects('/account#devices');

        self::assertSame(401, $this->api($mine, '/me'));
        self::assertSame(200, $this->api($other, '/me'));
        $this->renew($mine);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(1, $this->rows('oauth2_refresh_token'));
    }

    public function testANewPasswordPutsAllPhonesOut(): void
    {
        $tokens = $this->connect($this->editor);
        $this->signIn($this->editor);
        $this->get('/account');
        $this->submit('change_password', ['current' => self::PASSWORD, 'new' => ['first' => 'povsem drugo geslo', 'second' => 'povsem drugo geslo']]);
        self::assertResponseRedirects('/account');
        self::assertSame(401, $this->api($tokens, '/me'));

        $admin = $this->user('alma', admin: true);
        $tokens = $this->connect($this->again($this->editor));
        $this->signInToAdminView($admin);
        $this->get('/admin/user/'.$this->editor->getId().'/edit');
        $this->submit('User', ['name' => 'Nina Nova']);
        self::assertSame(200, $this->api($tokens, '/me'), 'Another change leaves the phone alone.');
        $this->signInToAdminView($admin);
        $this->get('/admin/user/'.$this->editor->getId().'/edit');
        $this->submit('User', ['newPassword' => 'spet čisto drugo geslo']);
        self::assertSame(401, $this->api($tokens, '/me'));
    }

    public function testADisabledUserIsOutOnThePhoneToo(): void
    {
        $tokens = $this->connect($this->editor);
        $this->again($this->editor)->setActive(false);
        $this->em()->flush();

        self::assertSame(401, $this->api($tokens, '/me'));
        $this->renew($tokens);
        self::assertResponseStatusCodeSame(400);
    }

    public function testAppsOnlyConnectOverHttps(): void
    {
        $tokens = $this->connect($this->editor);
        foreach (['/.well-known/cug', '/api/v1/me', '/oauth/authorize'] as $path) {
            $this->client->request('GET', 'http://cug.example.org'.$path, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token']]);
            self::assertResponseStatusCodeSame(403, $path);
            self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        }
        $this->client->request('GET', 'https://cug.example.org/api/v1/me', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token']]);
        self::assertResponseIsSuccessful();
        // The pages themselves are left to the operator's proxy.
        $this->client->request('GET', 'http://cug.example.org/login');
        self::assertResponseIsSuccessful();
    }
}
