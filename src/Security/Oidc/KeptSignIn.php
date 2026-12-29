<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * What lets somebody stay signed in through the identity provider: its refresh token, encrypted in a cookie of
 * their own browser.
 *
 * The key is made from APP_SECRET and never leaves the server, and the token is stored nowhere here. So neither
 * the browser, the database nor a backup is enough to use it. It is worth nothing by itself either: every time
 * it is used the provider is asked whether this person may still come in, and with which groups.
 */
final readonly class KeptSignIn
{
    /** Also in config/packages/security.yaml, which removes it when they sign out. */
    public const string COOKIE = 'cug_sso';
    /** On a request: the cookie that its answer has to set. An empty one takes it away. */
    public const string ATTRIBUTE = '_cug_sso';
    /** As long as the cookie of a local account, config/packages/security.yaml. */
    private const int LASTS = 2592000;
    /** A cookie may be 4096 bytes with its name. Providers that send a token as long as a letter are left out. */
    private const int LONGEST = 2000;
    private const string PURPOSE = 'cug: sign-in kept with the identity provider';

    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
        private ClockInterface $clock,
    ) {
    }

    /** @return array{user: string, token: string}|null whose it is and the refresh token; null when there is none, it is too old, or it can't be read */
    public function read(Request $request): ?array
    {
        $sealed = base64_decode(strtr($request->cookies->getString(self::COOKIE), '-_', '+/'), true);
        if (false === $sealed || \strlen($sealed) <= \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            return null;
        }
        $nonce = substr($sealed, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $opened = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($sealed, \strlen($nonce)), self::PURPOSE, $nonce, $this->key());
        $kept = false === $opened ? null : json_decode($opened, true);
        if (!\is_array($kept) || !\is_string($kept[0] ?? null) || !\is_string($kept[1] ?? null) || !\is_int($kept[2] ?? null) || $kept[2] < $this->clock->now()->getTimestamp()) {
            return null;
        }

        return ['user' => $kept[0], 'token' => $kept[1]];
    }

    /** @return ?Cookie null when the token is one that no cookie can hold */
    public function seal(Request $request, User $user, #[\SensitiveParameter] string $refreshToken): ?Cookie
    {
        if ('' === $refreshToken || \strlen($refreshToken) > self::LONGEST) {
            return null;
        }
        $until = $this->clock->now()->getTimestamp() + self::LASTS;
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(json_encode([$user->getId()->toRfc4122(), $refreshToken, $until], \JSON_THROW_ON_ERROR), self::PURPOSE, $nonce, $this->key());

        return $this->cookie($request, rtrim(strtr(base64_encode($nonce.$sealed), '+/', '-_'), '='));
    }

    /**
     * Lax and not strict: somebody who follows a link from a letter has to arrive signed in.
     *
     * @param string $value as seal() made it; empty takes the cookie away
     */
    public function cookie(Request $request, string $value): Cookie
    {
        return Cookie::create(self::COOKIE, $value, '' === $value ? 1 : $this->clock->now()->getTimestamp() + self::LASTS, '/', secure: $request->isSecure(), httpOnly: true, sameSite: Cookie::SAMESITE_LAX);
    }

    /** The answer to this request sets the cookie, see KeptSignInListener. */
    public function keep(Request $request, Cookie $cookie): void
    {
        $request->attributes->set(self::ATTRIBUTE, $cookie);
    }

    public function forget(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, $this->cookie($request, ''));
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->secret, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, self::PURPOSE);
    }
}
