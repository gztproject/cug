<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AppRelease\AppReleases;
use App\Entity\AppRelease;
use App\Enum\CrewRole;
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** The page about Unbound 512, and the APK that administrators put there by hand. */
final class UnboundTest extends AppTestCase
{
    public function testAnAdministratorAddsAVersionAndEverybodyGetsIt(): void
    {
        $viewer = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->signInToAdminView($this->user('alma', admin: true));
        $file = SampleFiles::apk('beta 2');

        $this->get('/admin/unbound512');
        $this->submit('app_release', ['note' => "Patchi iz CUG.\nNovo <b>okno</b>."], ['file' => SampleFiles::upload('unbound512-0.1.0-beta.2 (1).apk', $file)]);
        self::assertResponseRedirects('/admin/unbound512');
        $row = $this->get('/admin/unbound512')->filter('.contact-row')->text();
        self::assertStringContainsString('0.1.0-beta.2', $row);
        self::assertStringContainsString('na strani za prenos', $row);
        self::assertStringContainsString(hash('sha256', $file), $row);
        self::assertSame([['published', 'Unbound 512 0.1.0-beta.2']], $this->db()->fetchAllNumeric("SELECT action, subject_label FROM activity_entry WHERE subject_type = 'AppRelease'"));

        $this->signIn($viewer);
        $page = $this->get('/unbound512');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#android', 'Za Android jo preneseš tu. Na iPhone in iPad pride prek TestFlighta, s povabilom.');
        self::assertSelectorExists('#android a[href="#iphone"]');
        self::assertSelectorTextContains('.notice', 'To je beta');
        self::assertSelectorTextContains('#android', 'Različica 0.1.0-beta.2');
        self::assertSelectorTextContains('#android', 'Novo <b>okno</b>.');
        self::assertSelectorTextContains('#install', 'http://localhost');

        $this->client->click($page->filter('#android a.button')->link());
        $response = $this->client->getResponse();
        self::assertSame('application/vnd.android.package-archive', $response->headers->get('Content-Type'));
        self::assertStringEndsWith("filename*=utf-8''unbound512-0.1.0-beta.2.apk", (string) $response->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame($file, $this->client->getInternalResponse()->getContent());
    }

    public function testTheNewestIsOfferedAndTheOneBeforeItWhenThatIsDeleted(): void
    {
        $admin = $this->user('alma', admin: true);
        $older = $this->release('0.1.0-beta.2');
        $newer = $this->release('0.1.0-beta.10');
        $this->db()->executeStatement("UPDATE app_release SET created_at = created_at - INTERVAL '1 day' WHERE version = '0.1.0-beta.2'");
        $path = static::getContainer()->get(FileStorage::class)->path($newer->getStorageKey());
        $this->signInToAdminView($admin);
        $this->get('/unbound512');
        self::assertSelectorTextContains('#android', '0.1.0-beta.10');

        $this->get('/admin/unbound512/'.$newer->getId().'/delete');
        self::assertFileExists($path);
        $this->client->submitForm('Trajno izbriši');
        self::assertResponseRedirects('/admin/unbound512');
        self::assertFileDoesNotExist($path);
        $this->get('/unbound512');
        self::assertSelectorTextContains('#android', $older->getVersion());
    }

    public function testWithoutAFileItOnlyTellsWhatTheAppIs(): void
    {
        $this->signIn($this->user('vida', ['sever' => CrewRole::Viewer]));

        $page = $this->get('/unbound512');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#android', 'Datoteke za prenos tu še ni.');
        self::assertCount(0, $page->filter('#install, #android a.button'));
        $this->get('/unbound512/android');
        self::assertResponseStatusCodeSame(404);
    }

    public function testItSaysHowToGetTheAppOnAnIphone(): void
    {
        $viewer = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->signIn($viewer);
        $page = $this->get('/unbound512');
        $section = $page->filter('#iphone');

        // Also where there is no file for Android: the two have nothing to do with each other.
        self::assertSelectorNotExists('#install');
        self::assertSame('iPhone in iPad', $section->filter('h2')->text());
        self::assertStringContainsString('prek TestFlighta', $section->text());
        self::assertSelectorTextContains('#iphone .notice', 'Na iPhonu je še nihče ni preizkusil');
        $steps = $section->filter('ol > li');
        self::assertCount(6, $steps);
        self::assertStringContainsString('pritisni »View in TestFlight«', $steps->eq(2)->text());
        // The last step is the one that belongs to this site: its own address.
        self::assertStringContainsString('vpiši naslov http://localhost in se prijavi', $steps->last()->text());
        // An invitation is asked for here. Nobody's address and no link of Apple's is on the page.
        self::assertSame('/ideas/new?page=/unbound512', urldecode((string) $steps->first()->filter('a')->attr('href')));
        self::assertCount(1, $section->filter('a'));
        self::assertStringNotContainsString('@', $section->text());
        self::assertStringNotContainsString('testflight.apple.com', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('unbound.', $section->text(), 'Every text is there in Slovenian.');

        // And in English, with the words of the iPhone as they are there.
        $viewer->setLocale('en');
        $this->em()->flush();
        $section = $this->get('/unbound512')->filter('#iphone');
        self::assertSame('iPhone and iPad', $section->filter('h2')->text());
        self::assertStringContainsString('press “Accept” and then “Install”', $section->filter('ol > li')->eq(3)->text());
        self::assertStringNotContainsString('unbound.', $section->text());
    }

    public function testNobodyGetsItWithoutSigningIn(): void
    {
        $this->release('0.1.0');
        foreach (['/unbound512', '/unbound512/android'] as $path) {
            $this->get($path);
            self::assertResponseRedirects('http://localhost/login');
        }
    }

    public function testWhateverIsNotAVersionOfTheAppIsRefused(): void
    {
        $this->release('0.1.0');
        $this->signInToAdminView($this->user('alma', admin: true));
        $apk = SampleFiles::apk();
        foreach ([
            ['unbound512-0.2.0.apk', SampleFiles::pdf(), '', 'To ni datoteka APK.'],
            ['unbound512-0.2.0.zip', $apk, '', 'To ni datoteka APK.'],
            ['unbound512.apk', $apk, '', 'V imenu datoteke ni različice.'],
            ['unbound512.apk', $apk, 'nova', 'Različica naj bo takšna kot'],
            ['unbound512.apk', $apk, "0.2.0\r\nX: y", 'Različica naj bo takšna kot'],
            ['unbound512-0.1.0.apk', $apk, '', 'Različica 0.1.0 je že tu.'],
        ] as [$name, $contents, $version, $message]) {
            $this->get('/admin/unbound512');
            $this->submit('app_release', ['version' => $version], ['file' => SampleFiles::upload($name, $contents)]);
            self::assertResponseStatusCodeSame(422, $name);
            self::assertSelectorTextContains('form[name=app_release]', $message);
        }
        self::assertSame(1, $this->rows('app_release'));

        // As upload_controller.js sends it.
        $this->client->request('POST', '/admin/unbound512', files: ['app_release' => ['file' => SampleFiles::upload('a.apk', 'x')]], server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('error', (string) $this->client->getResponse()->getContent());
    }

    public function testItsFileIsCheckedAlsoBeforeTheTablesAreUpdated(): void
    {
        $release = $this->release('0.1.0');
        self::assertSame([0, '1 files checked, 0 missing or changed'], $this->verify());
        unlink(static::getContainer()->get(FileStorage::class)->path($release->getStorageKey()));
        self::assertSame([1, '1 files checked, 1 missing or changed'], $this->verify());

        // A backup from before there were any, as scripts/restore.sh puts it back.
        $this->db()->executeStatement('DROP TABLE app_release');
        self::assertSame([0, '0 files checked, 0 missing or changed'], $this->verify());
    }

    private function release(string $version): AppRelease
    {
        return static::getContainer()->get(AppReleases::class)->add($version, SampleFiles::upload('unbound512.apk', SampleFiles::apk($version)));
    }

    /** @return array{int, string} */
    private function verify(): array
    {
        $command = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:files:verify'));
        $code = $command->execute([]);
        $lines = array_filter(explode("\n", $command->getDisplay()));

        // Other tests may have left stray files behind.
        if (1 !== preg_match('/^(\d+ files checked, \d+ missing or changed), \d+ stray/', trim((string) end($lines)), $found)) {
            self::fail($command->getDisplay());
        }

        return [$code, $found[1]];
    }
}
