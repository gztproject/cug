<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

use App\Entity\SeatingPlan;
use App\Service\Spreadsheet;
use Symfony\Contracts\Translation\TranslatorInterface;

/** A plan as a CSV file with one line for each seat, for a spreadsheet or a ticketing system that reads such lists. */
final readonly class SeatTable
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function write(SeatingPlan $plan): string
    {
        $yes = $this->translator->trans('seating.yes');
        $rows = [array_map($this->translator->trans(...), ['seating.section', 'seating.row', 'seating.seat', 'seating.accessible_one', 'seating.restricted_one'])];
        foreach ($plan->getLayout()->sections as $section) {
            foreach ($section->rows as $row) {
                foreach ($row->seats as $placed) {
                    $rows[] = [$section->name, $row->name, $placed->seat->number, $placed->seat->accessible ? $yes : '', $placed->seat->restricted ? $yes : ''];
                }
            }
        }

        return Spreadsheet::write($rows);
    }
}
