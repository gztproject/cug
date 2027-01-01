<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use App\Api\Cursor;
use App\Api\Problem;
use App\Entity\Contract\Tracked;
use App\Entity\User;
use App\Search\Search;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** What all tools need: who asks, the records that this person may see, and how an answer or a refusal is written. */
final readonly class Records
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private Security $security,
        private EntityManagerInterface $entityManager,
        private Search $search,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function user(): User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : throw new \LogicException('The firewall lets nobody else in.');
    }

    /**
     * One that somebody else keeps to themselves looks the same as one that doesn't exist.
     *
     * @template T of Tracked
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function get(string $class, string $id): object
    {
        $record = Uuid::isValid($id) ? $this->entityManager->find($class, Uuid::fromString($id)) : null;
        if (null === $record || !$this->security->isGranted(Permission::VIEW, $record)) {
            throw $this->refusal('mcp.not_found', ['id' => mb_substr($id, 0, 40)]);
        }

        return $record;
    }

    /**
     * @template T of Tracked
     *
     * @param Search::VENUES|Search::SHOWS      $what
     * @param class-string<T>                   $class
     * @param \Closure(T): array<string, mixed> $present
     *
     * @return array{items: list<array<string, mixed>>, next_cursor?: string}
     */
    public function page(string $what, string $class, \Closure $present, string $query, string $cursor): array
    {
        try {
            $after = '' === $cursor ? null : Cursor::read($cursor);
        } catch (Problem $problem) {
            throw $this->refusal($problem->detail);
        }
        // The database refuses these.
        $rows = $this->search->page($what, str_replace("\0", '', $query), $this->user(), null, $after, self::PAGE_SIZE + 1);
        $shown = \array_slice($rows, 0, self::PAGE_SIZE);
        $ids = array_map(static fn (Cursor $row): string => $row->id, $shown);
        $records = [];
        foreach ($this->entityManager->getRepository($class)->findBy(['id' => $ids]) as $record) {
            $records[$record->getId()->toRfc4122()] = $record;
        }

        // Somebody may have deleted one in between.
        return ['items' => array_map($present, array_values(array_filter(array_map(static fn (string $id): ?object => $records[$id] ?? null, $ids)))), ...(\count($rows) > \count($shown) ? ['next_cursor' => (string) $shown[self::PAGE_SIZE - 1]] : [])];
    }

    /** Of the page on the website that shows it. */
    public function address(string $route, Uuid $id): string
    {
        return $this->urls->generate($route, ['id' => $id->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @param array<string, int|string|null> $parameters */
    public function refusal(string $reason, array $parameters = []): ToolCallException
    {
        return new ToolCallException($this->translator->trans($reason, $parameters));
    }

    /**
     * As text and only once. The library would send it a second time as data, and Claude has to read all of it.
     *
     * @param array<string, mixed> $data
     */
    public static function answer(array $data): CallToolResult
    {
        return new CallToolResult([new TextContent(json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES))]);
    }

    /**
     * Without what isn't known, where a list would be full of it.
     *
     * @template K of array-key
     *
     * @param array<K, mixed> $values
     *
     * @return array<K, mixed>
     */
    public static function known(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => null !== $value);
    }
}
