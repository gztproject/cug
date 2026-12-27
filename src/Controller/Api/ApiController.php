<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\Cursor;
use App\Api\Presenter;
use App\Api\Problem;
use App\Controller\AppController;
use App\Entity\Contract\Tracked;
use App\Search\Search;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\ConstraintViolationListInterface;

abstract class ApiController extends AppController
{
    protected const int PAGE_SIZE = 50;

    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
        protected readonly Presenter $presenter,
        protected readonly Search $search,
    ) {
    }

    /** @param array<string, mixed> $data */
    protected function answer(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse(status: $status)->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)->setData($data);
    }

    /**
     * One page of the records that match the "q" and "updated_since" of the request.
     *
     * @template T of Tracked
     *
     * @param Search::VENUES|Search::SHOWS      $what
     * @param class-string<T>                   $class
     * @param \Closure(T): array<string, mixed> $present
     */
    protected function page(Request $request, string $what, string $class, \Closure $present): JsonResponse
    {
        $cursor = $request->query->getString('cursor');
        $rows = $this->search->page(
            $what,
            $request->query->getString('q'),
            $this->currentUser(),
            $this->since($request->query->getString('updated_since')),
            '' === $cursor ? null : Cursor::read($cursor),
            self::PAGE_SIZE + 1,
        );
        $next = null;
        if (\count($rows) > self::PAGE_SIZE) {
            $rows = \array_slice($rows, 0, self::PAGE_SIZE);
            $next = (string) $rows[self::PAGE_SIZE - 1];
        }
        $ids = array_map(static fn (Cursor $row): string => $row->id, $rows);
        $records = [];
        foreach ($this->entityManager->getRepository($class)->findBy(['id' => $ids]) as $record) {
            $records[$record->getId()->toRfc4122()] = $record;
        }

        return $this->answer([
            'items' => array_map(static fn (string $id): array => $present($records[$id]), $ids),
            'next_cursor' => $next,
        ]);
    }

    /** @param array<string, string> $fields the app's name for a property, where it differs */
    protected function refuseUnlessValid(ConstraintViolationListInterface $violations, array $fields = []): void
    {
        $errors = [];
        foreach ($violations as $violation) {
            $errors[] = ['field' => $fields[$violation->getPropertyPath()] ?? $violation->getPropertyPath(), 'detail' => (string) $violation->getMessage()];
        }
        if ([] !== $errors) {
            throw Problem::invalid($errors);
        }
    }

    private function since(string $time): ?\DateTimeImmutable
    {
        if ('' === $time) {
            return null;
        }
        // A "+" that wasn't encoded arrives as a space.
        $parsed = 1 === preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d{1,6})?(Z|[+ -]\d\d:\d\d)$/D', $time) ? date_create_immutable(str_replace(' ', '+', $time)) : false;

        return false === $parsed ? throw new Problem(400, 'bad-request', 'api.bad_time') : $parsed;
    }
}
