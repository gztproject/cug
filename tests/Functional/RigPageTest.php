<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleRigs;
use App\Tests\Support\SampleVenueFile;

/** Rigs from MVR files, as the page of the file shows them and next to a patch. */
final class RigPageTest extends AppTestCase
{
    private User $editor;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true);
        $this->signIn($this->editor);
    }

    public function testThePageDrawsTheRigAndListsItsLights(): void
    {
        $page = $this->get('/files/'.$this->rig(SampleRigs::hall())->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', '4 naprave, univerzi 1, 2');
        self::assertCount(2, $page->filter('svg.rig-view'));
        self::assertCount(4, $page->filter('svg.rig-view')->first()->filter('circle'));
        self::assertSame(['1 Profil 1 Profil 750, Osnovni, Prvi cug, višina 5 m 1 1univerza 1, naslov 1', '2 Profil 2 Profil 750, Osnovni, Prvi cug, višina 5 m 1 25univerza 1, naslov 25', '11 Talna Profil 750, Osnovni, Luči, višina 0,2 m 2 1univerza 2, naslov 1', 'Brez vsega Profil 750, Osnovni, Luči, višina 4,5 m'],
            $page->filter('.rig-fixtures tbody tr')->each(static fn ($row): string => (string) preg_replace('/\s+/', ' ', trim($row->text()))));

        $viewer = json_decode((string) $page->filter('[data-controller="rig"]')->attr('data-rig-rig-value'), true);
        self::assertIsArray($viewer);
        self::assertSame(['Luči', 'Oder'], $viewer['layers']);
        self::assertIsArray($viewer['fixtures']);
        self::assertCount(4, $viewer['fixtures']);
        self::assertSame('attachment', strtok((string) $this->client->getResponse()->headers->get('Content-Disposition', 'attachment'), ';'));
    }

    public function testNothingFromTheFileBecomesMarkup(): void
    {
        $bad = '&lt;script&gt;alert(1)&lt;/script&gt;&quot; onload=&quot;x';
        $page = $this->get('/files/'.$this->rig(SampleRigs::rig(SampleRigs::layer($bad, SampleRigs::fixture($bad, $bad, '1', [0, 0, 0]), SampleRigs::object($bad, 'a.glb', [0, 0, 0])), ['a.glb' => SampleRigs::glb([0, 0, 0], [1, 1, 1])]))->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('main script, [onload]'));
        self::assertSelectorTextContains('.rig-fixtures', '<script>alert(1)</script>');
    }

    public function testAFileThatIsNoRigStaysADownload(): void
    {
        $file = $this->rig('to ni arhiv');
        $other = $this->attachment($this->venue, $this->editor, 'sever', true);
        $page = $this->get('/files/'.$file->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'To ni veljavna datoteka MVR');
        self::assertCount(0, $page->filter('svg.rig-view'));
        self::assertGreaterThan(0, $page->filter('a.button-primary')->count());
        $this->get('/files/'.$file->getId().'/patch');
        self::assertSelectorTextContains('main', 'To ni veljavna datoteka MVR');

        self::assertCount(0, $this->get('/files/'.$other->getId())->filter('#rig'));
        $this->get('/files/'.$other->getId().'/patch');
        self::assertResponseStatusCodeSame(404);
    }

    public function testComparesWithThePatchesOfTheVenue(): void
    {
        $rig = $this->rig(SampleRigs::rig(SampleRigs::layer('A', SampleRigs::fixture('7', 'Par 1', '1', [0, 0, 0]), SampleRigs::fixture('11', 'Spot', '1.40', [0, 0, 0]), SampleRigs::fixture('99', 'Nova', '3.1', [0, 0, 0]))));
        $this->get('/files/'.$rig->getId().'/patch');
        self::assertSelectorTextContains('main', 'Tu še ni patcha');

        $this->patch($this->venue, $this->editor, 'sever', false);
        $page = $this->get('/files/'.$rig->getId().'/patch');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.lead', '1 naprava se ujema.');
        $sections = $page->filter('main section')->each(static fn ($section): array => [trim($section->filter('h2')->text()), $section->filter('tbody tr')->each(static fn ($row): string => (string) preg_replace('/\s+/', ' ', trim($row->text())))]);
        self::assertSame([
            ['Drug naslov 1', ['11 Spot Profil 750 1.40 1.33']],
            ['Samo v rigu 1', ['99 Nova Profil 750 3.1']],
            ['Samo v patchu 2', ['Par 2 RGBW 1.5', '21 Žarek levo Izmislek Žarek 2.101']],
        ], $sections);
    }

    public function testAShowOffersThePatchesOfItsVenues(): void
    {
        $show = $this->show($this->editor, 'sever', false);
        $this->performance($show, $this->venue);
        $this->performance($show, $this->venue, '2026-03-13');
        $this->patch($this->venue, $this->editor, 'sever', false);
        $this->patch($this->venue($this->editor, 'sever', true, 'Druga dvorana'), $this->editor, 'sever', false, 'Drugi patch');
        $rig = $this->attachment($show, $this->editor, 'sever', false, 'Rig', SampleFiles::upload('rig.mvr', SampleRigs::hall()));
        self::assertSame(['Hišni rig, Gledališče Primer'], $this->get('/files/'.$rig->getId().'/patch')->filter('option')->each(static fn ($option): string => $option->text()));
    }

    public function testPatchesOfAnotherCrewStayTheirs(): void
    {
        $other = $this->user('drago', ['jug' => CrewRole::Editor]);
        $hidden = $this->patch($this->venue, $other, 'jug', false, 'Tuji patch');
        $rig = $this->rig(SampleRigs::hall());
        $private = $this->attachment($this->venue, $other, 'jug', false, 'Tuji rig', SampleFiles::upload('rig.mvr', SampleRigs::hall()));
        self::assertStringNotContainsString('Tuji patch', $this->get('/files/'.$rig->getId().'/patch')->text());
        $this->get('/files/'.$rig->getId().'/patch?patch='.$hidden->getId());
        self::assertResponseStatusCodeSame(404);

        $this->get('/files/'.$private->getId().'/patch');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAPatchThatCantBeReadIsSaid(): void
    {
        $this->patch($this->venue, $this->editor, 'sever', false, contents: SampleVenueFile::json(changes: ['version' => 9]));
        $this->get('/files/'.$this->rig(SampleRigs::hall())->getId().'/patch');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'v novejši obliki');
    }

    private function rig(string $contents): Attachment
    {
        return $this->attachment($this->venue, $this->editor, 'sever', false, 'Rig', SampleFiles::upload('rig.mvr', $contents));
    }
}
