<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Map\Geocoder;
use App\Map\GeocoderUnavailable;
use App\Map\MapSettings;
use App\Tests\Support\FakeGeocoder;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class GeocoderTest extends TestCase
{
    private Geocoder $geocoder;

    protected function setUp(): void
    {
        FakeGeocoder::reset();
        FakeGeocoder::$known = [
            'Izmišljena ulica 1, Kranj' => ['lat' => '46.2391', 'lon' => '14.3556', 'place_rank' => 30, 'display_name' => 'Izmišljena ulica 1, Kranj'],
            'Dom Primer, Kranj' => ['lat' => '46.24', 'lon' => '14.36', 'place_rank' => 30, 'display_name' => 'Dom Primer, Kranj'],
            'Kranj' => ['lat' => '46.2', 'lon' => '14.3', 'place_rank' => 16, 'display_name' => 'Kranj, Slovenija'],
        ];
        $this->geocoder = new Geocoder(new MockHttpClient(new FakeGeocoder()), new ArrayAdapter(), new RateLimiterFactory(['id' => 'geocoder', 'policy' => 'no_limit'], new InMemoryStorage()), new NullLogger(), new MapSettings(true, '', '', ''), 'test', 'https://cug.example.org');
    }

    public function testTheAddressComesFirst(): void
    {
        $found = $this->geocoder->locate('Dom Primer', 'Izmišljena ulica 1', '', 'Kranj', 'SI', 'sl');

        self::assertNotNull($found);
        self::assertSame([46.2391, 14.3556, true], [$found->latitude, $found->longitude, $found->exact]);
        self::assertCount(1, FakeGeocoder::$asked);
        self::assertSame(['si', 'sl', '1'], [FakeGeocoder::$asked[0]['countrycodes'] ?? null, FakeGeocoder::$asked[0]['accept-language'] ?? null, FakeGeocoder::$asked[0]['limit'] ?? null]);
        $headers = (string) json_encode(FakeGeocoder::$asked[0]['headers'], \JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('User-Agent: CUG/test (self-hosted venue notebook)', $headers);
        self::assertStringContainsString('Referer: https://cug.example.org', $headers);
    }

    public function testThenTheNameAndThenTheTown(): void
    {
        self::assertSame('Dom Primer, Kranj', $this->geocoder->locate('Dom Primer', 'Neznana 5', '', 'Kranj', 'SI', 'sl')?->label);
        self::assertSame([false, 'Kranj, Slovenija'], [($town = $this->geocoder->locate('Neznani dom', 'Neznana 5', '', 'Kranj', '', 'sl'))?->exact, $town?->label]);
        self::assertNull($this->geocoder->locate('Neznani dom', '', '', 'Neznani kraj', 'SI', 'sl'));
        $before = \count(FakeGeocoder::$asked);
        self::assertNull($this->geocoder->locate('', ' ', '', '', 'SI', 'sl'));
        self::assertCount($before, FakeGeocoder::$asked, 'Nothing to look for.');
    }

    public function testAPostalCodeHelpsAndAWrongOneDoesNotHideTheTown(): void
    {
        FakeGeocoder::$known['Izmišljena ulica 1, 4000 Kranj'] = FakeGeocoder::$known['Izmišljena ulica 1, Kranj'];
        self::assertTrue($this->geocoder->locate('', 'Izmišljena ulica 1', ' 4000 ', 'Kranj', 'SI', 'sl')?->exact);

        FakeGeocoder::$asked = [];
        self::assertSame('Kranj, Slovenija', $this->geocoder->locate('Dom Primer', 'Neznana 5', '9999', 'Kranj', 'SI', 'sl')?->label);
        self::assertSame(['Neznana 5, 9999 Kranj', 'Dom Primer, 9999 Kranj', '9999 Kranj', 'Kranj'], array_column(FakeGeocoder::$asked, 'q'));
    }

    /** The public server blocks sites that ask the same thing again. */
    public function testTheSameQuestionIsAskedOnce(): void
    {
        foreach ([1, 2, 3] as $_) {
            $this->geocoder->locate('', '', '', 'Neznani kraj', 'SI', 'sl');
        }
        self::assertCount(1, FakeGeocoder::$asked);
    }

    public function testAnOutageIsNotRemembered(): void
    {
        FakeGeocoder::$refusal = 503;
        try {
            $this->geocoder->locate('', '', '', 'Kranj', 'SI', 'sl');
            self::fail('Nothing said that the server is down.');
        } catch (GeocoderUnavailable) {
        }
        FakeGeocoder::$refusal = null;
        self::assertNotNull($this->geocoder->locate('', '', '', 'Kranj', 'SI', 'sl'));
    }

    #[TestWith([403])]
    #[TestWith([429])]
    public function testAServerThatRefusesIsLeftAlone(int $status): void
    {
        self::assertNotNull($this->geocoder->locate('', '', '', 'Kranj', 'SI', 'sl'));
        FakeGeocoder::$refusal = $status;
        foreach (['Neznani kraj', 'Drugi kraj'] as $city) {
            try {
                $this->geocoder->locate('', '', '', $city, 'SI', 'sl');
                self::fail('Nothing said that the server refuses.');
            } catch (GeocoderUnavailable) {
            }
        }
        self::assertCount(2, FakeGeocoder::$asked, 'Not asked again after the refusal.');
        self::assertNotNull($this->geocoder->locate('', '', '', 'Kranj', 'SI', 'sl'), 'What is known stays known.');
    }
}
