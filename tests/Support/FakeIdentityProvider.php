<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Drenso\OidcBundle\OidcUrlFetcher;
use Symfony\Component\Clock\Clock;

/**
 * An OpenID Connect provider inside the test process. It replaces only the HTTP client of the
 * OIDC bundle, so all of the bundle's own checks run on tokens that are really signed.
 *
 * The state is static because the test client starts a new kernel for every request.
 */
final class FakeIdentityProvider extends OidcUrlFetcher
{
    public const string ISSUER = 'https://auth.example.org/application/o/cug/';
    public const string CLIENT_ID = 'cug-test';

    /** @var array<string, mixed> replaces claims in the ID token; null leaves a claim out */
    public static array $claims = [];
    /** @var array<string, mixed> what the userinfo endpoint says */
    public static array $userInfo = [];
    /** @var array<string, mixed> replaces entries of the discovery document */
    public static array $discovery = [];
    public static bool $signWithOtherKey = false;
    public static bool $down = false;
    /** Whether it gives refresh tokens to whoever asks for the scope. */
    public static bool $staysSignedIn = true;
    /** The scopes of the last request to sign in, as startAtProvider() of the tests noted them. */
    public static string $scope = '';
    /** The refresh token that it would take now. Each is good once, as with Authentik. */
    public static ?string $refreshToken = null;
    /** How often somebody was asked about again. */
    public static int $renewed = 0;
    /** An answer that isn't one, as from a proxy while the provider restarts. */
    public static bool $garbled = false;
    public static string $nonce = '';
    public static string $codeChallenge = '';
    /** @var list<string> */
    public static array $fetched = [];

    private static ?\OpenSSLAsymmetricKey $key = null;
    private static ?\OpenSSLAsymmetricKey $otherKey = null;

    public static function reset(): void
    {
        self::$claims = self::$userInfo = self::$discovery = self::$fetched = [];
        self::$signWithOtherKey = self::$down = self::$garbled = false;
        self::$staysSignedIn = true;
        self::$nonce = self::$codeChallenge = self::$scope = '';
        self::$refreshToken = null;
        self::$renewed = 0;
    }

    public function fetchUrl(string $url, ?array $params = null, array $headers = []): string
    {
        self::$fetched[] = $url;
        if (self::$down) {
            throw new \Drenso\OidcBundle\Security\Exception\OidcAuthenticationException('Curl error: could not connect');
        }

        if (self::$garbled && 'https://auth.example.org/token' === $url) {
            return '<html><body>502 Bad Gateway</body></html>';
        }

        return json_encode(match ($url) {
            self::ISSUER.'.well-known/openid-configuration' => array_replace([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => 'https://auth.example.org/authorize',
                'token_endpoint' => 'https://auth.example.org/token',
                'userinfo_endpoint' => 'https://auth.example.org/userinfo',
                'jwks_uri' => 'https://auth.example.org/jwks',
                'code_challenge_methods_supported' => ['S256'],
                'token_endpoint_auth_methods_supported' => ['client_secret_post'],
            ], self::$discovery),
            'https://auth.example.org/jwks' => ['keys' => [self::publicKey()]],
            'https://auth.example.org/token' => $this->token($params ?? []),
            'https://auth.example.org/userinfo' => self::$userInfo,
            default => throw new \LogicException('Unexpected address: '.$url),
        }, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function token(array $params): array
    {
        $renews = 'refresh_token' === ($params['grant_type'] ?? null);
        if ($renews) {
            if (null === self::$refreshToken || self::$refreshToken !== ($params['refresh_token'] ?? null)) {
                return ['error' => 'invalid_grant', 'error_description' => 'Token is invalid or has been used'];
            }
            ++self::$renewed;
        } else {
            $verifier = $params['code_verifier'] ?? null;
            if ('good-code' !== ($params['code'] ?? null) || !\is_string($verifier) || self::encode(hash('sha256', $verifier, true)) !== self::$codeChallenge) {
                return ['error' => 'invalid_grant'];
            }
        }
        $gives = self::$staysSignedIn && ($renews || \in_array('offline_access', explode(' ', self::$scope), true));
        self::$refreshToken = $gives ? 'refresh-'.bin2hex(random_bytes(12)) : null;

        $claims = array_filter(array_replace([
            'iss' => self::ISSUER,
            'sub' => 'subject-1',
            'aud' => self::CLIENT_ID,
            // By the clock that the tests set, because that is the one the tokens are checked with.
            'iat' => $now = Clock::get()->now()->getTimestamp(),
            'exp' => $now + 300,
            'nonce' => $renews ? null : self::$nonce,
            'name' => 'Živa Primer',
            'email' => 'ziva@example.org',
            'groups' => [],
        ], self::$claims), static fn (mixed $value): bool => null !== $value);

        return array_filter(['access_token' => 'opaque', 'token_type' => 'Bearer', 'expires_in' => 300, 'id_token' => self::sign($claims), 'refresh_token' => self::$refreshToken]);
    }

    /** @param array<string, mixed> $claims */
    private static function sign(array $claims): string
    {
        self::$key ??= self::newKey();
        self::$otherKey ??= self::newKey();
        $input = self::encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'k1'], \JSON_THROW_ON_ERROR)).'.'.self::encode(json_encode($claims, \JSON_THROW_ON_ERROR));
        openssl_sign($input, $signature, self::$signWithOtherKey ? self::$otherKey : self::$key, \OPENSSL_ALGO_SHA256);
        \assert(\is_string($signature));

        return $input.'.'.self::encode($signature);
    }

    /** @return array<string, string> */
    private static function publicKey(): array
    {
        self::$key ??= self::newKey();
        $details = openssl_pkey_get_details(self::$key);
        \assert(\is_array($details) && \is_array($details['rsa'] ?? null) && \is_string($details['rsa']['n'] ?? null) && \is_string($details['rsa']['e'] ?? null));

        return ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => 'k1', 'n' => self::encode($details['rsa']['n']), 'e' => self::encode($details['rsa']['e'])];
    }

    private static function newKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);

        return false === $key ? throw new \RuntimeException('No key could be made.') : $key;
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
