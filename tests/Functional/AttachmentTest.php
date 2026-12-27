<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\AttachmentKind;
use App\Enum\CrewRole;
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

final class AttachmentTest extends AppTestCase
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

    public function testANewUploadKeepsTheOlderRevision(): void
    {
        $file = $this->attachment($this->venue, $this->editor, 'sever', false);
        $path = '/files/'.$file->getId();

        $this->get($path);
        $this->submit('revision', ['note' => 'Cug 3 prestavljen'], ['file' => SampleFiles::upload('načrt b.pdf', SampleFiles::pdf('različica B'))]);
        self::assertResponseStatusCodeSame(303);

        $page = $this->get($path)->filter('main')->text();
        self::assertStringContainsString('Cug 3 prestavljen', $page);
        self::assertStringContainsString('načrt b.pdf', $page);
        self::assertSame(SampleFiles::pdf('različica A'), $this->download($path.'/1/download'));
        self::assertSame(SampleFiles::pdf('različica B'), $this->download($path.'/2/download'));
        self::assertSame(
            'attachment; filename=nacrt-b.pdf; filename*=utf-8\'\'na%C4%8Drt%20b.pdf',
            $this->client->getResponse()->headers->get('Content-Disposition'),
        );
        $this->get($path.'/3/download');
        self::assertResponseStatusCodeSame(404);
    }

    #[TestWith(['stran.html', '<html><script>alert(1)</script></html>'])]
    #[TestWith(['fotografija.jpg', '<html><script>alert(1)</script></html>'])]
    #[TestWith(['logotip.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'])]
    #[TestWith(['skripta.php', '<?php phpinfo();'])]
    #[TestWith(['predstava.wyg', "\x00\x01binary\xff"])]
    #[TestWith(['lazni.pdf', 'to sploh ni PDF'])]
    #[TestWith(['pokvarjena.heic', "\0\0\0\x18ftypheic\0\0\0\0mif1heicin nič več"])]
    public function testAnythingElseIsOnlyADownload(string $name, string $contents): void
    {
        $this->get('/venues/'.$this->venue->getId().'/files/new?kind=photo');
        $this->submit('attachment', [], ['files' => [SampleFiles::upload($name, $contents)]]);
        self::assertResponseStatusCodeSame(303);
        $file = $this->em()->getRepository(Attachment::class)->findOneBy([]);
        self::assertNotNull($file);

        foreach (['view', 'download'] as $mode) {
            self::assertSame($contents, $this->download('/files/'.$file->getId().'/1/'.$mode));
            $headers = $this->client->getResponse()->headers;
            self::assertSame('application/octet-stream', $headers->get('Content-Type'));
            self::assertStringStartsWith('attachment;', (string) $headers->get('Content-Disposition'));
            self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        }
        foreach (['thumbnail', 'large'] as $mode) {
            $this->get('/files/'.$file->getId().'/1/'.$mode);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testPhotosAndPdfsOpenInTheBrowser(): void
    {
        $photo = $this->attachment($this->venue, $this->editor, 'sever', false, 'Fotografija', SampleFiles::upload('a.jpg', SampleFiles::photo()));
        $plan = $this->attachment($this->venue, $this->editor, 'sever', false);

        foreach ([[$photo, 'view', 'image/jpeg'], [$photo, 'thumbnail', 'image/webp'], [$photo, 'large', 'image/webp'], [$plan, 'view', 'application/pdf']] as [$file, $mode, $type]) {
            $this->download('/files/'.$file->getId().'/1/'.$mode);
            $headers = $this->client->getResponse()->headers;
            self::assertSame($type, $headers->get('Content-Type'));
            self::assertStringStartsWith('inline;', (string) $headers->get('Content-Disposition'));
            self::assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        }
        self::assertStringContainsString('Izvirna datoteka', $this->get('/files/'.$photo->getId())->filter('.hint')->text());
    }

    public function testAHeicPhotoOpensAsAJpegAndDownloadsAsItIs(): void
    {
        $this->get('/venues/'.$this->venue->getId().'/files/new?kind=photo');
        $this->submit('attachment', [], ['files' => [SampleFiles::upload('IMG_0001.HEIC', SampleFiles::heic())]]);
        self::assertResponseStatusCodeSame(303);
        $file = $this->em()->getRepository(Attachment::class)->findOneBy([]);
        self::assertNotNull($file);
        $path = '/files/'.$file->getId();
        self::assertStringContainsString('v zapisu HEIC', $this->get($path)->filter('.hint')->text());

        $copy = static::getContainer()->get(FileStorage::class)->copyPath($file->getLatestRevision()->getStorageKey());
        self::assertNotNull($copy);
        // Copies are not in the backup, so a missing one is made again.
        foreach (['stored', 'missing'] as $case) {
            if ('missing' === $case) {
                unlink($copy);
            }
            self::assertStringStartsWith("\xFF\xD8", $this->download($path.'/1/view'));
            $headers = $this->client->getResponse()->headers;
            self::assertSame('image/jpeg', $headers->get('Content-Type'));
            self::assertSame('inline; filename=IMG-0001.jpg; filename*=utf-8\'\'IMG_0001.jpg', $headers->get('Content-Disposition'));
        }
        self::assertStringStartsWith('RIFF', $this->download($path.'/1/thumbnail'));
        self::assertSame(SampleFiles::heic(), $this->download($path.'/1/download'));
    }

    /** Photos from before the galleries only have a thumbnail, and nothing but the original is in a backup. */
    public function testAMissingLargeCopyIsMadeAgain(): void
    {
        $photo = $this->photo('Oder');
        $large = static::getContainer()->get(FileStorage::class)->largePath($photo->getLatestRevision()->getStorageKey());
        self::assertNotNull($large);
        unlink($large);

        self::assertStringStartsWith('RIFF', $this->download('/files/'.$photo->getId().'/1/large'));
        self::assertFileExists($large);
        self::assertSame([], glob($large.'.*'));
    }

    public function testTheGalleryGoesFromPhotoToPhoto(): void
    {
        $photos = array_map($this->photo(...), ['Oder 10', 'Oder 9', 'čelna lestev', 'Avla']);
        $this->attachment($this->venue, $this->editor, 'sever', false, 'Oder 9a');

        $page = $this->get('/venues/'.$this->venue->getId());
        self::assertSame(['Avla', 'čelna lestev', 'Oder 9', 'Oder 10'], $page->filter('.photos li')->each(static fn (Crawler $photo): string => $photo->text()));
        self::assertCount(1, $page->filter('#photos dialog'));
        self::assertSame('/files/'.$photos[3]->getId().'/1/large', $page->filter('.photos a')->first()->attr('data-large'));

        $seen = [];
        $page = $this->get('/files/'.$photos[3]->getId());
        self::assertCount(0, $page->filter('a[rel="prev"]'));
        while (true) {
            $seen[] = $page->filter('.photo-steps span')->text().' '.$page->filter('h1')->text();
            if (0 === $page->filter('a[rel="next"]')->count()) {
                break;
            }
            $page = $this->client->click($page->filter('a[rel="next"]')->link());
        }
        self::assertSame(['1 od 4 Avla', '2 od 4 čelna lestev', '3 od 4 Oder 9', '4 od 4 Oder 10'], $seen);
        self::assertSame('/files/'.$photos[1]->getId(), $page->filter('a[rel="prev"]')->attr('href'));
    }

    public function testTheGalleryLeavesOutWhatOneMayNotSee(): void
    {
        $shared = $this->photo('Avla', true);
        $this->photo('Zaodrje');
        $second = $this->photo('Balkon', true);
        $this->signIn($this->user('tine', ['jug' => CrewRole::Viewer]));

        $page = $this->get('/files/'.$shared->getId());
        self::assertSame('1 od 2', $page->filter('.photo-steps span')->text());
        self::assertSame('/files/'.$second->getId(), $page->filter('a[rel="next"]')->attr('href'));
        self::assertStringNotContainsString('Zaodrje', $this->get('/venues/'.$this->venue->getId())->filter('main')->html());
    }

    private function photo(string $title, bool $everyone = false): Attachment
    {
        $photo = $this->attachment($this->venue, $this->editor, 'sever', $everyone, $title, SampleFiles::upload('a.jpg', SampleFiles::photo()));
        $photo->setKind(AttachmentKind::Photo);
        $this->em()->flush();

        return $photo;
    }

    /** What assets/controllers/upload_controller.js relies on. */
    public function testUploadingByScript(): void
    {
        $page = '/venues/'.$this->venue->getId().'/files/new?kind=plan';
        $form = $this->get($page)->filter('form[name="attachment"]')->form();
        $headers = ['HTTP_X-Requested-With' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'];

        $this->client->request('POST', $page, $form->getPhpValues(), ['attachment' => ['files' => [SampleFiles::upload('a.pdf', SampleFiles::pdf())]]], $headers);
        self::assertResponseStatusCodeSame(201);
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['location' => '/venues/'.$this->venue->getId().'#files'], $answer);

        $this->client->request('POST', $page, $form->getPhpValues(), [], $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('error', (string) $this->client->getResponse()->getContent());
    }

    public function testATooLargeFileIsRefused(): void
    {
        $this->restartWith(['MAX_UPLOAD_MB' => '1']);
        $this->signIn($this->again($this->editor));
        $this->get('/venues/'.$this->venue->getId().'/files/new');
        $this->submit('attachment', [], ['files' => [SampleFiles::upload('velika.wyg', str_repeat('x', 1024 * 1024 + 1))]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(Attachment::class)->count());
    }

    private function download(string $path): string
    {
        // The test client keeps the output of file responses.
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->client->getInternalResponse()->getContent();
    }
}
