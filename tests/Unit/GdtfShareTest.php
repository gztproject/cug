<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use App\GdtfShare\GdtfShare;
use App\GdtfShare\GdtfShareProblem;
use App\Tests\Support\FakeGdtfShare;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GdtfShareTest extends TestCase
{
    private ArrayAdapter $cache;
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $log;
    private User $nina;

    protected function setUp(): void
    {
        FakeGdtfShare::reset();
        $this->cache = new ArrayAdapter();
        $this->log = new \ArrayObject();
        $this->nina = new User();
    }

    /** The newest of the manufacturer stands for a fixture, even when somebody else uploaded a newer one. */
    public function testOneOfEachFixtureIsKept(): void
    {
        $library = $this->library();
        self::assertFalse($library->isOpen($this->nina));
        $library->open($this->nina, FakeGdtfShare::USER, FakeGdtfShare::PASSWORD);

        self::assertTrue($library->isOpen($this->nina));
        self::assertSame(['POST login.php', 'GET getList.php'], FakeGdtfShare::$asked);
        self::assertSame([
            ['brand' => 'Žarnica', 'model' => 'Wash 600 LED', 'by_manufacturer' => true, 'modes' => [['name' => 'Osnovni', 'channels' => 22], ['name' => 'Razširjeni', 'channels' => 37]]],
            ['brand' => 'Izmislek', 'model' => 'Wash 600', 'by_manufacturer' => false, 'modes' => [['name' => 'Mode 1', 'channels' => 16]]],
        ], $library->search($this->nina, 'wash 600'));
        self::assertCount(2, FakeGdtfShare::$asked, 'Searching asks nobody.');
    }

    public function testEveryWordHasToBeThere(): void
    {
        $library = $this->library();
        $library->open($this->nina, FakeGdtfShare::USER, FakeGdtfShare::PASSWORD);
        $names = fn (string $query): array => array_map(static fn (array $fixture): string => $fixture['brand'].' '.$fixture['model'], $library->search($this->nina, $query));

        self::assertSame(['Žarnica Wash 600 LED'], $names('zarnica led'));
        self::assertSame(['Žarnica Wash 600 LED'], $names('  WASH600-led '));
        self::assertSame(['Izmislek Žarek'], $names('žarek'));
        self::assertSame(['Žarnica Wash 600 LED', 'Izmislek Žarek'], $names('žar'), 'The manufacturer comes first.');
        self::assertSame([], $names('wash 700'));
        self::assertSame([], $names(''));
        self::assertSame([], $names(' - '));
    }

    /** Everybody uses an account of their own there, so nobody gets another's list. */
    public function testTheListIsOnlyForWhoSignedIn(): void
    {
        $library = $this->library();
        $library->open($this->nina, FakeGdtfShare::USER, FakeGdtfShare::PASSWORD);
        $other = new User();
        self::assertFalse($library->isOpen($other));
        self::assertSame([], $library->search($other, 'wash'));

        $library->close($this->nina);
        self::assertFalse($library->isOpen($this->nina));
        self::assertSame([], $library->search($this->nina, 'wash'));
    }

    public function testNeitherThePasswordNorTheSessionIsKept(): void
    {
        $this->library()->open($this->nina, FakeGdtfShare::USER, FakeGdtfShare::PASSWORD);
        $kept = serialize($this->cache->getValues());
        self::assertStringContainsString('Wash 600', $kept);
        foreach ([FakeGdtfShare::USER, FakeGdtfShare::PASSWORD, rawurlencode(FakeGdtfShare::PASSWORD), 'abc123'] as $secret) {
            self::assertStringNotContainsString($secret, $kept);
        }
    }

    public function testAWrongPassword(): void
    {
        self::assertSame('library.refused', $this->problemOf($this->library(), 'napačno'));
        self::assertSame(['POST login.php'], FakeGdtfShare::$asked);
        self::assertCount(0, $this->log);
    }

    public function testWhenTheLibraryIsDown(): void
    {
        FakeGdtfShare::$isDown = true;
        self::assertSame('library.unreachable', $this->problemOf($this->library(), FakeGdtfShare::PASSWORD));
        self::assertCount(1, $this->log);
        self::assertStringNotContainsString('geslo', implode('', iterator_to_array($this->log)));
    }

    public function testAnswersThatMakeNoSense(): void
    {
        $session = ['response_headers' => ['Set-Cookie: s=1']];
        $answers = [
            'not JSON' => [new MockResponse('<html>', $session)],
            'no session' => [new MockResponse('{"result":true}')],
            'not accepted' => [new MockResponse('{"result":false}', $session)],
            'sent elsewhere' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: https://drugje.example.org/']])],
            'no list' => [new MockResponse('{"result":true}', $session), new MockResponse('{"result":true}')],
            'list too large' => [new MockResponse('{"result":true}', $session), new MockResponse((static function (): \Generator {
                for ($i = 0; $i < 40; ++$i) {
                    yield str_repeat(' ', 1024 * 1024);
                }
            })())],
        ];
        foreach ($answers as $name => $responses) {
            self::assertSame('library.unreachable', $this->problemOf($this->library(new MockHttpClient($responses)), 'x'), $name);
            self::assertFalse($this->library()->isOpen($this->nina), $name);
        }
    }

    private function problemOf(GdtfShare $library, string $password): ?string
    {
        try {
            $library->open($this->nina, FakeGdtfShare::USER, $password);
        } catch (GdtfShareProblem $problem) {
            return $problem->reason;
        }

        return null;
    }

    private function library(?MockHttpClient $client = null): GdtfShare
    {
        $logger = new class($this->log) extends AbstractLogger {
            /** @param \ArrayObject<int, string> $log */
            public function __construct(private readonly \ArrayObject $log)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->log[] = $message.' '.json_encode($context);
            }
        };

        return new GdtfShare($client ?? new MockHttpClient(FakeGdtfShare::answer(...)), $this->cache, $logger, true, 'https://gdtf-share.com/apis/public/', 'test');
    }
}
