<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Drenso\OidcBundle\Model\OidcTokens;
use Drenso\OidcBundle\OidcClientInterface;
use Drenso\OidcBundle\OidcJwtHelper;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Lazy;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/** The conversation with the identity provider. */
#[Lazy]
class OidcIdentityReader
{
    public function __construct(
        // Lazy: the client can't be made while OIDC is not configured.
        #[Autowire(lazy: true)]
        private readonly OidcClientInterface $client,
        private readonly OidcSettings $settings,
    ) {
    }

    /** @param bool $stay whether to ask for what lets them stay signed in, see KeptSignIn */
    public function startSignIn(bool $stay = false): RedirectResponse
    {
        return $this->client->generateAuthorizationRedirect(scopes: $stay && $this->settings->remembers ? [...$this->settings->scopes, OidcSettings::STAYS] : $this->settings->scopes);
    }

    /** Asks about somebody again, with the token from their last sign-in. The answer is checked like the first one. */
    public function refresh(#[\SensitiveParameter] string $refreshToken): OidcIdentity
    {
        return $this->identity($this->client->refreshTokens($refreshToken));
    }

    /** Exchanges the code and validates the tokens, then reads who it is. */
    public function readCallback(Request $request): OidcIdentity
    {
        // Anybody can open this address with any text in it, so only what looks like an error code reaches the log.
        $error = $request->query->getString('error');
        if ('' !== $error) {
            throw new \UnexpectedValueException(\sprintf('The provider answered with the error "%s".', 1 === preg_match('/^[a-z_]{1,60}$/D', $error) ? $error : 'unknown'));
        }

        return $this->identity($this->client->authenticate($request));
    }

    private function identity(OidcTokens $tokens): OidcIdentity
    {
        $claims = OidcJwtHelper::parseToken($tokens->getIdToken())->claims()->all();

        // Providers may keep the ID token small and leave the rest to the userinfo endpoint.
        if (!isset($claims[$this->settings->groupClaim])) {
            $userInfo = $this->client->retrieveUserInfo($tokens);
            if ($userInfo->getSub() !== $claims['sub']) {
                throw new \UnexpectedValueException('The userinfo endpoint answered about somebody else.');
            }
            foreach ([$this->settings->groupClaim, 'name', 'preferred_username', 'email'] as $claim) {
                // Escaped, since some providers name claims like "https://example.org/groups".
                $claims[$claim] ??= $userInfo->getUserData(addcslashes($claim, '.['));
            }
        }

        $email = self::text($claims, 'email');
        $groups = $claims[$this->settings->groupClaim] ?? [];

        return new OidcIdentity(
            self::text($claims, 'iss'),
            self::text($claims, 'sub'),
            self::text($claims, 'name') ?: self::text($claims, 'preferred_username') ?: $email ?: self::text($claims, 'sub'),
            $email,
            array_values(array_filter(\is_array($groups) ? $groups : [$groups], is_string(...))),
            $tokens->getRefreshToken(),
        );
    }

    /** @param array<string, mixed> $claims */
    private static function text(array $claims, string $claim): string
    {
        $value = $claims[$claim] ?? '';

        return \is_string($value) ? trim($value) : '';
    }
}
