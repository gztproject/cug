<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Search;

/** One kind of record, as the search reads it. Everything in it is SQL that this code wrote, never what was typed. */
final readonly class Source
{
    /**
     * @param string                 $text   where every word has to be found
     * @param string                 $name   what a suggestion should begin with
     * @param non-empty-list<string> $scoped the aliases of all records that the user has to see
     * @param array<string, string>  $why    fields that the row doesn't show, by the label that says which one it was
     * @param list<string>           $shown  the columns that the row shows anyway, which need no explaining
     * @param ?string                $needs  where at least one word has to be, if $text also has what only narrows it
     */
    public function __construct(
        public string $columns,
        public string $from,
        public string $where,
        public string $text,
        public string $name,
        public string $order,
        public array $scoped,
        public array $why = [],
        public array $shown = [],
        public ?string $needs = null,
    ) {
    }
}
