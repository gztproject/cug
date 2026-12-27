<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Api;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * Lets an app send a request again when it didn't hear the answer, without doing the thing twice.
 * The app puts the same random Idempotency-Key on both.
 */
final readonly class IdempotencyKeys
{
    private const string KEPT = '-7 days';

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    /**
     * Runs $create once for each key, and otherwise returns what it made then. The key is noted in the
     * same transaction, so a repeated request waits for one that is still running, and nothing
     * is remembered about one that failed.
     *
     * @param \Closure(): Uuid $create
     *
     * @return array{Uuid, bool} the id of what was made, and whether that was just now
     */
    public function once(Request $request, User $user, \Closure $create): array
    {
        $key = $request->headers->get('Idempotency-Key');
        if (null === $key) {
            return [$create(), true];
        }
        if (1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $key)) {
            throw new Problem(400, 'bad-request', 'api.bad_key');
        }

        $fingerprint = $this->fingerprint($request);
        $now = $this->clock->now();
        $this->connection->executeStatement('DELETE FROM idempotency_key WHERE created_at < :oldest', ['oldest' => $now->modify(self::KEPT)->format('Y-m-d H:i:s')]);

        return $this->connection->transactional(function () use ($user, $key, $fingerprint, $now, $create): array {
            $row = ['user' => $user->getId()->toRfc4122(), 'key' => $key];
            $new = $this->connection->executeStatement(
                'INSERT INTO idempotency_key (user_id, idempotency_key, fingerprint, created_at) VALUES (:user, :key, :fingerprint, :now) ON CONFLICT DO NOTHING',
                [...$row, 'fingerprint' => $fingerprint, 'now' => $now->format('Y-m-d H:i:s')],
            );
            if (0 === $new) {
                $known = $this->connection->fetchAssociative('SELECT fingerprint, resource FROM idempotency_key WHERE user_id = :user AND idempotency_key = :key', $row);
                if (false === $known || $known['fingerprint'] !== $fingerprint || !\is_string($known['resource'])) {
                    throw new Problem(422, 'idempotency-key-reused', 'api.key_reused');
                }

                return [Uuid::fromString($known['resource']), false];
            }

            $id = $create();
            $this->connection->executeStatement('UPDATE idempotency_key SET resource = :resource WHERE user_id = :user AND idempotency_key = :key', [...$row, 'resource' => $id->toRfc4122()]);

            return [$id, true];
        });
    }

    /** Keyed, so that what was sent can't be guessed from the database. */
    private function fingerprint(Request $request): string
    {
        $parts = [$request->getMethod(), $request->getPathInfo()];
        if ([] === $request->files->all() && [] === $request->request->all()) {
            $parts[] = $request->getContent();
        }
        $fields = $request->request->all();
        ksort($fields);
        $parts[] = $fields;
        foreach ($request->files->all() as $name => $file) {
            $parts[] = [$name, $file instanceof UploadedFile && $file->isValid() ? hash_file('sha256', $file->getPathname()) : null];
        }

        return hash_hmac('sha256', serialize($parts), $this->secret);
    }
}
