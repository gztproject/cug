<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PasswordStrength;

/** One rule for passwords, wherever they are set. Long rather than complicated. */
final class PasswordRules
{
    public const MIN_LENGTH = 12;

    /** @return list<Constraint> */
    public static function constraints(): array
    {
        return [
            new NotBlank(),
            // 4096: longer input would only keep the hasher busy.
            new Length(min: self::MIN_LENGTH, max: 4096),
            new PasswordStrength(minScore: PasswordStrength::STRENGTH_WEAK),
        ];
    }
}
