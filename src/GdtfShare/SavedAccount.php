<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\GdtfShare;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Somebody's name and password for GDTF Share, encrypted in a cookie of their own browser.
 *
 * The key is made from APP_SECRET and never leaves the server, and the cookie is stored nowhere
 * here. So neither the browser, the database nor a backup is enough to read the password. It is
 * tied to the user: on a shared computer it is of no use to the next one.
 */
final readonly class SavedAccount
{
    /** Also in config/packages/security.yaml, which removes it when they sign out. */
    public const string COOKIE = 'cug_gdtf';
    public const string PATH = '/fixtures/library';
    private const string LASTS = '+90 days';

    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /** @return array{string, string}|null name and password; null when there are none, or they can't be read */
    public function read(Request $request, User $user): ?array
    {
        $sealed = base64_decode(strtr($request->cookies->getString(self::COOKIE), '-_', '+/'), true);
        if (false === $sealed || \strlen($sealed) <= \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            return null;
        }
        $nonce = substr($sealed, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $opened = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($sealed, \strlen($nonce)), $user->getId()->toBinary(), $nonce, $this->key());
        $account = false === $opened ? null : json_decode($opened, true);

        return \is_array($account) && \is_string($account[0] ?? null) && \is_string($account[1] ?? null) ? [$account[0], $account[1]] : null;
    }

    public function save(Request $request, User $user, string $name, #[\SensitiveParameter] string $password): Cookie
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(json_encode([$name, $password], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE), $user->getId()->toBinary(), $nonce, $this->key());

        return Cookie::create(self::COOKIE, rtrim(strtr(base64_encode($nonce.$sealed), '+/', '-_'), '='), new \DateTimeImmutable(self::LASTS), self::PATH, secure: $request->isSecure(), httpOnly: true, sameSite: Cookie::SAMESITE_STRICT);
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->secret, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'cug: account at GDTF Share');
    }
}
