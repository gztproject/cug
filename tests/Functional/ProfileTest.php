<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;
use Symfony\Component\Mime\Email;

/** What somebody changes about themselves, and what they take along to their phone. */
final class ProfileTest extends AppTestCase
{
    public function testNameAndLanguageAreOnesOwnToChange(): void
    {
        $user = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->signIn($user);

        $page = $this->get('/account');
        self::assertSame(['Slovenščina', 'English'], $page->filter('#profile_locale option')->each(static fn ($option): string => $option->text()));
        $this->submit('profile', ['name' => 'Vida Nova', 'locale' => 'en']);
        self::assertResponseRedirects('/account');
        self::assertSame('en', $this->client->followRedirect()->filter('html')->attr('lang'));
        self::assertSelectorTextContains('h1', 'Vida Nova');
        self::assertSame(1, $this->rows('app_user', "name = 'Vida Nova' AND locale = 'en' AND email = 'vida@example.org'"));

        $this->submit('profile', ['name' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->rows('app_user', "name = 'Vida Nova'"), 'A mistake leaves the account as it was.');
    }

    /** Or whoever finds a phone unlocked makes the account theirs, with a sign-in link sent to the new address. */
    public function testANewAddressTakesThePassword(): void
    {
        $this->user('jan', ['sever' => CrewRole::Viewer]);
        $this->signIn($this->user('vida', ['sever' => CrewRole::Viewer]));
        $this->get('/account');

        $page = $this->submit('profile', ['email' => 'nova@example.org']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Geslo ni pravo.', $page->filter('#details .form-error')->text());
        $this->submit('profile', ['email' => 'nova@example.org', 'current' => 'napačno geslo']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->rows('app_user', "email = 'vida@example.org'"));

        $page = $this->submit('profile', ['email' => 'Jan@Example.org', 'current' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('že uporablja drug račun', $page->filter('#details .form-error')->text());

        $this->submit('profile', ['email' => ' Nova@Example.org ', 'current' => self::PASSWORD]);
        self::assertResponseRedirects('/account');
        self::assertSame(1, $this->rows('app_user', "email = 'nova@example.org' AND name = 'Vida'"));
        self::assertSelectorTextContains('.person-head', 'nova@example.org', (string) $this->client->followRedirect()->text());
    }

    /** Whoever takes an account over changes its address first. The person it belongs to should hear of that. */
    public function testTheOldAddressHearsOfANewOne(): void
    {
        $this->restartWith(['MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'CUG <cug@example.org>']);
        $this->signIn($this->user('vida', ['sever' => CrewRole::Viewer]));
        $this->get('/account');
        $this->submit('profile', ['name' => 'Vida Nova']);
        self::assertResponseRedirects('/account');
        self::assertEmailCount(0, message: 'Only for the address.');

        $this->client->followRedirect();
        $this->submit('profile', ['email' => 'nova@example.org', 'current' => self::PASSWORD]);
        self::assertResponseRedirects('/account');
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('No letter.');
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame(['vida@example.org'], array_map(static fn ($to): string => $to->getAddress(), $mail->getTo()));
        self::assertSame('E-poštni naslov tvojega računa v CUG-u je spremenjen', $mail->getSubject());
        self::assertStringContainsString('Novi naslov je nova@example.org.', (string) $mail->getTextBody());
        self::assertStringContainsString('nekdo drug je v tvojem računu', (string) $mail->getTextBody());
    }

    /** The identity provider writes name and address anew at every sign-in. */
    public function testWhatComesFromTheProviderIsChangedThere(): void
    {
        $user = $this->user('vida', ['sever' => CrewRole::Viewer], password: false);
        $user->linkOidc('https://sso.example.org', 'vida-1');
        $this->em()->flush();
        $this->restartWith(['OIDC_ENABLED' => 'true', 'OIDC_LABEL' => 'Primer SSO']);
        $this->signIn($this->again($user));

        $page = $this->get('/account');
        self::assertCount(0, $page->filter('#profile_name, #profile_email, #profile_current'));
        self::assertStringContainsString('Primer SSO', $page->filter('#details')->text());
        $this->client->request('POST', '/account', ['profile' => ['name' => 'Kdo drug', 'email' => 'drug@example.org', 'locale' => 'en', '_token' => $page->filter('#profile__token')->attr('value')]]);
        self::assertSame(1, $this->rows('app_user', "name = 'Vida' AND email = 'vida@example.org'"));
    }

    public function testAContactGoesIntoThePhonesOwnList(): void
    {
        $lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $venue = $this->venue($lead, 'sever', true);
        $contact = $this->contact($lead, 'sever', false, $venue, 'Marko Izmišljen Novak');
        $contact->setPhone('+386 40 000 111')->setEmail('marko@example.org')->setOrganisation('Gledališče Primer')->setRemarks('Ne kliči pred deseto.');
        $this->em()->flush();
        $this->signIn($lead);

        $page = $this->get('/contacts/'.$contact->getId());
        $this->client->click($page->filter('a[href$="/card"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('text/vcard; charset=utf-8', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('marko-izmisljen-novak.vcf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $card = (string) $this->client->getResponse()->getContent();
        foreach (['VERSION:3.0', 'FN:Marko Izmišljen Novak', 'N:Novak;Marko Izmišljen;;;', 'ORG:Gledališče Primer', 'TEL;TYPE=CELL:+386 40 000 111', 'EMAIL:marko@example.org'] as $line) {
            self::assertStringContainsString($line."\r\n", $card);
        }
        self::assertStringNotContainsString('deseto', $card, 'What the crew noted about somebody stays here.');

        $this->client->getCookieJar()->clear();
        $this->signIn($this->user('tuj', ['jug' => CrewRole::Viewer]));
        $this->get('/contacts/'.$contact->getId().'/card');
        self::assertResponseStatusCodeSame(404);
    }

    public function testOnePerformanceGoesIntoACalendar(): void
    {
        $lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $venue = $this->venue($lead, 'sever', true);
        $performance = $this->performance($this->show($lead, 'sever', false, 'Nevihta'), $venue, '2031-05-12');
        $performance->setCallTime(new \DateTimeImmutable('1970-01-01 14:00', new \DateTimeZone('UTC')))->setEndTime(new \DateTimeImmutable('1970-01-01 22:00', new \DateTimeZone('UTC')));
        $this->em()->flush();
        $this->signIn($lead);

        $page = $this->get('/performances/'.$performance->getId());
        $this->client->click($page->filter('.reach-row a[href$="/date.ics"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('text/calendar; charset=utf-8', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('nevihta-2031-05-12.ics', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $file = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString("SUMMARY:Nevihta\r\n", $file);
        self::assertStringContainsString("DTSTART;VALUE=DATE:20310512\r\n", $file, 'Without the calendar there are only days.');
        self::assertStringNotContainsString('14:00', $file);

        $this->crew('sever')->setCalendarEnabled(true);
        $this->em()->flush();
        $this->get('/performances/'.$performance->getId().'/date.ics');
        $file = (string) $this->client->getResponse()->getContent();
        self::assertMatchesRegularExpression('/DTSTART:20310512T1[0-4]0000Z\r\n/', $file);
        self::assertStringContainsString('zbor 14:00', $file);
        self::assertSame(1, substr_count($file, 'BEGIN:VEVENT'));
    }
}
