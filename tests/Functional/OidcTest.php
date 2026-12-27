<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use App\Enum\MembershipSource;
use App\Tests\Support\FakeIdentityProvider;
use PHPUnit\Framework\Attributes\DataProvider;

/** The whole way there and back, with a provider that signs real tokens. */
final class OidcTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->crew('sever');
        $this->crew('jug');
        $this->restartWith([
            'OIDC_ENABLED' => 'true',
            'OIDC_LABEL' => 'Authentik',
            'OIDC_ISSUER' => FakeIdentityProvider::ISSUER,
            'OIDC_CLIENT_ID' => FakeIdentityProvider::CLIENT_ID,
            'OIDC_CLIENT_SECRET' => 'test-only',
            'OIDC_ROLE_MAP' => 'skrbniki=admin,sever=editor@sever,gostje=viewer@jug,osebje=member',
        ]);
    }

    public function testGroupsGiveTheRightRoles(): void
    {
        $this->signInAtProvider(['groups' => ['sever', 'gostje', 'nekaj drugega']]);
        self::assertResponseRedirects('/');

        $user = $this->onlyUser();
        self::assertSame(['Živa Primer', 'ziva@example.org', false, null], [$user->getName(), $user->getEmail(), $user->isAdmin(), $user->getPassword()]);
        self::assertSame([FakeIdentityProvider::ISSUER, 'subject-1'], [$user->getOidcIssuer(), $user->getOidcSubject()]);
        self::assertSame(['jug' => CrewRole::Viewer, 'sever' => CrewRole::Editor], self::crews($user));

        $this->get('/venues/new');
        $this->submit('venue', ['name' => 'Dodano po enotni prijavi']);
        self::assertResponseStatusCodeSame(303);
        $this->get('/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRolesFollowTheGroupsAtEverySignIn(): void
    {
        $this->signInAtProvider(['groups' => ['skrbniki', 'sever']]);
        $user = $this->onlyUser();
        self::assertTrue($user->isAdmin());
        // A crew that an administrator gave by hand isn't the provider's to take away.
        $this->em()->persist(\App\Entity\CrewMembership::of($user, $this->crew('na-roko'), CrewRole::Editor));
        $this->em()->flush();

        $this->signInAtProvider(['groups' => ['gostje'], 'name' => 'Živa Nova', 'email' => 'nova@example.org']);
        $user = $this->onlyUser();
        self::assertFalse($user->isAdmin());
        self::assertSame(['Živa Nova', 'nova@example.org'], [$user->getName(), $user->getEmail()]);
        self::assertSame(['jug' => CrewRole::Viewer, 'na-roko' => CrewRole::Editor], self::crews($user));
        self::assertSame(MembershipSource::Oidc, $user->getMembershipIn($this->crew('jug'))?->getSource());
    }

    public function testNoMappedGroupMeansNoAccess(): void
    {
        $this->signInAtProvider(['groups' => ['nekaj drugega']]);

        self::assertResponseRedirects('/login');
        self::assertStringContainsString('dostopa', $this->client->followRedirect()->filter('[role="alert"]')->text());
        self::assertSame(0, $this->em()->getRepository(User::class)->count(), 'No account is made either.');
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testGroupsMayComeFromTheUserinfoEndpoint(): void
    {
        FakeIdentityProvider::$userInfo = ['sub' => 'subject-1', 'groups' => ['sever']];
        $this->signInAtProvider(['groups' => null]);
        self::assertSame(['sever' => CrewRole::Editor], self::crews($this->onlyUser()));

        FakeIdentityProvider::$userInfo = ['sub' => 'somebody-else', 'groups' => ['skrbniki']];
        $this->signInAtProvider(['groups' => null]);
        self::assertResponseRedirects('/login');
        self::assertFalse($this->onlyUser()->isAdmin());
    }

    public function testTheGroupClaimMayHaveAnyName(): void
    {
        $this->restartWith(['OIDC_GROUP_CLAIM' => 'https://example.org/groups[]']);
        FakeIdentityProvider::$userInfo = ['sub' => 'subject-1', 'https://example.org/groups[]' => 'sever'];
        $this->signInAtProvider([]);

        self::assertSame(['sever' => CrewRole::Editor], self::crews($this->onlyUser()));
    }

    /** @return iterable<string, array{array<string, mixed>, 1?: bool}> */
    public static function badTokens(): iterable
    {
        yield 'signed by somebody else' => [[], true];
        yield 'another issuer' => [['iss' => 'https://evil.example.org/']];
        yield 'for another client' => [['aud' => 'another-client']];
        yield 'for several clients without saying which' => [['aud' => [FakeIdentityProvider::CLIENT_ID, 'another-client']]];
        yield 'expired' => [['iat' => time() - 1000, 'exp' => time() - 500]];
        yield 'without an expiry' => [['exp' => null]];
        yield 'another nonce' => [['nonce' => 'replayed']];
        yield 'without a nonce' => [['nonce' => null]];
        yield 'without a subject' => [['sub' => null]];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('badTokens')]
    public function testABadTokenIsRefused(array $claims, bool $signWithOtherKey = false): void
    {
        FakeIdentityProvider::$signWithOtherKey = $signWithOtherKey;
        $this->signInAtProvider(['groups' => ['skrbniki']] + $claims);

        self::assertResponseRedirects('/login');
        self::assertSame(0, $this->em()->getRepository(User::class)->count());
        $this->get('/');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testStateAndCodeVerifierAreChecked(): void
    {
        $query = $this->startAtProvider();
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame('code', $query['response_type']);
        self::assertSame('http://localhost/login/oidc/callback', $query['redirect_uri']);
        self::assertNotSame('', $query['nonce']);

        $this->get('/login/oidc/callback?code=good-code&state=forged');
        self::assertResponseRedirects('/login');
        self::assertNotContains('https://auth.example.org/token', FakeIdentityProvider::$fetched);

        $query = $this->startAtProvider();
        FakeIdentityProvider::$codeChallenge = 'of another browser';
        $this->get('/login/oidc/callback?code=good-code&state='.$query['state']);
        self::assertResponseRedirects('/login');
        self::assertSame(0, $this->em()->getRepository(User::class)->count());
    }

    public function testADiscoveryDocumentOfAnotherIssuerIsRefused(): void
    {
        FakeIdentityProvider::$discovery = ['issuer' => 'https://evil.example.org/'];
        $this->get('/login/oidc');

        self::assertResponseRedirects('/login');
    }

    public function testTheProviderBeingDownLeavesLocalLogin(): void
    {
        $this->user('nina');
        FakeIdentityProvider::$down = true;
        $this->get('/login/oidc');
        self::assertResponseRedirects('/login');
        $page = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('input[type="password"]'));
    }

    /** Whoever controls an address at the provider must not get into a local account that way. */
    public function testTheSameEmailAddressDoesNotJoinAccounts(): void
    {
        $local = $this->user('ziva', ['sever' => CrewRole::Editor], admin: true);

        $this->signInAtProvider(['groups' => ['gostje']]);

        self::assertSame(2, $this->em()->getRepository(User::class)->count());
        self::assertFalse($this->again($local)->isLinkedToOidc());
        $this->get('/admin');
        self::assertResponseStatusCodeSame(403, 'Signed in as the new account.');
    }

    public function testASignedInUserLinksTheirAccount(): void
    {
        $local = $this->user('ziva', ['sever' => CrewRole::Editor]);
        $this->signIn($local);

        $this->get('/account/oidc/link?token=forged');
        self::assertResponseStatusCodeSame(403);

        $link = $this->get('/account')->filter('a[href*="/account/oidc/link"]')->attr('href');
        $this->backFromProvider($this->startAtProvider((string) $link), ['groups' => ['gostje']]);
        self::assertResponseRedirects('/account');
        self::assertTrue($this->again($local)->isLinkedToOidc());

        // From now on, the provider leads to the same account.
        $this->client->getCookieJar()->clear();
        $this->signInAtProvider(['groups' => ['gostje'], 'name' => 'Spremenjeno pri ponudniku']);
        $user = $this->onlyUser();
        self::assertSame('Ziva', $user->getName(), 'With a local password, the name is theirs.');
        self::assertSame(['jug' => CrewRole::Viewer, 'sever' => CrewRole::Editor], self::crews($user));
    }

    public function testAnIdentityBelongsToOneAccount(): void
    {
        $this->signInAtProvider(['groups' => ['gostje']]);
        $this->client->getCookieJar()->clear();
        $local = $this->user('nina');
        $this->signIn($local);

        $link = $this->get('/account')->filter('a[href*="/account/oidc/link"]')->attr('href');
        $this->backFromProvider($this->startAtProvider((string) $link), ['groups' => ['gostje']]);

        self::assertFalse($this->again($local)->isLinkedToOidc());
    }

    public function testSwitchedOffMeansNotThere(): void
    {
        $this->restartWith(['OIDC_ENABLED' => 'false']);
        self::assertCount(0, $this->get('/login')->filter('a[href="/login/oidc"]'));
        $this->get('/login/oidc');
        self::assertResponseStatusCodeSame(404);
    }

    /** @param array<string, mixed> $claims */
    private function signInAtProvider(array $claims): void
    {
        $this->client->getCookieJar()->clear();
        $this->backFromProvider($this->startAtProvider(), $claims);
    }

    /** @return array<string, string> what the browser takes to the provider */
    private function startAtProvider(string $path = '/login/oidc'): array
    {
        $this->get($path);
        $target = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://auth.example.org/authorize?', $target);
        parse_str((string) parse_url($target, \PHP_URL_QUERY), $query);
        $query = array_map(static fn (mixed $value): string => \is_string($value) ? $value : '', $query);
        FakeIdentityProvider::$nonce = $query['nonce'];
        FakeIdentityProvider::$codeChallenge = $query['code_challenge'];

        return array_combine(array_map(strval(...), array_keys($query)), $query);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed>  $claims
     */
    private function backFromProvider(array $query, array $claims): void
    {
        FakeIdentityProvider::$claims = $claims;
        $this->get('/login/oidc/callback?code=good-code&state='.rawurlencode($query['state']));
    }

    private function onlyUser(): User
    {
        $this->em()->clear();
        $users = $this->em()->getRepository(User::class)->findAll();
        self::assertCount(1, $users);

        return $users[0];
    }

    /** @return array<string, CrewRole> */
    private static function crews(User $user): array
    {
        $crews = [];
        foreach ($user->getMemberships() as $membership) {
            $crews[$membership->getCrew()->getSlug()] = $membership->getRole();
        }
        ksort($crews);

        return $crews;
    }
}
