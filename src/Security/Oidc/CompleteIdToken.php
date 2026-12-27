<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Lcobucci\JWT\Token;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint;
use Lcobucci\JWT\Validation\ConstraintViolation;

/**
 * The bundle checks the expiry only when the token has one, so insist on it here. Also
 * insists on a subject, and on "azp" naming us when the token is for several audiences.
 */
final readonly class CompleteIdToken implements Constraint
{
    public function __construct(private string $clientId)
    {
    }

    public function assert(Token $token): void
    {
        if (!$token instanceof UnencryptedToken) {
            throw ConstraintViolation::error('You should pass a plain token', $this);
        }

        $claims = $token->claims();
        if (!$claims->has(RegisteredClaims::EXPIRATION_TIME)) {
            throw ConstraintViolation::error('The token has no expiry', $this);
        }

        $subject = $claims->get(RegisteredClaims::SUBJECT);
        if (!\is_string($subject) || '' === $subject) {
            throw ConstraintViolation::error('The token has no subject', $this);
        }

        $audiences = $claims->get(RegisteredClaims::AUDIENCE, []);
        $authorizedParty = $claims->get('azp');
        if ((\is_array($audiences) && \count($audiences) > 1 && null === $authorizedParty)
            || (null !== $authorizedParty && $authorizedParty !== $this->clientId)) {
            throw ConstraintViolation::error('The token was issued for another client', $this);
        }
    }
}
