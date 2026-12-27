<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use Symfony\Component\Uid\Uuid;

/** Reads the fields of one object from the file and notes what doesn't fit, instead of stopping at the first. */
final class Fields
{
    /** @var list<Problem> */
    private array $problems = [];

    /** @param array<mixed> $values */
    public function __construct(private readonly array $values, private readonly ?int $position = null)
    {
    }

    /** @return list<Problem> */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @param array<string, int|string> $parameters */
    public function complain(string $label, string $message, array $parameters = []): void
    {
        $this->problems[] = new Problem($label, 'import.problem.'.$message, $parameters, $this->position);
    }

    /** Trimmed, with line ends as "\n". Null when it is missing or empty. */
    public function text(string $name, string $label, int $limit = 20000, bool $needed = false): ?string
    {
        $value = $this->values[$name] ?? null;
        if (null !== $value && !\is_string($value)) {
            $this->complain($label, 'not_text');

            return null;
        }
        $text = null === $value ? '' : trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ('' === $text) {
            if ($needed) {
                $this->complain($label, 'missing');
            }

            return null;
        }
        if (1 === preg_match(ExchangeFormat::FORBIDDEN, $text)) {
            $this->complain($label, 'characters');

            return null;
        }
        if (mb_strlen($text) > $limit) {
            $this->complain($label, 'too_long', ['limit' => $limit]);

            return null;
        }

        return $text;
    }

    public function number(string $name, string $label, float $from, float $to): ?float
    {
        $value = $this->values[$name] ?? null;
        if (null === $value) {
            return null;
        }
        if (!\is_int($value) && !\is_float($value)) {
            $this->complain($label, 'not_number');

            return null;
        }
        if ($value < $from || $value > $to) {
            $this->complain($label, 'out_of_range', ['from' => (int) $from, 'to' => (int) $to]);

            return null;
        }

        return (float) $value;
    }

    public function whole(string $name, string $label, int $to, bool $needed = false): ?int
    {
        $value = $this->values[$name] ?? null;
        if (null === $value && !$needed) {
            return null;
        }
        if (!\is_int($value)) {
            $this->complain($label, null === $value ? 'missing' : 'not_whole');

            return null;
        }
        if ($value < 0 || $value > $to) {
            $this->complain($label, 'out_of_range', ['from' => 0, 'to' => $to]);

            return null;
        }

        return $value;
    }

    /** Two decimals are what a stage is measured to, and what the database keeps. */
    public function metres(string $name, string $label): ?string
    {
        $value = $this->number($name, $label, 0, 1000);

        return null === $value ? null : number_format($value, 2, '.', '');
    }

    public function id(string $name, string $label = 'import.field.id', bool $needed = true): ?string
    {
        $value = $this->values[$name] ?? null;
        if (null === $value && !$needed) {
            return null;
        }
        if (!\is_string($value) || !Uuid::isValid($value, Uuid::FORMAT_RFC_4122)) {
            $this->complain($label, 'not_id');

            return null;
        }

        return strtolower($value);
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $type
     *
     * @return ?T
     */
    public function choice(string $name, string $label, string $type, bool $needed = false): ?\BackedEnum
    {
        $value = $this->values[$name] ?? null;
        if (null === $value && !$needed) {
            return null;
        }
        $choice = \is_string($value) ? $type::tryFrom($value) : null;
        if (null === $choice) {
            $this->complain($label, null === $value ? 'missing' : 'not_a_choice');
        }

        return $choice;
    }

    public function day(string $name, string $label): ?\DateTimeImmutable
    {
        $value = $this->values[$name] ?? null;
        if (null === $value) {
            return null;
        }
        $day = \is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        // The 31st of February would become the 3rd of March.
        if (false === $day || $day->format('Y-m-d') !== $value) {
            $this->complain($label, 'not_day');

            return null;
        }

        return $day;
    }

    /** Only an address that a browser opens as a page, and without a name and password in it. */
    public function url(string $name, string $label, int $limit, bool $needed = false): ?string
    {
        $url = $this->text($name, $label, $limit, $needed);
        if (null === $url || self::isWebAddress($url)) {
            return $url;
        }
        $this->complain($label, 'not_web_address');

        return null;
    }

    /** @return list<string> */
    public function texts(string $name, string $label, int $most, int $limit, bool $urls = false): array
    {
        $texts = [];
        foreach ($this->list($name, $label, $most) as $value) {
            $one = new self(['x' => $value], $this->position);
            $text = $urls ? $one->url('x', $label, $limit) : $one->text('x', $label, $limit);
            $this->problems = [...$this->problems, ...$one->problems];
            if (null !== $text) {
                $texts[] = $text;
            }
        }

        return array_values(array_unique($texts));
    }

    /** @return list<self> */
    public function objects(string $name, string $label, int $most, bool $needed = false): array
    {
        $objects = [];
        foreach ($this->list($name, $label, $most, $needed) as $index => $value) {
            if (!self::isObject($value)) {
                $this->complain($label, 'not_object');

                return [];
            }
            $objects[] = new self($value, $index + 1);
        }

        return $objects;
    }

    public function object(string $name, string $label): self
    {
        $value = $this->values[$name] ?? [];
        if (!self::isObject($value)) {
            $this->complain($label, 'not_object');
            $value = [];
        }

        return new self($value, $this->position);
    }

    public function adopt(self $part): void
    {
        $this->problems = [...$this->problems, ...$part->problems];
    }

    /**
     * An empty object and an empty list look the same once they are read.
     *
     * @phpstan-assert-if-true array<mixed> $value
     */
    private static function isObject(mixed $value): bool
    {
        return \is_array($value) && ([] === $value || !array_is_list($value));
    }

    private static function isWebAddress(string $url): bool
    {
        // The "@" that would make "https://example.org@elsewhere.test" isn't allowed before the path.
        return 1 === preg_match('~^https?://[^\s<>"\\\\/?#@]+([/?#][^\s<>"\\\\]*)?$~iD', $url) && \is_string(parse_url($url, \PHP_URL_HOST));
    }

    /** @return list<mixed> */
    private function list(string $name, string $label, int $most, bool $needed = false): array
    {
        $value = $this->values[$name] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            $this->complain($label, 'not_list');

            return [];
        }
        if ([] === $value && $needed) {
            $this->complain($label, 'missing');
        }
        if (\count($value) > $most) {
            $this->complain($label, 'too_many', ['limit' => $most]);

            return [];
        }

        return $value;
    }
}
