<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

use App\Enum\SeatingSide;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** One part of the auditorium, such as the stalls or a box, as somebody typed it. */
final class Section
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    public string $name = '';

    public SeatingSide $side = SeatingSide::Centre;

    /** One line for each row, see RowReader. */
    #[Assert\NotBlank(message: 'seating.no_rows')]
    #[Assert\Length(max: 20000)]
    public string $rows = '';

    /** Places for wheelchairs. */
    #[Assert\Length(max: 20000)]
    public string $accessible = '';

    /** Seats from where one doesn't see the whole stage. */
    #[Assert\Length(max: 20000)]
    public string $restricted = '';

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        $section = new self();
        foreach (['name', 'rows', 'accessible', 'restricted'] as $field) {
            $value = $data[$field] ?? '';
            $section->{$field} = \is_string($value) ? $value : '';
        }
        $side = $data['side'] ?? null;
        $section->side = (\is_string($side) ? SeatingSide::tryFrom($side) : null) ?? SeatingSide::Centre;

        return $section;
    }

    /** @return array{name: string, side: string, rows: string, accessible: string, restricted: string} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'side' => $this->side->value, 'rows' => $this->rows, 'accessible' => $this->accessible, 'restricted' => $this->restricted];
    }

    /**
     * @return list<Row>
     *
     * @throws InvalidRows
     */
    public function read(): array
    {
        $rows = RowReader::read($this->rows);
        $marks = [];
        foreach (['accessible', 'restricted'] as $field) {
            try {
                $marks[$field] = self::marks($rows, $this->{$field});
            } catch (InvalidRows $problem) {
                throw $problem->in($field);
            }
        }

        return array_map(static fn (Row $row): Row => new Row($row->name, array_map(static fn (array $block): array => array_map(
            static fn (?Seat $seat): ?Seat => null === $seat ? null : new Seat(
                $seat->number,
                isset($marks['accessible'][self::key($row->name, $seat->number)]),
                isset($marks['restricted'][self::key($row->name, $seat->number)]),
            ),
            $block,
        ), $row->blocks), $row->apart), $rows);
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        try {
            $this->read();
        } catch (InvalidRows $problem) {
            $context->buildViolation($problem->reason, $problem->parameters)->atPath($problem->field)->addViolation();
        }
    }

    /**
     * @param list<Row> $rows
     *
     * @return array<string, true>
     */
    private static function marks(array $rows, string $text): array
    {
        $there = [];
        foreach ($rows as $row) {
            foreach ($row->seats() as $seat) {
                $there[self::key($row->name, $seat->number)] = true;
            }
        }
        $marks = [];
        foreach (RowReader::readMarks($text) as [$row, $number]) {
            if (!isset($there[self::key($row, $number)])) {
                throw new InvalidRows('seating.no_such_seat', ['{{ row }}' => $row, '{{ seat }}' => $number]);
            }
            $marks[self::key($row, $number)] = true;
        }

        return $marks;
    }

    private static function key(string $row, string $number): string
    {
        return $row.'/'.$number;
    }
}
