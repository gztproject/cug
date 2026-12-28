<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\GdtfShare;

use App\Entity\User;
use App\Patch\VenueFileReader;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The list of fixtures on gdtf-share.com, for the types of new heads.
 *
 * Its rules: everybody signs in with an account of their own, what is kept of it isn't older than
 * 24 hours, and each fixture says who uploaded it. Only the list is fetched, because it has all
 * that a patch needs: names, modes and how many channels they have. The files stay there.
 *
 * Neither the password nor the session it opens is kept here. Whoever wants the password saved
 * has it in their own browser, see SavedAccount.
 *
 * @phpstan-type Fixture array{brand: string, model: string, by_manufacturer: bool, modes: list<array{name: string, channels: int}>}
 */
final readonly class GdtfShare
{
    private const int KEEP_FOR = 24 * 3600;
    private const int MAX_BYTES = 32 * 1024 * 1024;
    private const int MAX_FOUND = 40;
    private const int MAX_TEXT = 100;

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
        #[Autowire('%env(bool:GDTF_SHARE_ENABLED)%')]
        public bool $enabled,
        #[Autowire('%env(GDTF_SHARE_URL)%')]
        private string $url,
        #[Autowire('%env(APP_VERSION)%')]
        private string $version,
    ) {
    }

    /**
     * Fetches the list with somebody's account there, and keeps it for them.
     *
     * @throws GdtfShareProblem
     */
    public function open(User $user, string $name, #[\SensitiveParameter] string $password): void
    {
        try {
            // As their description asks, both are URL-encoded inside the JSON.
            $signIn = $this->ask('POST', 'login.php', ['json' => ['user' => rawurlencode($name), 'password' => rawurlencode($password)], 'max_redirects' => 0]);
            if (\in_array($signIn->getStatusCode(), [400, 401], true)) {
                throw new GdtfShareProblem('library.refused');
            }
            $session = self::session($signIn->getHeaders()['set-cookie'] ?? []);
            $said = json_decode($signIn->getContent(), true);
            if (!\is_array($said) || true !== ($said['result'] ?? null) || '' === $session) {
                throw new GdtfShareProblem('library.unreachable');
            }
            $answer = json_decode($this->ask('GET', 'getList.php', ['headers' => ['Cookie' => $session], 'max_redirects' => 0])->getContent(), true);
        } catch (ExceptionInterface $exception) {
            // Without its text, in case it ever holds more than the address.
            $this->logger->warning('GDTF Share could not be asked: {kind}, {code}', ['kind' => $exception::class, 'code' => $exception->getCode()]);

            throw new GdtfShareProblem('library.unreachable', $exception);
        }
        if (!\is_array($answer) || !\is_array($answer['list'] ?? null)) {
            $this->logger->warning('GDTF Share sent a list that could not be read.');

            throw new GdtfShareProblem('library.unreachable');
        }
        $this->cache->save($this->kept($user)->set(self::fixtures($answer['list']))->expiresAfter(self::KEEP_FOR));
    }

    public function isOpen(User $user): bool
    {
        return $this->kept($user)->isHit();
    }

    public function close(User $user): void
    {
        $this->cache->deleteItem($this->kept($user)->getKey());
    }

    /**
     * Those with every word in the manufacturer or name. What begins with the first word comes
     * first, and what manufacturers uploaded before the rest.
     *
     * @return list<Fixture>
     */
    public function search(User $user, string $query): array
    {
        $words = array_values(array_filter(array_map(self::plain(...), preg_split('/\s+/', mb_substr($query, 0, self::MAX_TEXT)) ?: [])));
        /** @var array<string, Fixture>|null $fixtures */
        $fixtures = $this->kept($user)->get();
        if ([] === $words || null === $fixtures) {
            return [];
        }
        $found = [];
        foreach ($fixtures as $key => $fixture) {
            [$brand, $model] = explode(' ', $key);
            if (array_all($words, static fn (string $word): bool => str_contains($brand.$model, $word))) {
                $found[] = [match (true) {
                    str_starts_with($brand, $words[0]) => 0,
                    str_starts_with($model, $words[0]) => 1,
                    default => 2,
                }, !$fixture['by_manufacturer'], $fixture];
            }
        }
        usort($found, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_column(\array_slice($found, 0, self::MAX_FOUND), 2);
    }

    /** @param array<string, mixed> $options */
    private function ask(string $method, string $function, array $options): ResponseInterface
    {
        return $this->httpClient->request($method, $this->url.$function, [
            ...$options,
            'headers' => ['User-Agent' => 'CUG/'.$this->version.' (self-hosted venue notebook)', 'Accept' => 'application/json', ...\is_array($options['headers'] ?? null) ? $options['headers'] : []],
            'timeout' => 15,
            'max_duration' => 40,
            'on_progress' => static function (int $received): void {
                if ($received > self::MAX_BYTES) {
                    throw new \LengthException('too large');
                }
            },
        ]);
    }

    /** @param array<string> $cookies as the server sets them */
    private static function session(array $cookies): string
    {
        $pairs = [];
        foreach ($cookies as $cookie) {
            if (1 === preg_match('/^\s*([\w.-]+)=([^;,\s]+)/', $cookie, $found) && 'deleted' !== $found[2]) {
                $pairs[$found[1]] = $found[1].'='.$found[2];
            }
        }

        return implode('; ', $pairs);
    }

    /**
     * One of each fixture: the newest file of the manufacturer, or else the newest of anybody.
     *
     * @param array<array-key, mixed> $list
     *
     * @return array<string, Fixture> by manufacturer and name in plain letters, sorted by it
     */
    private static function fixtures(array $list): array
    {
        $best = [];
        foreach ($list as $item) {
            $brand = \is_array($item) ? self::text($item['manufacturer'] ?? null) : '';
            $model = \is_array($item) ? self::text($item['fixture'] ?? null) : '';
            $modes = [];
            foreach (\is_array($item) && \is_array($item['modes'] ?? null) ? $item['modes'] : [] as $mode) {
                $name = \is_array($mode) ? self::text($mode['name'] ?? null) : '';
                $channels = \is_array($mode) && is_numeric($mode['dmxfootprint'] ?? null) ? (int) $mode['dmxfootprint'] : 0;
                if ('' !== $name && $channels >= 1 && $channels <= VenueFileReader::SLOTS) {
                    $modes[] = ['name' => $name, 'channels' => $channels];
                }
            }
            if (!\is_array($item) || '' === $brand || '' === $model || [] === $modes) {
                continue;
            }
            $byManufacturer = str_starts_with(strtolower(self::text($item['uploader'] ?? null)), 'manuf');
            $changed = $item['lastModified'] ?? $item['creationDate'] ?? null;
            $rank = [$byManufacturer, is_numeric($changed) ? (int) $changed : 0];
            $key = self::plain($brand).' '.self::plain($model);
            if (!isset($best[$key]) || $rank > $best[$key][0]) {
                $best[$key] = [$rank, ['brand' => $brand, 'model' => $model, 'by_manufacturer' => $byManufacturer, 'modes' => $modes]];
            }
        }
        ksort($best);

        return array_map(static fn (array $fixture): array => $fixture[1], $best);
    }

    private static function text(mixed $text): string
    {
        return \is_string($text) ? mb_substr(VenueFileReader::oneLine(mb_scrub($text, 'UTF-8')), 0, self::MAX_TEXT) : '';
    }

    private static function plain(string $text): string
    {
        // Making one takes far longer than using it, and there are thousands of names.
        /** @var ?\Transliterator $latin */
        static $latin = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');

        return (string) preg_replace('/[^a-z0-9]+/', '', (string) $latin?->transliterate($text));
    }

    private function kept(User $user): CacheItemInterface
    {
        return $this->cache->getItem('gdtf-share.'.$user->getId()->toRfc4122());
    }
}
