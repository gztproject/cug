<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Entity\ExternalCalendar;
use App\Enum\CalendarProblem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The address under which a shared calendar can be read. Whoever has it can read the calendar, so it
 * is encrypted with a key made from APP_SECRET: a copy of the database alone is not enough.
 */
final readonly class CalendarAddress
{
    private const int LONGEST = 2000;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $site,
    ) {
    }

    /**
     * Makes the address of the calendar's file out of what people copy: often that is the page on which
     * Google or Nextcloud shows the calendar.
     *
     * @throws CalendarUnreadable
     */
    public function read(#[\SensitiveParameter] string $typed): string
    {
        $address = (string) preg_replace('~^webcals?://~i', 'https://', trim($typed));
        $parts = parse_url($address);
        if (\strlen($address) > self::LONGEST || 1 === preg_match('/[\s\x00-\x1f\x7f]/', $address) || !\is_array($parts)
            || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || '' === ($parts['host'] ?? '') || isset($parts['user']) || isset($parts['pass'])) {
            throw new CalendarUnreadable(CalendarProblem::NotAnAddress);
        }
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '/';
        if ($host === strtolower((string) parse_url($this->site, \PHP_URL_HOST)) && str_contains($path, '/calendar/feed/')) {
            throw new CalendarUnreadable(CalendarProblem::Own);
        }
        parse_str($parts['query'] ?? '', $query);
        if ('calendar.google.com' === $host && !str_contains($path, '/ical/')) {
            $calendar = self::googleCalendar($query) ?? throw new CalendarUnreadable(CalendarProblem::NotShared);

            return 'https://calendar.google.com/calendar/ical/'.rawurlencode($calendar).'/public/basic.ics';
        }
        if (1 === preg_match('~^(?<root>.*?)(/index\.php)?/apps/calendar/(p|embed)/(?<token>[A-Za-z0-9]+)(/|$)~', $path, $nextcloud)) {
            return \sprintf('%s://%s%s%s/remote.php/dav/public-calendars/%s?export', strtolower($parts['scheme']), $host, isset($parts['port']) ? ':'.$parts['port'] : '', $nextcloud['root'], $nextcloud['token']);
        }

        return $address;
    }

    public function put(ExternalCalendar $calendar, #[\SensitiveParameter] string $address, \DateTimeImmutable $now): void
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($address, $calendar->getId()->toBinary(), $nonce, $this->key());
        $calendar->moveTo(base64_encode($nonce.$sealed), $this->hash($address), mb_substr((string) parse_url($address, \PHP_URL_HOST), 0, 255), $now);
    }

    /** @throws CalendarUnreadable */
    public function of(ExternalCalendar $calendar): string
    {
        $sealed = (string) base64_decode($calendar->getSealedAddress(), true);
        $nonce = substr($sealed, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $address = \strlen($sealed) > \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
            ? sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($sealed, \strlen($nonce)), $calendar->getId()->toBinary(), $nonce, $this->key())
            : false;

        return false === $address ? throw new CalendarUnreadable(CalendarProblem::AddressLost) : $address;
    }

    public function hash(#[\SensitiveParameter] string $address): string
    {
        return hash_hmac('sha256', $address, $this->key());
    }

    /** @param array<mixed> $query of the page that Google opens for a shared calendar */
    private static function googleCalendar(array $query): ?string
    {
        $calendar = $query['src'] ?? null;
        if (\is_string($query['cid'] ?? null)) {
            // As it is, or in base64.
            $calendar = str_contains($query['cid'], '@') ? $query['cid'] : base64_decode(strtr($query['cid'], '-_', '+/'), true);
        }

        return \is_string($calendar) && 1 === preg_match('/^[\w.%+#-]+@[\w.-]+$/D', $calendar) ? $calendar : null;
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->secret, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'cug: address of a shared calendar');
    }
}
