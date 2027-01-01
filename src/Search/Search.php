<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Search;

use App\Api\Cursor;
use App\Entity\User;
use App\Enum\AttachmentKind;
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
        // The same for every alias, and select() adds what it stands for.
        $sees = fn (string $alias): string => $this->policy->toSql($alias, $user)[0];
        // What somebody is at a venue or a show says more about them than their name: "hišnik" is whom people look for.
        $roles = \sprintf(
            "concat_ws('; ', (SELECT string_agg(concat_ws(', ', vc.role, v2.name), '; ' ORDER BY v2.name) FROM venue_contact vc JOIN venue v2 ON v2.id = vc.venue_id WHERE vc.contact_id = c.id AND v2.archived_at IS NULL AND %s),
                (SELECT string_agg(concat_ws(', ', sc.role, sh2.title), '; ' ORDER BY sh2.title) FROM show_contact sc JOIN show sh2 ON sh2.id = sc.show_id WHERE sc.contact_id = c.id AND %s))",
            $sees('v2'),
            $sees('sh2'),
        );
        $spaces = "(SELECT string_agg(concat_ws(' ', s.name, s.power, s.dmx_points, s.rigging, s.remarks), ' ') FROM space s WHERE s.venue_id = v.id AND s.archived_at IS NULL)";
        // What happens only once has nothing to show to somebody who can't see where it is.
        $isSeen = \sprintf('(NOT sh.one_off OR EXISTS (SELECT 1 FROM performance p3 LEFT JOIN space s3 ON s3.id = p3.space_id LEFT JOIN venue v3 ON v3.id = s3.venue_id WHERE p3.show_id = sh.id AND (v3.id IS NULL OR %s)))', $sees('v3'));
        $latest = static fn (string $column): string => \sprintf('(SELECT r.%s FROM attachment_revision r WHERE r.attachment_id = a.id ORDER BY r.number DESC LIMIT 1)', $column);

        return new SearchResults(
            $this->select(new Source(
                'v.id, v.name, v.city, v.country',
                'venue v',
                'v.archived_at IS NULL',
                self::VENUE_TEXT,
                'v.name', 'v.name', ['v'],
                ['venue.address' => "concat_ws(' ', v.address, v.postal_code)", 'venue.access' => 'v.access', 'venue.remarks' => 'v.remarks', 'space.plural' => $spaces, 'venue.website' => 'v.website'],
                ['name', 'city'],
            ), $words, $user, $limit),
            $this->select(new Source(
                'c.id, c.name, c.organisation, c.phone',
                'contact c',
                'TRUE',
                "concat_ws(' ', c.name, c.organisation, c.phone, replace(c.phone, ' ', ''), c.email, c.remarks, ".$roles.')',
                'c.name', 'c.name', ['c'],
                ['contact.found_role' => $roles, 'contact.email' => 'c.email', 'contact.remarks' => 'c.remarks'],
                ['name', 'organisation', 'phone'],
            ), $words, $user, $limit),
            // An archived show is over, not gone, and an old one is what people look for.
            $this->select(new Source(
                'sh.id, sh.title, sh.company, sh.archived_at, sh.one_off',
                'show sh',
                $isSeen,
                self::SHOW_TEXT,
                'sh.title', 'sh.title', ['sh'],
                ['show.description' => 'sh.description', 'show.remarks' => 'sh.remarks'],
                ['title', 'company'],
            ), $words, $user, $limit),
            $this->select(new Source(
                "e.id, e.quantity, e.kind, e.category, concat_ws(' ', e.manufacturer, e.model) AS name, v.id AS venue_id, v.name AS venue_name",
                'equipment_item e JOIN venue v ON v.id = e.venue_id',
                'e.archived_at IS NULL AND v.archived_at IS NULL',
                \sprintf("concat_ws(' ', %s, e.category, e.manufacturer, e.model, e.location, e.remarks)", $this->kindName('e.kind', EquipmentKind::cases())),
                "concat_ws(' ', e.manufacturer, e.model)", 'v.name, e.kind, e.category, e.model', ['v'],
                ['equipment.location' => 'e.location', 'equipment.remarks' => 'e.remarks'],
                ['name', 'venue_name', 'category'],
            ), $words, $user, $limit),
            $this->select(new Source(
                'p.id, p.name, v.name AS venue_name',
                'patch p JOIN space s ON s.id = p.space_id JOIN venue v ON v.id = s.venue_id',
                'p.archived_at IS NULL AND v.archived_at IS NULL',
                "concat_ws(' ', p.name, v.name)",
                'p.name', 'p.name, v.name', ['v', 'p'],
            ), $words, $user, $limit),
            // A file hangs on a venue, a space, a show or a performance, and is only seen where that is.
            $this->select(new Source(
                'a.id, a.title, a.kind, COALESCE(v.name, p.place_name) AS venue_name, sh.title AS show_title',
                'attachment a LEFT JOIN space s ON s.id = a.space_id LEFT JOIN performance p ON p.id = a.performance_id LEFT JOIN space ps ON ps.id = p.space_id
                    LEFT JOIN venue v ON v.id = COALESCE(a.venue_id, s.venue_id, ps.venue_id) LEFT JOIN show sh ON sh.id = COALESCE(a.show_id, p.show_id)',
                \sprintf('a.archived_at IS NULL AND (p.id IS NULL OR p.archived_at IS NULL) AND (v.id IS NULL OR (v.archived_at IS NULL AND %s)) AND (sh.id IS NULL OR %s)', $sees('v'), $sees('sh')),
                \sprintf("concat_ws(' ', a.title, %s, v.name, p.place_name, sh.title, %s, %s)", $this->kindName('a.kind', AttachmentKind::cases(), 'attachment.kind_'), $latest('original_filename'), $latest('note')),
                'a.title', 'a.title, a.id', ['a'],
                ['attachment.file_name' => $latest('original_filename'), 'attachment.note' => $latest('note')],
                ['title', 'venue_name', 'show_title'],
            ), $words, $user, $limit),
            // What was written down about a date. The show and the venue only narrow it: they have results of their own.
            // A place that is no venue has none, so it is found here.
            self::LIMIT !== $limit ? [] : $this->select(new Source(
                'p.id, p.starts_on, p.ends_on, sh.title, COALESCE(v.name, p.place_name) AS venue_name, v.city',
                'performance p JOIN show sh ON sh.id = p.show_id LEFT JOIN space s ON s.id = p.space_id LEFT JOIN venue v ON v.id = s.venue_id',
                \sprintf('p.archived_at IS NULL AND (v.id IS NULL OR (v.archived_at IS NULL AND %s))', $sees('v')),
                "concat_ws(' ', p.problems, p.notes, sh.title, v.name, v.city, p.place_name, p.place_address)",
                'sh.title', 'p.starts_on DESC, p.id', ['sh'],
                ['performance.problems' => 'p.problems', 'performance.notes' => 'p.notes', 'performance.place_address' => 'p.place_address'],
                [],
                "concat_ws(' ', p.problems, p.notes, p.place_name, p.place_address)",
            ), $words, $user, $limit),
        );
    }

    /**
     * Venues or shows for an app, by name. An empty query finds all of them.
     *
     * Archived shows are included, as in find(). Archived venues only are when somebody asks for changes:
     * an app that keeps a copy has to hear that they are gone. What happens only once is no show, and never included.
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
        if (self::SHOWS === $what) {
            $conditions[] = 'NOT sh.one_off';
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

    /**
     * The kind as the user reads it, so that "mikrofoni" also finds one that nobody described any further.
     *
     * @param list<\BackedEnum> $kinds
     */
    private function kindName(string $column, array $kinds, ?string $prefix = null): string
    {
        $names = '';
        foreach ($kinds as $kind) {
            $label = null === $prefix && $kind instanceof EquipmentKind ? $kind->label() : $prefix.$kind->value;
            $names .= \sprintf(' WHEN %s THEN %s', $this->connection->quote((string) $kind->value), $this->connection->quote($this->translator->trans($label)));
        }

        return 'CASE '.$column.$names.' END';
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
     * @param list<string> $words
     *
     * @return list<array<string, mixed>> on the whole page each with "why": the words around what was found, if the row doesn't show them
     */
    private function select(Source $source, array $words, User $user, int $limit): array
    {
        $conditions = [$source->where];
        $parameters = [];
        foreach ($source->scoped as $alias) {
            [$conditions[], $parameters] = $this->policy->toSql($alias, $user);
        }
        [$matches, $values] = self::matches($source->text, $words);
        if (null !== $source->needs) {
            $matches[] = '('.implode(' OR ', self::matches($source->needs, $words)[0]).')';
        }
        $columns = $source->columns;
        $order = $source->order;
        $whole = self::LIMIT === $limit;
        if ($whole) {
            foreach (array_values($source->why) as $index => $field) {
                $columns .= \sprintf(', %s AS why_%d', $field, $index);
            }
        } else {
            $order = \sprintf('unaccent(lower(%1$s)) LIKE unaccent(lower(:start)) DESC, unaccent(lower(%1$s)) LIKE unaccent(lower(:word0)) DESC, %2$s', $source->name, $order);
            $values['start'] = substr($values['word0'], 1);
        }

        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM %s WHERE %s ORDER BY %s LIMIT %d', $columns, $source->from, implode(' AND ', [...$conditions, ...$matches]), $order, $limit),
            [...$parameters, ...$values],
            ['scope_crews' => ArrayParameterType::STRING],
        );
        if (!$whole) {
            return $rows;
        }

        return array_map(static function (array $row) use ($source, $words): array {
            $fields = [];
            foreach (array_keys($source->why) as $index => $label) {
                $fields[$label] = \is_string($row['why_'.$index]) ? $row['why_'.$index] : null;
                unset($row['why_'.$index]);
            }
            $shown = implode(' ', array_map(static fn (string $column): string => \is_string($row[$column] ?? null) ? $row[$column] : '', $source->shown));

            return [...$row, 'why' => Excerpt::of($fields, $words, $shown)];
        }, $rows);
    }
}
