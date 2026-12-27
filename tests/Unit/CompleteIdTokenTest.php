<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\Oidc\CompleteIdToken;
use Drenso\OidcBundle\OidcJwtHelper;
use Lcobucci\JWT\Validation\ConstraintViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompleteIdTokenTest extends TestCase
{
    private const array GOOD = ['sub' => 's', 'exp' => 2000000000, 'aud' => 'us'];

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function accepted(): iterable
    {
        yield 'the usual' => [self::GOOD];
        yield 'naming us as the party' => [['azp' => 'us'] + self::GOOD];
        yield 'several audiences, for us' => [['aud' => ['us', 'them'], 'azp' => 'us'] + self::GOOD];
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function refused(): iterable
    {
        yield 'no expiry' => [array_diff_key(self::GOOD, ['exp' => 1])];
        yield 'no subject' => [array_diff_key(self::GOOD, ['sub' => 1])];
        yield 'empty subject' => [['sub' => ''] + self::GOOD];
        yield 'for another party' => [['azp' => 'them'] + self::GOOD];
        yield 'several audiences, party unnamed' => [['aud' => ['us', 'them']] + self::GOOD];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('accepted')]
    public function testAccepts(array $claims): void
    {
        $this->expectNotToPerformAssertions();
        self::check($claims);
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('refused')]
    public function testRefuses(array $claims): void
    {
        $this->expectException(ConstraintViolation::class);
        self::check($claims);
    }

    /** @param array<string, mixed> $claims */
    private static function check(array $claims): void
    {
        $part = static fn (array $data): string => rtrim(strtr(base64_encode(json_encode($data, \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        new CompleteIdToken('us')->assert(OidcJwtHelper::parseToken($part(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$part($claims).'.c2ln'));
    }
}
