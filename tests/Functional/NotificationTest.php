<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Assignment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Push\SiteKey;
use App\Service\DatabaseUpdate;
use App\Service\TaskWatch;
use App\Tests\Support\FakeCalendars;
use App\Tests\Support\FakePushService;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/** What people hear about on their phones, on 1 March 2031. */
final class NotificationTest extends AppTestCase
{
    use ClockSensitiveTrait;

    private User $lead;
    private User $member;
    private Show $show;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        // Somebody who signs in now is still signed in then.
        $this->restartWith(['SESSION_LIFETIME' => '999999999']);
        self::mockTime('2031-03-01 12:00');
        $this->crew('sever')->setCalendarEnabled(true);
        $this->lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->member = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->show = $this->show($this->lead, 'sever', false, 'Nevihta');
        $this->venue = $this->venue($this->lead, 'sever', true);
    }

    // Turning them on

    public function testABrowserRegistersAndSignsOff(): void
    {
        $this->signIn($this->member);
        self::assertCount(1, $this->get('/account')->filter('#notifications[data-controller="push"]'));
        $answer = $this->json('/notifications/key');
        self::assertSame(static::getContainer()->get(SiteKey::class)->public(), $answer['key']);
        self::assertSame(65, \strlen((string) base64_decode(strtr((string) $answer['key'], '-_', '+/'), true)));

        $device = FakePushService::device('telefon');
        $this->client->request('POST', '/notifications/on', $device);
        self::assertResponseStatusCodeSame(302, 'Not without the token.');
        foreach ([1, 2] as $time) {
            $this->client->request('POST', '/notifications/on', [...$device, '_token' => $answer['token']]);
            self::assertResponseStatusCodeSame(204);
            self::assertSame(1, $this->rows('push_device'), 'One, however often it says so: '.$time);
        }

        $this->client->request('POST', '/notifications/test', ['_token' => $answer['token']]);
        self::assertSame(['sent' => 1], json_decode((string) $this->client->getResponse()->getContent(), true));
        $headers = implode("\n", FakePushService::headers());
        self::assertStringContainsString('Content-Encoding: aes128gcm', $headers);
        self::assertMatchesRegularExpression('/^Authorization: vapid t=[\w-]+\.[\w-]+\.[\w-]+, ?k='.preg_quote((string) $answer['key'], '/').'$/mi', $headers);
        self::assertSame([['telefon', 'Obvestila delujejo', '/account']], array_map(static fn (array $one): array => [$one['device'], $one['title'], $one['path']], FakePushService::shown()));

        $this->client->request('POST', '/notifications/off', ['endpoint' => $device['endpoint'], '_token' => $answer['token']]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->rows('push_device'));
    }

    /** Two people use one tablet: it belongs to whoever signed in last, and nobody signs off somebody else's. */
    public function testADeviceBelongsToOnePerson(): void
    {
        $device = $this->device($this->member, 'tablica');
        $this->signIn($this->lead);
        $token = $this->json('/notifications/key')['token'];
        $this->client->request('POST', '/notifications/off', ['endpoint' => $device['endpoint'], '_token' => $token]);
        self::assertSame(1, $this->rows('push_device'));
        $this->client->request('POST', '/notifications/on', [...$device, '_token' => $token]);
        self::assertSame(1, $this->rows('push_device', 'user_id = :user', ['user' => $this->lead->getId()->toRfc4122()]));
        self::assertSame(1, $this->rows('push_device'));
    }

    /** @param array<string, string> $change */
    #[TestWith([['endpoint' => 'http://1.0.0.1/push/x']])]
    #[TestWith([['endpoint' => 'https://nekdo@1.0.0.1/push/x']])]
    #[TestWith([['endpoint' => '']])]
    #[TestWith([['public_key' => 'abc']])]
    #[TestWith([['auth_token' => 'abc']])]
    public function testNonsense(array $change): void
    {
        $this->signIn($this->member);
        $token = $this->json('/notifications/key')['token'];
        $this->client->request('POST', '/notifications/on', [...FakePushService::device('x'), ...$change, '_token' => $token]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->rows('push_device'));
    }

    /** A browser says where to send, so it could say our own network. */
    public function testNothingGoesToOurOwnNetwork(): void
    {
        $this->signIn($this->member);
        $token = $this->json('/notifications/key')['token'];
        $this->client->request('POST', '/notifications/on', [...FakePushService::device('x'), 'endpoint' => 'https://192.168.1.1/push/x', '_token' => $token]);
        $this->client->request('POST', '/notifications/test', ['_token' => $token]);
        self::assertSame(['sent' => 0], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame([], FakePushService::shown());
    }

    #[TestWith([410, 0])]
    #[TestWith([404, 0])]
    #[TestWith([500, 1])]
    #[TestWith([429, 1])]
    public function testADeviceThatIsGone(int $status, int $left): void
    {
        $this->device($this->member, 'star');
        $this->device($this->member, 'nov');
        FakePushService::$refused = ['star' => $status];
        $this->assign('2031-03-14', $this->member);
        $this->tasks('+3 minutes');

        self::assertSame(['nov', 'star'], $this->sorted(array_column(FakePushService::shown(), 'device')), 'The other one gets it anyway.');
        self::assertSame(1 + $left, $this->rows('push_device'));
    }

    // Work

    public function testSomebodyIsAssigned(): void
    {
        $this->device($this->member, 'telefon');
        $performance = $this->assign('2031-03-14', $this->member, 'Lučni pult');
        $performance->setCallTime(new \DateTimeImmutable('1970-01-01 14:00'))->setStartTime(new \DateTimeImmutable('1970-01-01 19:30'));
        $this->em()->flush();
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown(), 'Somebody may still be at it.');
        $this->tasks('+2 minutes');
        self::assertSame([[
            'device' => 'telefon',
            'title' => 'Lahko prideš? Nevihta',
            'text' => "14. 3. 2031, Gledališče Primer, Škofja Loka\nZbor 14:00, začetek 19:30\nTvoja naloga: Lučni pult",
            'path' => '/performances/'.$performance->getId(),
            'tag' => 'work-'.$performance->getId(),
        ]], FakePushService::shown());
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown(), 'Once.');
    }

    public function testManyAtOnce(): void
    {
        $this->device($this->member, 'telefon');
        foreach (range(10, 16) as $day) {
            $this->assign('2031-04-'.$day, $this->member);
        }
        $this->member = $this->again($this->member)->setLocale('en');
        $this->em()->flush();
        $this->tasks('+3 minutes');
        $shown = FakePushService::shown();
        self::assertCount(1, $shown);
        self::assertStringContainsString('7', $shown[0]['title']);
        self::assertStringStartsWith("10. 4. 2031: Nevihta, Gledališče Primer, Škofja Loka\n11. 4. 2031: ", $shown[0]['text']);
        self::assertStringContainsString('3 more', $shown[0]['text']);
        self::assertSame('7 dates wait for your answer', $shown[0]['title']);
        self::assertSame('/#answers', $shown[0]['path'], 'Where the questions are, with their buttons.');
    }

    /** Somebody who plans the whole season for an hour doesn't keep people waiting that long. */
    public function testWhileSomebodyKeepsPlanning(): void
    {
        $this->device($this->member, 'telefon');
        foreach (range(1, 12) as $minute) {
            $this->assign('2031-04-'.(10 + $minute), $this->member);
            $this->tasks('+1 minute');
            if ([] !== FakePushService::shown()) {
                self::assertSame(10, $minute);

                return;
            }
        }
        self::fail('They never heard of it.');
    }

    #[TestWith(['past'])]
    #[TestWith(['taken back'])]
    #[TestWith(['archived'])]
    #[TestWith(['no account any more'])]
    #[TestWith(['no calendar any more'])]
    #[TestWith(['left the crew'])]
    public function testWhatNobodyNeedsToHear(string $why): void
    {
        $this->device($this->member, 'telefon');
        $performance = $this->assign('past' === $why ? '2031-02-14' : '2031-03-14', $this->member);
        $assignment = $this->em()->getRepository(Assignment::class)->findOneBy([]);
        $member = $this->em()->find(User::class, $this->member->getId());
        \assert(null !== $assignment && null !== $member);
        $membership = $member->getMembershipIn($this->crew('sever'));
        \assert(null !== $membership);
        match ($why) {
            'taken back' => $this->em()->remove($assignment),
            'archived' => $performance->archive(new \DateTimeImmutable()),
            'no account any more' => $member->setActive(false),
            'no calendar any more' => $this->crew('sever')->setCalendarEnabled(false),
            'left the crew' => $this->em()->remove($membership),
            default => null,
        };
        $this->em()->flush();
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown());
        self::assertSame(0, $this->rows('assignment', 'announced_at IS NULL'), 'And it is not looked at again.');
    }

    /** A no is something to act on. A yes is read in the calendar, and what a lead typed in is no news to a lead. */
    public function testANoGoesToWhoeverLeads(): void
    {
        $this->device($this->lead, 'anin');
        $this->device($this->member, 'vidin');
        $other = $this->user('jan', ['sever' => CrewRole::Administrator]);
        $this->device($other, 'janov');
        $performance = $this->assign('2031-03-14', $this->member);
        $yes = $this->assign('2031-03-15', $this->member);
        $entered = $this->assign('2031-03-16', $this->member);
        $this->tasks('+3 minutes');
        self::assertSame(['vidin'], array_column(FakePushService::shown(), 'device'), 'The question.');

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        $this->client->submit($this->get('/performances/'.$performance->getId())->filter('.answer-no form')->form(['reason' => 'Zdravnik ob 17h']));
        $this->client->submit($this->get('/performances/'.$yes->getId())->filter('.answer form')->first()->form());
        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->lead));
        $this->client->submit($this->get('/performances/'.$entered->getId())->filter('#people form')->eq(1)->form());
        self::assertSame(3, $this->rows('assignment', "answer <> 'asked'"));

        $this->tasks('+1 minute');
        $shown = FakePushService::shown();
        self::assertSame(['anin', 'janov'], $this->sorted(array_column($shown, 'device')), 'Every lead, and not the person who said it.');
        self::assertSame([
            'title' => 'Vida ne more: Nevihta',
            'text' => "14. 3. 2031, Gledališče Primer, Škofja Loka\nZdravnik ob 17h",
            'path' => '/performances/'.$performance->getId().'/people',
        ], array_diff_key($shown[0], ['device' => 1, 'tag' => 1]));
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown(), 'Once.');
        self::assertSame(0, $this->rows('assignment', 'answered_at IS NOT NULL AND answer_told_at IS NULL'));
    }

    /** Whoever puts themselves on the list knows. Everybody else hears of it. */
    public function testAssigningOneself(): void
    {
        $this->device($this->lead, 'anin');
        $this->device($this->member, 'vidin');
        $performance = $this->assign('2031-03-14', $this->member);
        $this->db()->executeStatement('DELETE FROM assignment');
        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->lead));
        $this->get('/performances/'.$performance->getId().'/people');
        $this->submit('form', [$this->lead->getId()->toRfc4122() => ['works' => '1'], $this->member->getId()->toRfc4122() => ['works' => '1']]);
        self::assertSame(2, $this->rows('assignment'));
        $this->tasks('+3 minutes');
        self::assertSame(['vidin'], array_column(FakePushService::shown(), 'device'));
        self::assertSame(0, $this->rows('assignment', 'announced_at IS NULL'));
    }

    // Shared calendars

    public function testWhoeverLeadsTheCrewHearsOfNewEvents(): void
    {
        $this->user('tine', ['jug' => CrewRole::Administrator]);
        $second = $this->user('maja', ['sever' => CrewRole::Administrator]);
        $this->device($this->lead, 'anin');
        $this->device($second, 'majin');
        $this->device($this->member, 'vidin');
        $first = "UID:a\nDTSTART:20310314T193000\nSUMMARY:Nevihta";
        $calendar = $this->sharedCalendar($this->em()->find(User::class, $this->lead->getId()) ?? $this->lead, 'sever', FakeCalendars::put('gostovanja', $first));
        $this->tasks();
        self::assertSame(
            [['majin', 'Ekipa Sever: 1 dogodek za pregled', 'Novo: Nevihta, 14. 3. 2031', '/calendar/incoming']],
            array_map(static fn (array $one): array => [$one['device'], $one['title'], $one['text'], $one['path']], FakePushService::shown()),
            'Ana has just added the calendar and sees what is in it.',
        );

        FakeCalendars::put('gostovanja', $first, "UID:b\nDTSTART:20310316T193000\nSUMMARY:Galeb", 'UID:c'."\nDTSTART:20310317T193000");
        $this->tasks('+16 minutes');
        $shown = FakePushService::shown();
        self::assertSame(['anin', 'majin'], $this->sorted(array_column($shown, 'device')));
        self::assertSame(['Ekipa Sever: 2 dogodka za pregled', "Novo: Galeb, 16. 3. 2031\nNovo: Brez naslova, 17. 3. 2031"], [$shown[0]['title'], $shown[0]['text']]);
        $this->tasks('+16 minutes');
        self::assertSame([], FakePushService::shown(), 'Once.');
        self::assertSame('Gostovanja', $calendar->getName());
    }

    // The command

    public function testTheCommandWaitsForTheDatabaseUpdate(): void
    {
        $this->device($this->member, 'telefon');
        $this->assign('2031-03-14', $this->member);
        $versions = $this->db()->fetchAllAssociative('SELECT * FROM doctrine_migration_versions ORDER BY version DESC LIMIT 1');
        $this->db()->executeStatement('DELETE FROM doctrine_migration_versions WHERE version = (SELECT max(version) FROM doctrine_migration_versions)');
        $this->forgetWhetherTheDatabaseIsCurrent();
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown());
        $this->db()->insert('doctrine_migration_versions', $versions[0]);
        $this->forgetWhetherTheDatabaseIsCurrent();
        $this->tasks();
        self::assertCount(1, FakePushService::shown());
    }

    private function forgetWhetherTheDatabaseIsCurrent(): void
    {
        static::getContainer()->get('cache.app')->clear();
        self::assertInstanceOf(DatabaseUpdate::class, static::getContainer()->get(DatabaseUpdate::class));
    }

    /** Nothing else on the site tells that notifications and shared calendars have stopped coming. */
    public function testAdministratorsReadThatTheTasksHaveStopped(): void
    {
        // As docker/entrypoint.sh says it where it starts them.
        $this->restartWith(['TASKS_LOOP' => 'true']);
        $this->tasks();
        $this->get('/healthz/tasks');
        self::assertResponseIsSuccessful();

        self::mockTime('+16 minutes');
        $this->get('/healthz/tasks');
        self::assertResponseStatusCodeSame(503);
        self::assertSame("tasks last ran at 2031-03-01T12:00:00+00:00\n", $this->client->getResponse()->getContent());
        $this->get('/healthz');
        self::assertResponseIsSuccessful('The pages themselves work, and the container is judged by those.');

        $this->signIn($this->user('skrbnik', ['sever' => CrewRole::Viewer], admin: true));
        $this->get('/venues');
        self::assertSelectorTextContains('main > .flash-error', 'Redna opravila stojijo: nazadnje so tekla 1. 3. 2031, 13:00.', 'In the time of the site, as everything a person reads.');
        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->lead));
        self::assertCount(0, $this->get('/venues')->filter('main > .flash-error'), 'Whoever leads a crew can do nothing about the server.');

        $this->tasks();
        $this->get('/healthz/tasks');
        self::assertResponseIsSuccessful();
    }

    /** What docker/entrypoint.sh does every minute. */
    private function tasks(string $later = '+0 minutes'): void
    {
        self::mockTime($later);
        $this->em()->clear();
        \assert(null !== static::$kernel);
        $command = new CommandTester(new Application(static::$kernel)->find('app:tasks'));
        self::assertSame(0, $command->execute([]), $command->getDisplay());
        self::assertSame(Clock::get()->now()->getTimestamp(), static::getContainer()->get(TaskWatch::class)->lastRan()?->getTimestamp(), 'Every run that worked leaves its time.');
        $this->em()->clear();
    }

    /** @return array{endpoint: string, public_key: string, auth_token: string} */
    private function device(User $user, string $name): array
    {
        $this->client->getCookieJar()->clear();
        $this->signIn($this->em()->find(User::class, $user->getId()) ?? $user);
        $device = FakePushService::device($name);
        $this->client->request('POST', '/notifications/on', [...$device, '_token' => $this->json('/notifications/key')['token']]);
        self::assertResponseStatusCodeSame(204);

        return $device;
    }

    private function assign(string $day, User $user, ?string $task = null): Performance
    {
        $show = $this->em()->find(Show::class, $this->show->getId());
        $venue = $this->em()->find(Venue::class, $this->venue->getId());
        $user = $this->em()->find(User::class, $user->getId());
        \assert(null !== $show && null !== $venue && null !== $user);
        $performance = $this->performance($show, $venue, $day);
        // Not by whoever sent the last request.
        static::getContainer()->get('security.token_storage')->setToken(null);
        $this->em()->persist(new Assignment($performance, $this->crew('sever'), $user, $task));
        $this->em()->flush();

        return $performance;
    }

    /** @return array<string, mixed> */
    private function json(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        /** @var array<string, mixed> $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $answer;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }
}
