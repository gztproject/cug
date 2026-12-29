<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ExternalCalendar;
use App\Enum\CalendarProblem;
use App\Enum\CrewRole;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** The page that says how the site itself is doing. */
final class StatusTest extends AppTestCase
{
    use ClockSensitiveTrait;

    public function testOnlyForWhoeverLooksAfterTheSite(): void
    {
        $this->signIn($this->user('nina', ['sever' => CrewRole::Administrator]));
        $this->get('/admin/status');
        self::assertResponseStatusCodeSame(403);

        // An administrator too, until the administrator view is on.
        $admin = $this->user('alma', admin: true);
        $this->signIn($admin);
        $this->get('/admin/status');
        self::assertResponseStatusCodeSame(403);

        $this->signInToAdminView($admin);
        $page = $this->get('/admin/status');
        self::assertResponseIsSuccessful();
        self::assertSame('Stanje', $page->filter('h1')->text());
        self::assertStringContainsString('Tu ne tečejo sama', $page->filter('#tasks')->text());
        self::assertStringContainsString('še ni bila narejena nobena', $page->filter('#backup')->text());
        self::assertStringContainsString('0 datotek', $page->filter('#room')->text());
        self::assertSame('Noben nima težav.', $page->filter('#calendars p')->text());
        self::assertStringContainsString('Ni nastavljena', $page->filter('#settings')->text());
        self::assertStringContainsString(\PHP_VERSION, $page->filter('#versions')->text());
        self::assertCount(0, $page->filter('main .flash-error'));
        self::assertCount(1, $this->get('/admin/user')->filter('a[href$="/admin/status"]'), 'It is in the menu of Administration.');
    }

    public function testItSaysWhatIsWrong(): void
    {
        $this->restartWith(['TASKS_LOOP' => 'true']);
        $admin = $this->user('alma', ['sever' => CrewRole::Administrator], admin: true);
        $venue = $this->venue($admin, 'sever', false);
        $this->attachment($venue, $admin, 'sever', false);
        $calendar = new ExternalCalendar($this->crew('sever'), new \DateTimeImmutable())->setName('Gostovanja');
        $calendar->markFailed(new \DateTimeImmutable(), CalendarProblem::NotFound);
        $this->em()->persist($calendar);
        $this->em()->flush();
        $data = static::getContainer()->getParameter('app.data_dir');
        touch($data.'/backup-made', time() - 9 * 86400);
        @unlink($data.'/tasks-ran');

        $this->signInToAdminView($admin);
        $page = $this->get('/admin/status');
        self::assertStringContainsString('Redna opravila še niso tekla', $page->filter('#tasks .flash-error')->text());
        self::assertSame('Od zadnje varnostne kopije je minilo več kot 8 dni.', $page->filter('#backup .flash-error')->text());
        self::assertStringContainsString('1 datoteka', $page->filter('#room')->text());
        $failing = $page->filter('#calendars li');
        self::assertCount(1, $failing);
        self::assertStringContainsString('Gostovanja, ekipa', $failing->text());
        self::assertStringContainsString('Na tem naslovu ni več koledarja', $failing->text());
        self::assertStringContainsString('Še nikoli prebran', $failing->text());

        // Both made and run: nothing is red any more.
        touch($data.'/backup-made');
        touch($data.'/tasks-ran');
        $page = $this->get('/admin/status');
        self::assertCount(0, $page->filter('#tasks .flash-error, #backup .flash-error'));
        self::assertStringContainsString('Zadnja je bila narejena', $page->filter('#backup')->text());
        self::assertStringContainsString('Nazadnje so tekla', $page->filter('#tasks')->text());
    }
}
