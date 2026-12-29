<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\AttachmentKind;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;

/** Sending a show or venue to somebody outside. */
final class LetterTest extends AppTestCase
{
    private User $vid;
    private Venue $venue;
    private Show $show;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restartWith(['MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'CUG <cug@example.org>']);
        $this->vid = $this->user('vid', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->vid, 'sever', true);
        $this->venue->setAddress('Izmišljena ulica 1')->setPhone('+386 1 000 00 00')->setEmail('tehnika@primer.example.org')->setAccess('Rampa je zadaj.')->setRemarks('Hišnik ima ključ.');
        $this->venue->getActiveSpaces()[0]->setStageWidth('10.50')->setPower('3 × 63 A');
        $this->show = $this->show($this->vid, 'sever', false);
        $this->show->setDescription('Traja 70 minut & ima <en> odmor.')->setRemarks('Interna opomba.');
        $this->em()->flush();
        $this->signIn($this->vid);
    }

    public function testARiderGoesToTheVenue(): void
    {
        $this->performance($this->show, $this->venue, new \DateTimeImmutable('+20 days')->format('Y-m-d'), problems: 'Zavesa se je zataknila.');
        $rider = $this->attachment($this->show, $this->vid, 'sever', false, 'Tehnični rider');
        $this->attachment($this->show, $this->vid, 'sever', false, 'Scenarij');

        $page = $this->get('/shows/'.$this->show->getId());
        $this->client->click($page->filter('.reach-row a[href$="/send"]')->link());
        $page = $this->client->getCrawler();
        self::assertSame(['tehnika@primer.example.org'], $page->filter('datalist option')->extract(['value']));
        self::assertSame(['description'], $page->filter('[name="letter[parts][]"][checked]')->extract(['value']));
        self::assertCount(0, $page->filter('[name="letter[files][]"][checked], [name="letter[contacts][]"][checked], [name="letter[agreed]"][checked]'));
        self::assertSelectorTextContains('.notice', 'Preden pošlješ');
        self::assertDoesNotMatchRegularExpression('/\bletter\.[a-z_]{3,}/', $page->filter('main')->text());

        $this->submit('letter', ['to' => 'tehnika@primer.example.org', 'note' => 'Se vidimo & <lep pozdrav>.', 'files' => [$rider->getId()->toRfc4122()], 'agreed' => '1']);

        self::assertResponseRedirects('/shows/'.$this->show->getId());
        $mail = $this->mail();
        self::assertSame(['tehnika@primer.example.org', '"CUG" <cug@example.org>', '"Vid" <vid@example.org>', '"Vid" <vid@example.org>'], [$mail->getTo()[0]->toString(), $mail->getFrom()[0]->toString(), $mail->getReplyTo()[0]->toString(), $mail->getCc()[0]->toString()]);
        self::assertSame('Izmišljena predstava, pošilja Vid', $mail->getSubject());
        self::assertSame(<<<'TXT'
            Pozdrav!

            Vid pošilja podatke o predstavi Izmišljena predstava.

            Vid sporoča:

            Se vidimo & <lep pozdrav>.

            IZMIŠLJENA PREDSTAVA
            Gledališče Izmislek

            Traja 70 minut & ima <en> odmor.

            PRILOŽENE DATOTEKE
            - Tehnični rider

            --
            Poslano iz aplikacije CUG. Vsebino pisma je izbral in zanjo odgovarja pošiljatelj: Vid, vid@example.org. Tja gre tudi tvoj odgovor.

            TXT, $mail->getTextBody());
        self::assertSame([['nacrt.pdf', SampleFiles::pdf()]], array_map(static fn ($file): array => [$file->getFilename(), $file->getBody()], $mail->getAttachments()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Poslano na tehnika@primer.example.org');
    }

    public function testThePageOfAPerformanceStartsWithItsVenue(): void
    {
        $performance = $this->performance($this->show, $this->venue, new \DateTimeImmutable('+20 days')->format('Y-m-d'));
        $other = $this->venue($this->vid, 'sever', true, 'Drugo gledališče')->setEmail('drugo@example.org');
        $this->em()->flush();
        $link = $this->get('/performances/'.$performance->getId())->filter('a[href*="/send?venue="]')->link();
        self::assertSame('tehnika@primer.example.org', $this->client->click($link)->filter('#letter_to')->attr('value'));

        // Not one that the show doesn't go to.
        self::assertNull($this->get('/shows/'.$this->show->getId().'/send?venue='.$other->getId())->filter('#letter_to')->attr('value'));
    }

    public function testAVenueGoesToAColleague(): void
    {
        $this->equipment($this->venue)->setLocation('Portal');
        $this->em()->flush();
        $person = $this->contact($this->vid, 'sever', false, $this->venue, 'Janez Izmišljeni');
        $person->setRemarks('Zamuja in ne mara telefonov.')->setEmail('janez@example.org');
        $this->em()->flush();
        $this->contact($this->vid, 'sever', false, $this->venue, 'Druga Oseba');

        $page = $this->get('/venues/'.$this->venue->getId().'/send');
        self::assertSame(['access', 'stage', 'equipment'], $page->filter('[name="letter[parts][]"][checked]')->extract(['value']));
        $this->submit('letter', ['to' => 'zunanji@example.org', 'contacts' => [$this->linkOf($person)], 'agreed' => '1']);

        self::assertSame(<<<'TXT'
            Pozdrav!

            Vid pošilja podatke o prizorišču Gledališče Primer.

            GLEDALIŠČE PRIMER
            Izmišljena ulica 1, Škofja Loka, Slovenija
            +386 1 000 00 00
            tehnika@primer.example.org

            DOSTOP IN RAZKLADANJE
            Rampa je zadaj.

            ODER
            Širina: 10,5 m
            Elektrika: 3 × 63 A

            OPREMA
            - 12 × ETC Source Four 26°, Portal

            KONTAKTI
            - Janez Izmišljeni, Hišni tehnik, +386 40 000 111, janez@example.org

            --
            Poslano iz aplikacije CUG. Vsebino pisma je izbral in zanjo odgovarja pošiljatelj: Vid, vid@example.org. Tja gre tudi tvoj odgovor.
            Kontakte uporabi samo za to delo in jih ne posreduj naprej.

            TXT, $this->mail()->getTextBody());
        self::assertSame([], $this->mail()->getAttachments());
    }

    public function testInEnglishWithoutACopy(): void
    {
        $this->get('/venues/'.$this->venue->getId().'/send');
        $this->sendWithout('copy', ['to' => 'zunanji@example.org', 'language' => 'en', 'agreed' => '1']);

        $mail = $this->mail();
        self::assertSame('Gledališče Primer, sent by Vid', $mail->getSubject());
        self::assertStringContainsString("Slovenia\n", (string) $mail->getTextBody());
        self::assertStringContainsString("Width: 10.5 m\n", (string) $mail->getTextBody());
        self::assertSame([], $mail->getCc());
        // The site itself stays in the language of whoever sends.
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Gledališče Primer');
        self::assertSelectorTextContains('.flash', 'Poslano na');
    }

    public function testComingPerformancesGoWithoutPeopleAndProblems(): void
    {
        $day = new \DateTimeImmutable('+20 days');
        $this->performance($this->show, $this->venue, $day->format('Y-m-d'), problems: 'Zavesa se je zataknila.')->setNotes('Kombi vozi Vid.');
        $this->performance($this->show, $this->venue, '2020-03-12');
        $this->em()->flush();
        $this->get('/shows/'.$this->show->getId().'/send');
        $this->submit('letter', ['to' => 'zunanji@example.org', 'parts' => ['description', 'performances'], 'agreed' => '1']);

        $text = (string) $this->mail()->getTextBody();
        self::assertStringContainsString("\n- ".$day->format('j. n. Y').": Gledališče Primer, Škofja Loka\n", $text);
        foreach (['2020', 'Zavesa', 'Kombi', 'Interna'] as $kept) {
            self::assertStringNotContainsString($kept, $text);
        }
    }

    /** Phones write into a photo where it was taken. */
    public function testAPhotoGoesWithoutItsPlace(): void
    {
        $contents = SampleFiles::photo();
        self::assertStringContainsString('Exif', $contents);
        $photo = $this->attachment($this->venue, $this->vid, 'sever', true, 'Rampa', SampleFiles::upload('IMG_1.png.jpg', $contents));
        $photo->setKind(AttachmentKind::Photo);
        $this->em()->flush();
        $this->get('/venues/'.$this->venue->getId().'/send');
        $this->submit('letter', ['to' => 'zunanji@example.org', 'files' => [$photo->getId()->toRfc4122()], 'agreed' => '1']);

        [$file] = $this->mail()->getAttachments();
        self::assertSame(['IMG_1.png.jpg', 'image', 'jpeg'], [$file->getFilename(), $file->getMediaType(), $file->getMediaSubtype()]);
        self::assertStringStartsWith("\xFF\xD8", $file->getBody());
        self::assertStringNotContainsString('Exif', $file->getBody());
        self::assertSame([80, 40], \array_slice((array) getimagesizefromstring($file->getBody()), 0, 2));
    }

    public function testNobodySendsWhatTheyDoNotSee(): void
    {
        $tine = $this->user('tine', ['jug' => CrewRole::Editor]);
        $hidden = $this->attachment($this->venue, $this->vid, 'sever', false, 'Skrita datoteka');
        $person = $this->contact($this->vid, 'sever', false, $this->venue, 'Skrita Oseba');
        $this->signIn($tine);

        $this->get('/shows/'.$this->show->getId().'/send');
        self::assertResponseStatusCodeSame(404);
        $page = $this->get('/venues/'.$this->venue->getId().'/send');
        self::assertStringNotContainsString('Skrit', $page->text());
        self::assertCount(0, $page->filter('[name="letter[files][]"], [name="letter[contacts][]"]'));
        $this->submit('letter', ['to' => 'zunanji@example.org', 'files' => [$hidden->getId()->toRfc4122()], 'contacts' => [$this->linkOf($person)], 'agreed' => '1']);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    /** @param array<string, mixed> $values */
    #[TestWith([[], 'Potrdi, da smeš te podatke deliti.', 'agreed'])]
    #[TestWith([['to' => 'nekdo'], 'ni veljaven e-poštni naslov.'])]
    #[TestWith([['to' => 'a..b@example.org'], 'ni veljaven e-poštni naslov.'])]
    #[TestWith([['note' => 'Poglej www.evil.example.org'], 'Brez spletnih naslovov'])]
    #[TestWith([[], 'Izberi, kaj naj gre v pismo.', 'parts'])]
    public function testWhatIsRefused(array $values, string $message, string $missing = ''): void
    {
        $this->get('/shows/'.$this->show->getId().'/send');
        $this->sendWithout($missing, $values + ['to' => 'zunanji@example.org', 'agreed' => '1']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, implode(' ', $this->client->getCrawler()->filter('.form-error')->each(static fn (Crawler $error): string => $error->text())));
        self::assertEmailCount(0);
        self::assertSame(0, $this->rows('activity_entry', "action = 'sent'"));
    }

    public function testFilesHaveALimit(): void
    {
        $files = [$this->attachment($this->show, $this->vid, 'sever', false, 'Prvi'), $this->attachment($this->show, $this->vid, 'sever', false, 'Drugi'), $this->attachment($this->show, $this->vid, 'sever', false, 'Ogromen')];
        $this->db()->executeStatement('UPDATE attachment_revision SET size = 8000000');
        $this->db()->executeStatement('UPDATE attachment_revision SET size = 80000000 WHERE attachment_id = :id', ['id' => $files[2]->getId()->toRfc4122()]);
        $this->em()->clear();
        $page = $this->get('/shows/'.$this->show->getId().'/send');
        self::assertSame([$files[2]->getId()->toRfc4122()], $page->filter('[name="letter[files][]"][disabled]')->extract(['value']));
        self::assertStringContainsString('80 MB, prevelika za pismo', $page->filter('#letter_files')->text());

        $this->submit('letter', ['to' => 'zunanji@example.org', 'files' => array_map(static fn (Attachment $file): string => $file->getId()->toRfc4122(), \array_slice($files, 0, 2)), 'agreed' => '1']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'večje od 15 MB');
        self::assertEmailCount(0);
    }

    /** The log says that something left, but not where to. A label is only there for what everyone sees. */
    public function testItIsNotedWhoSentWhat(): void
    {
        foreach (['/venues/'.$this->venue->getId(), '/shows/'.$this->show->getId()] as $path) {
            $this->get($path.'/send');
            $this->submit('letter', ['to' => 'zunanji@example.org', 'agreed' => '1']);
            self::assertResponseStatusCodeSame(303);
        }
        self::assertSame(['Show:', 'Venue:Gledališče Primer'], $this->column("SELECT subject_type || ':' || COALESCE(subject_label, '') FROM activity_entry WHERE action = 'sent' ORDER BY 1"));
        self::assertSame(2, $this->rows('activity_entry', "action = 'sent' AND actor_id = :user", ['user' => $this->vid->getUserIdentifier()]));
        self::assertSame([], $this->column("SELECT id FROM activity_entry WHERE CAST(ROW(subject_label, changed_fields) AS text) LIKE '%zunanji%'"));
    }

    public function testNobodyMailsHalfTheTown(): void
    {
        for ($sent = 0; $sent < 20; ++$sent) {
            $this->get('/venues/'.$this->venue->getId().'/send');
            $this->submit('letter', ['to' => 'zunanji@example.org', 'agreed' => '1']);
            self::assertResponseStatusCodeSame(303);
        }
        $this->get('/venues/'.$this->venue->getId().'/send');
        $this->submit('letter', ['to' => 'zunanji@example.org', 'agreed' => '1']);
        self::assertResponseStatusCodeSame(429);
    }

    public function testWhenTheMailServerIsGoneNothingIsLost(): void
    {
        $this->restartWith(['MAILER_DSN' => 'smtp://127.0.0.1:1', 'MAIL_FROM' => 'cug@example.org']);
        $this->signIn($this->again($this->vid));
        $this->get('/venues/'.$this->venue->getId().'/send');
        $page = $this->submit('letter', ['to' => 'zunanji@example.org', 'note' => 'Dolgo sporočilo.', 'agreed' => '1']);

        self::assertResponseStatusCodeSame(503);
        self::assertSelectorTextContains('.flash-error', 'Pismo ni bilo poslano');
        self::assertSame('Dolgo sporočilo.', $page->filter('#letter_note')->text());
        self::assertSame(0, $this->rows('activity_entry', "action = 'sent'"));
    }

    public function testWithoutMailThePageSaysSo(): void
    {
        $performance = $this->performance($this->show, $this->venue, new \DateTimeImmutable('+20 days')->format('Y-m-d'));
        $pages = ['/venues/'.$this->venue->getId(), '/shows/'.$this->show->getId(), '/performances/'.$performance->getId()];
        foreach ($pages as $path) {
            self::assertCount(1, $this->get($path)->filter('.reach-row a[href*="/send"]'), $path);
        }

        $this->restartWith(['MAILER_DSN' => 'null://null', 'MAIL_FROM' => '']);
        $this->signIn($this->again($this->vid));
        foreach ($pages as $path) {
            self::assertCount(0, $this->get($path)->filter('a[href*="/send"]'), 'A button that only leads to "not yet": '.$path);
        }
        $page = $this->get('/venues/'.$this->venue->getId().'/send');
        self::assertCount(0, $page->filter('form[name="letter"]'));
        self::assertSelectorTextContains('.notice', 'še ne more pošiljati pošte');

        // Whoever can set the mail up still finds the way to what is missing.
        $this->client->getCookieJar()->clear();
        $this->signIn($this->user('skrbnik', ['sever' => CrewRole::Viewer], admin: true));
        foreach ($pages as $path) {
            self::assertCount(1, $this->get($path)->filter('.reach-row a[href*="/send"]'), $path);
        }
    }

    /**
     * With one field left out, as browsers do with boxes that aren't ticked.
     *
     * @param array<string, mixed> $values
     */
    private function sendWithout(string $field, array $values): void
    {
        $form = $this->client->getCrawler()->filter('form[name="letter"]')->form();
        $current = $form->getPhpValues()['letter'];
        \assert(\is_array($current));
        $this->client->request('POST', $form->getUri(), ['letter' => array_diff_key([...$current, ...$values], [$field => true])]);
    }

    private function mail(): Email
    {
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);

        return $mail;
    }

    private function linkOf(Contact $contact): string
    {
        $id = $this->db()->fetchOne('SELECT id FROM venue_contact WHERE contact_id = :id', ['id' => $contact->getId()->toRfc4122()]);
        \assert(\is_string($id));

        return $id;
    }
}
