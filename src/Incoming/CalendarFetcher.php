<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Enum\CalendarProblem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Downloads a shared calendar. The address comes from a person, so what is behind it can be anything. */
final readonly class CalendarFetcher
{
    /** A calendar of a few thousand events has about 2 MB. */
    private const int LARGEST = 5 * 1024 * 1024;

    public function __construct(
        #[Autowire(service: 'app.public_http_client')]
        private HttpClientInterface $publicClient,
        #[Autowire(service: 'http_client')]
        private HttpClientInterface $anyClient,
        #[Autowire('%env(bool:CALENDARS_ON_LOCAL_NETWORK)%')]
        private bool $localNetwork,
        #[Autowire('%env(APP_VERSION)%')]
        private string $version,
    ) {
    }

    /**
     * @param ?string $etag from the last time
     *
     * @throws CalendarUnreadable
     */
    public function fetch(#[\SensitiveParameter] string $address, ?string $etag = null): FetchedCalendar
    {
        $client = $this->localNetwork ? $this->anyClient : $this->publicClient;
        try {
            $response = $client->request('GET', $address, [
                'headers' => ['User-Agent' => 'CUG/'.$this->version.' (self-hosted venue notebook)', 'Accept' => 'text/calendar, */*;q=0.1', ...(null === $etag ? [] : ['If-None-Match' => $etag])],
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 5,
                'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            if (304 === $status && null !== $etag) {
                return new FetchedCalendar(null, $etag);
            }
            if (200 !== $status) {
                $response->cancel();
                throw new CalendarUnreadable(self::problem($status, $address));
            }
            $contents = '';
            foreach ($client->stream($response) as $chunk) {
                $contents .= $chunk->getContent();
                if (\strlen($contents) > self::LARGEST) {
                    $response->cancel();
                    throw new CalendarUnreadable(CalendarProblem::TooBig);
                }
            }

            return new FetchedCalendar($contents, $response->getHeaders(false)['etag'][0] ?? null);
        } catch (ExceptionInterface) {
            // Not passed on: its text has the address in it.
            throw new CalendarUnreadable(CalendarProblem::Unreachable);
        }
    }

    private static function problem(int $status, string $address): CalendarProblem
    {
        // What Google answers for a calendar that isn't public.
        if (\in_array($status, [403, 404], true) && str_contains($address, '//calendar.google.com/') && str_ends_with($address, '/public/basic.ics')) {
            return CalendarProblem::NotShared;
        }

        return match ($status) {
            404, 410 => CalendarProblem::NotFound,
            401, 403 => CalendarProblem::Refused,
            default => CalendarProblem::Unreachable,
        };
    }
}
