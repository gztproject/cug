<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Search;

use App\Api\Cursor;
use App\Entity\User;
use App\Enum\EquipmentKind;
use App\Security\ScopePolicy;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Finds records that hold every word typed, in any field, ignoring case and accents ("skofja" finds "Škofja"). */
final readonly class Search
{
    public const LIMIT = 50;
    /** Of each kind, while somebody is still typing. */
    public const int SUGGESTIONS = 4;
    /** What page() can list. */
    public const string VENUES = 'venues';
    public const string SHOWS = 'shows';
    private const MAX_WORDS = 8;
    private const string VENUE_TEXT = "concat_ws(' ', v.name, v.address, v.postal_code, v.city, v.website, v.access, v.remarks, (
                    SELECT string_agg(concat_ws(' ', s.name, s.power, s.dmx_points, s.rigging, s.remarks), ' ')
                    FROM space s WHERE s.venue_id = v.id AND s.archived_at IS NULL))";
    private const string SHOW_TEXT = "concat_ws(' ', sh.title, sh.company, sh.description, sh.remarks)";

    public function __construct(
        private Connection $connection,
        private ScopePolicy $policy,
        private TranslatorInterface $translator,
    ) {
    }

    /** The best few of each kind: those whose name begins with what was typed, then those that have it in the name. */
    public function suggest(string $query, User $user): SearchResults
    {
        return $this->find($query, $user, self::SUGGESTIONS);
    }

    public function find(string $query, User $user, int $limit = self::LIMIT): SearchResults
    {
        $words = self::words($query);
        if ([] === $words) {
            return new SearchResults();
        }

        return new SearchResults(
            $this->select(
                'v.id, v.name, v.city, v.country',
                'venue v',
                'v.archived_at IS NULL',
                self::VENUE_TEXT,
                'v.name', 'v.name', ['v'], $words, $user, $limit,
            ),
            $this->select(
                'c.id, c.name, c.organisation, c.phone',
                'contact c',
                'TRUE',
                "concat_ws(' ', c.name, c.organisation, c.phone, replace(c.phone, ' ', ''), c.email, c.remarks)",
                'c.name', 'c.name', ['c'], $words, $user, $limit,
            ),
            // An archived show is over, not gone, and an old one is what people look for.
            $this->select(
                'sh.id, sh.title, sh.company, sh.archived_at',
                'show sh',
                'TRUE',
                self::SHOW_TEXT,
                'sh.title', 'sh.title', ['sh'], $words, $user, $limit,
            ),
            $this->select(
                "e.id, e.quantity, e.kind, e.category, concat_ws(' ', e.manufacturer, e.model) AS name, v.id AS venue_id, v.name AS venue_name",
                'equipment_item e JOIN venue v ON v.id = e.venue_id',
                'e.archived_at IS NULL AND v.archived_at IS NULL',
                \sprintf("concat_ws(' ', %s, e.category, e.manufacturer, e.model, e.location, e.remarks)", $this->kindName()),
                "concat_ws(' ', e.manufacturer, e.model)", 'v.name, e.kind, e.category, e.model', ['v'], $words, $user, $limit,
            ),
            $this->select(
                'p.id, p.name, v.name AS venue_name',
                'patch p JOIN space s ON s.id = p.space_id JOIN venue v ON v.id = s.venue_id',
                'p.archived_at IS NULL AND v.archived_at IS NULL',
                "concat_ws(' ', p.name, v.name)",
                'p.name', 'p.name, v.name', ['v', 'p'], $words, $user, $limit,
            ),
        );
    }

    /**
     * Venues or shows for an app, by name. An empty query finds all of them.
     *
     * Archived shows are included, as in find(). Archived venues only are when somebody asks for changes:
     * an app that keeps a copy has to hear that they are gone.
     *
     * @param self::VENUES|self::SHOWS $what
     * @param ?\DateTimeImmutable      $since of the last change to the record itself
     * @param ?Cursor                  $after the last one that the app already has
     *
     * @return list<Cursor>
     */
    public function page(string $what, string $query, User $user, ?\DateTimeImmutable $since, ?Cursor $after, int $limit): array
    {
        [$table, $alias, $name, $text] = self::VENUES === $what ? ['venue', 'v', 'v.name', self::VENUE_TEXT] : ['show', 'sh', 'sh.title', self::SHOW_TEXT];
        [$scope, $parameters] = $this->policy->toSql($alias, $user);
        [$conditions, $values] = self::matches($text, self::words($query));
        $conditions[] = $scope;
        if (null !== $since) {
            $conditions[] = $alias.'.updated_at >= :since';
            $values['since'] = $since->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        } elseif (self::VENUES === $what) {
            $conditions[] = 'v.archived_at IS NULL';
        }
        if (null !== $after) {
            $conditions[] = \sprintf('(%s, %s.id) > (:after_name, :after_id)', $name, $alias);
            $values += ['after_name' => $after->name, 'after_id' => $after->id];
        }

        /** @var list<array{name: string, id: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT %1$s AS name, %2$s.id FROM %3$s %2$s WHERE %4$s ORDER BY %1$s, %2$s.id LIMIT %5$d', $name, $alias, $table, implode(' AND ', $conditions), $limit),
            [...$parameters, ...$values],
            ['scope_crews' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): Cursor => new Cursor($row['name'], $row['id']), $rows);
    }

    /** The kind as the user reads it, so that "mikrofoni" also finds one that nobody described any further. */
    private function kindName(): string
    {
        $names = '';
        foreach (EquipmentKind::cases() as $kind) {
            $names .= \sprintf(' WHEN %s THEN %s', $this->connection->quote($kind->value), $this->connection->quote($this->translator->trans($kind->label())));
        }

        return 'CASE e.kind'.$names.' END';
    }

    /** @return list<string> */
    private static function words(string $query): array
    {
        return preg_split('/\s+/u', trim($query), self::MAX_WORDS, \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param list<string> $words
     *
     * @return array{list<string>, array<string, string>} conditions and their parameters
     */
    private static function matches(string $text, array $words): array
    {
        $conditions = [];
        $parameters = [];
        foreach ($words as $index => $word) {
            $conditions[] = \sprintf('unaccent(lower(%s)) LIKE unaccent(lower(:word%d))', $text, $index);
            $parameters['word'.$index] = '%'.addcslashes($word, '%_\\').'%';
        }

        return [$conditions, $parameters];
    }

    /**
     * @param string                 $name   what a suggestion should begin with
     * @param non-empty-list<string> $scoped the aliases of all records that the user has to see
     * @param list<string>           $words
     *
     * @return list<array<string, mixed>>
     */
    private function select(string $columns, string $from, string $where, string $text, string $name, string $order, array $scoped, array $words, User $user, int $limit): array
    {
        $conditions = [$where];
        $parameters = [];
        foreach ($scoped as $alias) {
            [$conditions[], $parameters] = $this->policy->toSql($alias, $user);
        }
        [$matches, $values] = self::matches($text, $words);
        if (self::LIMIT !== $limit) {
            $order = \sprintf('unaccent(lower(%1$s)) LIKE unaccent(lower(:start)) DESC, unaccent(lower(%1$s)) LIKE unaccent(lower(:word0)) DESC, %2$s', $name, $order);
            $values['start'] = substr($values['word0'], 1);
        }

        return $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM %s WHERE %s ORDER BY %s LIMIT %d', $columns, $from, implode(' AND ', [...$conditions, ...$matches]), $order, $limit),
            [...$parameters, ...$values],
            ['scope_crews' => ArrayParameterType::STRING],
        );
    }
}
