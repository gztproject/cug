<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig\Sealed;

/** Where something is and how it is turned: three axes and a place, in millimetres, with the height last. */
final readonly class Matrix
{
    /** Ten kilometres. Whatever is further away is a mistake. */
    private const float FARTHEST = 1e7;

    /** @param list<float> $values u, v and w, then the place */
    private function __construct(public array $values)
    {
    }

    public static function identity(): self
    {
        return new self([1.0, 0.0, 0.0, 0.0, 1.0, 0.0, 0.0, 0.0, 1.0, 0.0, 0.0, 0.0]);
    }

    /** From "{1,0,0}{0,1,0}{0,0,1}{0,0,0}". Anything else counts as missing, and missing means unchanged. */
    public static function fromText(?string $text): self
    {
        preg_match_all('/[-+]?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', substr($text ?? '', 0, 2000), $found);
        $values = array_map(floatval(...), $found[0]);

        return 12 === \count($values) && [] === array_filter($values, static fn (float $value): bool => !is_finite($value) || abs($value) > self::FARTHEST) ? new self($values) : self::identity();
    }

    /** This one, seen from outside of the one it is in. */
    public function in(self $parent): self
    {
        $m = $this->values;
        $values = [];
        for ($row = 0; $row < 9; $row += 3) {
            array_push($values, ...$parent->turn($m[$row], $m[$row + 1], $m[$row + 2]));
        }

        return new self([...$values, ...$parent->place($m[9], $m[10], $m[11])]);
    }

    /** @return array{float, float, float} */
    public function place(float $x, float $y, float $z): array
    {
        $m = $this->values;
        $turned = $this->turn($x, $y, $z);

        return [self::near($turned[0] + $m[9]), self::near($turned[1] + $m[10]), self::near($turned[2] + $m[11])];
    }

    /** @return array{float, float, float} */
    public function turn(float $x, float $y, float $z): array
    {
        $m = $this->values;

        return [self::near($x * $m[0] + $y * $m[3] + $z * $m[6]), self::near($x * $m[1] + $y * $m[4] + $z * $m[7]), self::near($x * $m[2] + $y * $m[5] + $z * $m[8])];
    }

    private static function near(float $value): float
    {
        return is_finite($value) ? max(-self::FARTHEST, min(self::FARTHEST, $value)) : 0.0;
    }
}
