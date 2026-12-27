<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Search;

use App\Entity\User;
use App\Security\ScopePolicy;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/** Finds records that hold every word typed, in any field, ignoring case and accents ("skofja" finds "Škofja"). */
final readonly class Search
{
    public const LIMIT = 50;
    private const MAX_WORDS = 8;

    public function __construct(
        private Connection $connection,
        private ScopePolicy $policy,
    ) {
    }

    public function find(string $query, User $user): SearchResults
    {
        $words = preg_split('/\s+/u', trim($query), self::MAX_WORDS, \PREG_SPLIT_NO_EMPTY);
        if (false === $words || [] === $words) {
            return new SearchResults();
        }

        return new SearchResults(
            $this->select(
                'v.id, v.name, v.city, v.country',
                'venue v',
                'v.archived_at IS NULL',
                "concat_ws(' ', v.name, v.address, v.city, v.website, v.access, v.remarks, (
                    SELECT string_agg(concat_ws(' ', s.name, s.power, s.dmx_points, s.rigging, s.remarks), ' ')
                    FROM space s WHERE s.venue_id = v.id AND s.archived_at IS NULL))",
                'v.name', 'v', $words, $user,
            ),
            $this->select(
                'c.id, c.name, c.organisation, c.phone',
                'contact c',
                'TRUE',
                "concat_ws(' ', c.name, c.organisation, c.phone, replace(c.phone, ' ', ''), c.email, c.remarks)",
                'c.name', 'c', $words, $user,
            ),
            // An archived show is over, not gone, and an old one is what people look for.
            $this->select(
                'sh.id, sh.title, sh.company, sh.archived_at',
                'show sh',
                'TRUE',
                "concat_ws(' ', sh.title, sh.company, sh.description, sh.remarks)",
                'sh.title', 'sh', $words, $user,
            ),
            $this->select(
                "e.id, e.quantity, e.category, concat_ws(' ', e.manufacturer, e.model) AS name, v.id AS venue_id, v.name AS venue_name",
                'equipment_item e JOIN venue v ON v.id = e.venue_id',
                'e.archived_at IS NULL AND v.archived_at IS NULL',
                "concat_ws(' ', e.category, e.manufacturer, e.model, e.location, e.remarks)",
                'v.name, e.category, e.model', 'v', $words, $user,
            ),
        );
    }

    /**
     * @param list<string> $words
     *
     * @return list<array<string, mixed>>
     */
    private function select(string $columns, string $from, string $where, string $text, string $order, string $scopeAlias, array $words, User $user): array
    {
        [$scope, $parameters] = $this->policy->toSql($scopeAlias, $user);
        $conditions = [$where, $scope];
        foreach ($words as $index => $word) {
            $conditions[] = \sprintf('unaccent(lower(%s)) LIKE unaccent(lower(:word%d))', $text, $index);
            $parameters['word'.$index] = '%'.addcslashes($word, '%_\\').'%';
        }

        return $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM %s WHERE %s ORDER BY %s LIMIT %d', $columns, $from, implode(' AND ', $conditions), $order, self::LIMIT),
            $parameters,
            ['scope_crews' => ArrayParameterType::STRING],
        );
    }
}
