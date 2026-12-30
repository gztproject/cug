<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\FakeIdentityProvider;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Staying signed in through the identity provider: it is asked again whenever a session is over, and what it
 * says then counts.
 */
final class StaySignedInTest extends AppTestCase
{
    use ClockSensitiveTrait;
    use ProviderSignInTrait;

    private const array PROVIDER = [
        'OIDC_ENABLED' => 'true',
        'OIDC_LABEL' => 'Authentik',
        'OIDC_ISSUER' => FakeIdentityProvider::ISSUER,
        'OIDC_CLIENT_ID' => FakeIdentityProvider::CLIENT_ID,
        'OIDC_CLIENT_SECRET' => 'test-only',
        'OIDC_ROLE_MAP' => 'skrbniki=admin,sever=editor@sever,gostje=viewer@jug',
    ];
    private const string ASKED_FOR = 'openid profile email offline_access';

    protected function setUp(): void
    {
        parent::setUp();
        $this->crew('sever');
        $this->crew('jug');
        $this->restartWith([...self::PROVIDER, 'OIDC_SCOPES' => self::ASKED_FOR]);
    }

    /** The provider has to be set up for it, so nothing is asked of it that it wasn't asked before. */
    public function testOnlyWhereTheSettingsNameTheScope(): void
    {
        $page = $this->get('/login');
        self::assertCount(1, $page->filter('.stay input[type="checkbox"]'));
        self::assertCount(1, $page->filter('.stay a.stay-no[href="/login/oidc"][data-turbo="false"]'));
        self::assertCount(1, $page->filter('.stay a.stay-yes[href="/login/oidc?stay=1"][data-turbo="false"]'));
        // The site lets a form lead only back to itself, and Chrome also checks where the answer to a form leads.
        self::assertCount(0, $page->filter('form[action^="/login/oidc"]'), 'As a form the button does nothing in Chrome.');
        self::assertSame('openid profile email', $this->startAtProvider()['scope'], 'Without the tick it is a sign-in like before.');
        self::assertSame(self::ASKED_FOR, $this->startAtProvider('/login/oidc?stay=1')['scope']);

        $this->restartWith([...self::PROVIDER, 'OIDC_SCOPES' => 'openid profile email']);
        self::assertCount(0, $this->get('/login')->filter('.stay'));
        self::assertCount(1, $this->client->getCrawler()->filter('a[href="/login/oidc"]'));
        self::assertSame('openid profile email', $this->startAtProvider('/login/oidc?stay=1')['scope']);
        // Also if the provider hands out a refresh token unasked.
        FakeIdentityProvider::$scope = self::ASKED_FOR;
        $this->backFromProvider($this->startAtProvider('/login/oidc?stay=1'), ['groups' => ['sever']]);
        self::assertResponseRedirects('/');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));
    }

    public function testWhoeverAsksComesBackWithoutSigningIn(): void
    {
        $this->signInAtProvider(['groups' => ['sever']], '/login/oidc?stay=1');
        self::assertResponseRedirects('/');
        $kept = $this->kept();
        self::assertTrue($kept->isHttpOnly());
        self::assertSame('lax', $kept->getSameSite());
        self::assertEqualsWithDelta(time() + 30 * 86400, (int) $kept->getExpiresTime(), 60);
        self::assertStringNotContainsString((string) FakeIdentityProvider::$refreshToken, $kept->getValue().base64_decode(strtr($kept->getValue(), '-_', '+/'), true), 'Nobody can read it there.');

        $this->get('/account');
        self::assertSame(0, FakeIdentityProvider::$renewed, 'Nobody is asked while the session lasts.');
        $this->comeBack();
        self::assertResponseIsSuccessful();
        self::assertSame(1, FakeIdentityProvider::$renewed);
        self::assertNotSame($kept->getValue(), $this->kept()->getValue(), 'The provider gave a new token and took the old one back.');
        $this->get('/contacts');
        self::assertResponseIsSuccessful();
        self::assertSame(1, FakeIdentityProvider::$renewed, 'And there is a session again.');

        // Whoever doesn't ask is signed in for as long as the session lasts, as before. That also ends what was asked earlier.
        $this->backFromProvider($this->startAtProvider(), ['groups' => ['sever']]);
        self::assertResponseRedirects('/');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));
        $this->comeBack();
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testWhatTheProviderSaysThenCounts(): void
    {
        $this->signInAtProvider(['groups' => ['skrbniki', 'sever']], '/login/oidc?stay=1');
        self::assertTrue($this->onlyUser()->isAdmin());

        FakeIdentityProvider::$claims = ['groups' => ['gostje'], 'name' => 'Živa Nova'];
        $this->comeBack();
        self::assertResponseIsSuccessful();
        $user = $this->onlyUser();
        self::assertSame([false, 'Živa Nova', ['jug']], [$user->isAdmin(), $user->getName(), array_map(static fn ($crew): string => $crew->getSlug(), $user->getCrews())]);

        FakeIdentityProvider::$claims = ['groups' => ['nekaj drugega']];
        $this->comeBack();
        self::assertResponseRedirects('http://localhost/login', message: 'No group gives access any more.');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'), 'And the cookie is of no use, so it goes.');
        $asked = FakeIdentityProvider::$renewed;
        $this->get('/account');
        self::assertResponseRedirects('http://localhost/login');
        self::assertSame($asked, FakeIdentityProvider::$renewed);
    }

    /** The session is new after SESSION_LIFETIME, and nobody notices, not even while they save a form. */
    public function testALongVisitGoesOn(): void
    {
        $this->signInAtProvider(['groups' => ['skrbniki', 'sever']], '/login/oidc?stay=1');
        $this->get('/account');
        $this->client->submit($this->client->getCrawler()->filter('#admin-view form')->form());
        $this->get('/contacts/new');

        $session = $this->client->getCookieJar()->get('MOCKSESSID')?->getValue();
        $this->later('+13 hours');
        FakeIdentityProvider::$claims = ['groups' => ['sever']];
        $this->submit('contact', ['name' => 'Izmišljena Oseba']);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(1, $this->rows('contact'));
        self::assertSame(1, FakeIdentityProvider::$renewed);
        self::assertFalse($this->onlyUser()->isAdmin(), 'The groups were read again.');
        self::assertNotSame($session, $this->client->getCookieJar()->get('MOCKSESSID')?->getValue(), 'The session is new, and counts its 12 hours from now.');
        $this->get('/account');
        self::assertResponseIsSuccessful('Somebody who is no administrator any more is still the same person.');
        self::assertCount(0, $this->client->getCrawler()->filter('#admin-view'));

        $this->later('+26 hours');
        FakeIdentityProvider::$claims = ['groups' => []];
        $this->get('/account');
        self::assertResponseRedirects('/login', message: 'Taken out of the group, and out at the end of the session.');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));
    }

    /** It couldn't sign them in again either, and a crew shouldn't be put out in the middle of a performance. */
    public function testAProviderThatDoesNotAnswerPutsNobodyOutForADay(): void
    {
        $this->signInAtProvider(['groups' => ['sever']], '/login/oidc?stay=1');
        $this->later('+13 hours');
        FakeIdentityProvider::$down = true;
        $this->get('/account');
        self::assertResponseIsSuccessful();
        $asked = \count(FakeIdentityProvider::$fetched);
        $this->get('/contacts');
        self::assertResponseIsSuccessful();
        self::assertCount($asked, FakeIdentityProvider::$fetched, 'It isn\'t asked with every click.');

        // An answer that isn't one is no answer.
        $this->later('+13 hours 6 minutes');
        FakeIdentityProvider::$down = false;
        FakeIdentityProvider::$garbled = true;
        $this->get('/account');
        self::assertResponseIsSuccessful();

        $this->later('+13 hours 12 minutes');
        FakeIdentityProvider::$garbled = false;
        $this->get('/account');
        self::assertResponseIsSuccessful();
        self::assertSame(1, FakeIdentityProvider::$renewed, 'Asked again a few minutes later, and now it knows.');

        // After a day without an answer they are out, and in again as soon as there is one.
        $this->later('+26 hours');
        FakeIdentityProvider::$down = true;
        $this->get('/account');
        self::assertResponseIsSuccessful();
        $this->later('+51 hours');
        $this->get('/account');
        self::assertResponseRedirects('/login');
        self::assertNotNull($this->client->getCookieJar()->get('cug_sso'), 'Nothing is known against them, so it is kept.');

        $this->comeBack();
        self::assertResponseRedirects('http://localhost/login', message: 'Without a session nobody comes in unasked.');
        self::assertSame(['Ponudnik prijave trenutno ni dosegljiv.'], $this->client->followRedirect()->filter('[role="alert"]')->each(static fn ($alert): string => $alert->text()));
        FakeIdentityProvider::$down = false;
        $this->get('/account');
        self::assertResponseIsSuccessful();
        self::assertSame(2, FakeIdentityProvider::$renewed);
    }

    /** A page asks for several things at once, and all of them still carry the token that the first one used up. */
    public function testTheOtherRequestsOfAPageComeInToo(): void
    {
        $this->signInAtProvider(['groups' => ['sever']], '/login/oidc?stay=1');
        $first = $this->kept();
        $this->comeBack();
        self::assertResponseIsSuccessful();
        $second = $this->kept();

        $this->comeBack($first);
        self::assertResponseIsSuccessful();
        self::assertSame(1, FakeIdentityProvider::$renewed, 'It got the answer of the first.');
        self::assertSame($second->getValue(), $this->kept()->getValue(), 'And the same cookie, whichever answer comes last.');

        // A minute later an old token is what the provider says it is: used.
        static::getContainer()->get('cache.kept_sign_in')->clear();
        $this->comeBack($first);
        self::assertResponseRedirects('http://localhost/login');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));
    }

    public function testSigningOutEndsIt(): void
    {
        $this->signInAtProvider(['groups' => ['sever']], '/login/oidc?stay=1');
        $kept = $this->kept();
        $this->client->submit($this->get('/account')->filter('form[action="/logout"]')->form());
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));
        $this->get('/account');
        self::assertResponseRedirects('http://localhost/login');
        self::assertSame(0, FakeIdentityProvider::$renewed);
        self::assertNotSame('', $kept->getValue());
    }

    /** What the cookie says is only ever a reason to ask. */
    public function testACookieIsWorthNothingByItself(): void
    {
        $this->signInAtProvider(['groups' => ['sever']], '/login/oidc?stay=1');
        $kept = $this->kept();

        $this->comeBack(new Cookie('cug_sso', substr($kept->getValue(), 0, -6).'AAAAAA', domain: 'localhost'));
        self::assertResponseRedirects('http://localhost/login', message: 'Changed, so it can\'t be read.');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));

        // Older than its 30 days, whatever the browser thinks.
        $this->later('+31 days');
        $this->comeBack($kept);
        self::assertResponseRedirects('http://localhost/login');
        $this->later('now');

        // Whoever opens the sign-in page with a good one is let straight in.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($kept);
        $this->get('/login');
        self::assertResponseRedirects('/');
        self::assertSame(1, FakeIdentityProvider::$renewed);

        // The account is disabled here: the provider may say what it likes.
        $this->onlyUser()->setActive(false);
        $this->em()->flush();
        $this->comeBack();
        self::assertResponseRedirects('http://localhost/login');
        self::assertNull($this->client->getCookieJar()->get('cug_sso'));
    }

    public function testAnAccountThatIsNoLongerTheProvidersIsNotAskedAbout(): void
    {
        $this->signInAtProvider(['groups' => ['sever']], '/login/oidc?stay=1');
        $kept = $this->kept();
        $user = $this->onlyUser();
        $user->setPasswordHash('x')->unlinkOidc();
        $this->em()->flush();

        $this->comeBack($kept);
        self::assertResponseRedirects('http://localhost/login');
        self::assertSame(0, FakeIdentityProvider::$renewed);
        self::assertSame(1, $this->em()->getRepository(User::class)->count(), 'And no second account is made for them.');
    }

    /** From now, and not from the time that an earlier call set. */
    private function later(string $by): void
    {
        static::mockTime(new \DateTimeImmutable($by));
    }

    private function kept(): Cookie
    {
        return $this->client->getCookieJar()->get('cug_sso') ?? self::fail('Nothing is kept.');
    }

    /** As after the browser was closed: only what was meant to last is still there. */
    private function comeBack(?Cookie $kept = null): void
    {
        $kept ??= $this->client->getCookieJar()->get('cug_sso');
        $this->client->getCookieJar()->clear();
        if (null !== $kept) {
            $this->client->getCookieJar()->set($kept);
        }
        $this->get('/account');
    }

    private function onlyUser(): User
    {
        $this->em()->clear();
        $users = $this->em()->getRepository(User::class)->findAll();
        self::assertCount(1, $users);

        return $users[0];
    }
}
