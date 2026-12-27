<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

use App\Entity\SeatingPlan;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A plan as the JSON that pretix takes, a ticketing system. The form is described by seating-plan.schema.json in its
 * source; tests/Support/pretix has a copy to compare with.
 *
 * pretix recognises a seat by its "seat_guid" when it gets a newer plan. That one is made of the names of the section,
 * the row and the seat, so a seat keeps it for as long as it is called the same.
 */
final readonly class PretixPlan
{
    /** Kept apart, because each kind can become a ticket of its own there. */
    private const array COLOURS = ['#4c8bf5', '#e67c13', '#2e9e5b', '#a142c4', '#c5a100', '#d6455d', '#1f9fb0', '#7a6a58'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /** @return array{name: string, categories: list<array<string, string>>, zones: list<array<string, mixed>>, size: array{width: int, height: int}} */
    public function of(SeatingPlan $plan): array
    {
        $layout = $plan->getLayout();
        $categories = [];
        $zones = [$this->stage($layout)];
        foreach ($layout->sections as $section) {
            $rows = [];
            foreach ($section->rows as $row) {
                $first = $row->seats[0];
                $seats = [];
                foreach ($row->seats as $placed) {
                    $category = $this->category($section->name, $placed->seat);
                    $categories[$category] ??= ['name' => $category, 'color' => self::COLOURS[\count($categories) % \count(self::COLOURS)]];
                    $seats[] = [
                        'seat_guid' => \sprintf('%s-%s-%s', mb_trim($section->name), $row->name, $placed->seat->number),
                        'seat_number' => $placed->seat->number,
                        'position' => self::position($placed->x - $first->x, $placed->y - $first->y),
                        'category' => $category,
                    ];
                }
                $rows[] = [
                    'row_number' => $row->name,
                    'row_number_position' => 'both',
                    'position' => self::position($first->x, $first->y),
                    'seats' => $seats,
                ];
            }
            $zones[] = [
                'name' => $section->name,
                'position' => self::position(0, 0),
                'rows' => $rows,
                'areas' => [[
                    'shape' => 'text',
                    'position' => self::position($section->x, $section->y),
                    'text' => ['text' => $section->name, 'color' => '#333333', 'size' => 16, 'position' => self::position(0, 0)],
                ]],
            ];
        }

        return [
            'name' => $plan->getName(),
            'categories' => array_values($categories),
            'zones' => $zones,
            'size' => ['width' => (int) ceil($layout->width), 'height' => (int) ceil($layout->height)],
        ];
    }

    private function category(string $section, Seat $seat): string
    {
        return implode(', ', array_filter([
            $section,
            $seat->accessible ? $this->translator->trans('seating.accessible_one') : null,
            $seat->restricted ? $this->translator->trans('seating.restricted_one') : null,
        ], is_string(...)));
    }

    /** @return array<string, mixed> */
    private function stage(SeatingLayout $layout): array
    {
        $name = $this->translator->trans('space.title');

        return [
            'name' => $name,
            'position' => self::position(0, 0),
            'rows' => [],
            'areas' => [[
                'shape' => 'rectangle',
                'color' => '#dddddd',
                'border_color' => '#888888',
                'rotation' => 0,
                'position' => self::position($layout->stageX, $layout->stageY),
                'rectangle' => ['width' => $layout->stageWidth, 'height' => $layout->stageDepth],
                'text' => ['text' => $name, 'color' => '#333333', 'size' => 16, 'position' => self::position($layout->stageWidth / 2, $layout->stageDepth / 2)],
            ]],
        ];
    }

    /** @return array{x: float, y: float} */
    private static function position(float $x, float $y): array
    {
        return ['x' => round($x, 2), 'y' => round($y, 2)];
    }
}
