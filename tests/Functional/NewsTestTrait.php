<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Assignment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Service\TaskWatch;
use App\Tests\Support\FakePushService;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/** For tests of what people are told: devices that get notifications, work for somebody, and the regular tasks at a later time. */
trait NewsTestTrait
{
    use ClockSensitiveTrait;

    private Show $show;
    private Venue $venue;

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
