<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Assignment;
use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\ContactLink;
use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\EquipmentItem;
use App\Entity\ExternalCalendar;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\SeatingPlan;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Answer;
use App\Enum\AttachmentKind;
use App\Enum\CalendarKind;
use App\Enum\CrewRole;
use App\Enum\EquipmentKind;
use App\Incoming\CalendarAddress;
use App\Incoming\CalendarSync;
use App\Patch\PatchManager;
use App\Seating\Section;
use App\Service\AttachmentManager;
use App\Tests\Support\FakeCalendars;
use App\Tests\Support\FakeIdentityProvider;
use App\Tests\Support\FakePushService;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleVenueFile;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class AppTestCase extends WebTestCase
{
    protected const string PASSWORD = 'pravi konj baterija sponka';

    protected KernelBrowser $client;

    /** @var array<string, mixed> */
    private array $originalEnv;

    protected function setUp(): void
    {
        $this->originalEnv = array_filter($_ENV, is_string(...), \ARRAY_FILTER_USE_KEY);
        self::setBrowserKitAssertionsAsVerbose(false);
        FakeIdentityProvider::reset();
        FakeCalendars::reset();
        FakePushService::reset();
        $this->client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::getContainer()->get('cache.kept_sign_in')->clear();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_ENV = $this->originalEnv;
    }

    /** @param array<string, string> $settings environment variables, as an operator would set them */
    protected function restartWith(array $settings): void
    {
        self::ensureKernelShutdown();
        $_ENV = [...$_ENV, ...$settings];
        $this->client = static::createClient();
    }

    /** For tests with SkipDatabaseRollback, which clean up themselves. */
    protected function removeStoredRows(): void
    {
        // What the migrations put in has to stay, or later runs miss it.
        $tables = array_diff($this->column("SELECT tablename::text FROM pg_tables WHERE schemaname = 'public'"), ['doctrine_migration_versions', 'oauth2_client', 'installation']);
        $this->db()->executeStatement('TRUNCATE '.implode(', ', $tables));
    }

    // Records. Each comes from the current kernel; after a request, find() gets it again.

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected function again(object $entity): object
    {
        \assert(method_exists($entity, 'getId'));
        $this->em()->clear();
        $found = $this->em()->find($entity::class, $entity->getId());
        self::assertInstanceOf($entity::class, $found);

        return $found;
    }

    protected function crew(string $slug): Crew
    {
        $crew = $this->em()->getRepository(Crew::class)->findOneBy(['slug' => $slug]);
        if (null === $crew) {
            $crew = new Crew()->setName('Ekipa '.ucfirst($slug))->setSlug($slug);
            $this->em()->persist($crew);
            $this->em()->flush();
        }

        return $crew;
    }

    /** @param array<string, CrewRole> $crews by short name. Everybody is in one, see testNobodyWithoutACrewGetsIn. */
    protected function user(string $name, array $crews = ['gostje' => CrewRole::Viewer], bool $admin = false, bool $password = true): User
    {
        $user = new User()->setName(ucfirst($name))->setEmail($name.'@example.org')->setAdmin($admin);
        if ($password) {
            $user->setPasswordHash(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        }
        $this->em()->persist($user);
        foreach ($crews as $slug => $role) {
            $this->em()->persist(CrewMembership::of($user, $this->crew($slug), $role));
        }
        $this->em()->flush();

        return $user;
    }

    protected function venue(User $owner, ?string $crew, bool $everyone, string $name = 'Gledališče Primer'): Venue
    {
        $venue = new Venue($owner, new Scope(null === $crew ? null : $this->crew($crew), $everyone));
        $venue->setName($name)->setCity('Škofja Loka')->setCountry('SI');
        $this->em()->persist($venue);
        $this->em()->flush();

        return $venue;
    }

    protected function contact(User $owner, ?string $crew, bool $everyone, Venue|Show|null $place = null, string $name = 'Izmišljena Oseba'): Contact
    {
        $contact = new Contact($owner, new Scope(null === $crew ? null : $this->crew($crew), $everyone));
        $contact->setName($name)->setPhone('+386 40 000 111');
        $this->em()->persist($contact);
        if (null !== $place) {
            $this->em()->persist(ContactLink::between($place, $contact)->setRole('Hišni tehnik'));
        }
        $this->em()->flush();

        return $contact;
    }

    /** Somebody on a performance who has said yes, unless the test is about the asking. */
    protected function assignment(Performance $performance, User|Contact $person, ?string $task = null, Answer $answer = Answer::Accepted): Assignment
    {
        $assignment = new Assignment($performance, $performance->getShow()->getCrew() ?? $this->crew('sever'), $person, $task);
        if (Answer::Asked !== $answer) {
            $assignment->answerWith($answer, $person instanceof User ? $person : $performance->getShow()->getOwner(), new \DateTimeImmutable());
            // As if whoever leads the crew had heard of it long ago.
            $assignment->markAnswerTold(new \DateTimeImmutable());
        }
        $this->em()->persist($assignment);
        $this->em()->flush();

        return $assignment;
    }

    protected function equipment(Venue $venue, string $model = 'Source Four 26°'): EquipmentItem
    {
        $item = new EquipmentItem($venue)->setKind(EquipmentKind::LightFixture)->setCategory('Profilni reflektorji')->setManufacturer('ETC')->setModel($model)->setQuantity(12);
        $this->em()->persist($item);
        $this->em()->flush();

        return $item;
    }

    protected function show(User $owner, ?string $crew, bool $everyone, string $title = 'Izmišljena predstava'): Show
    {
        $show = new Show($owner, new Scope(null === $crew ? null : $this->crew($crew), $everyone));
        $show->setTitle($title)->setCompany('Gledališče Izmislek');
        $this->em()->persist($show);
        $this->em()->flush();

        return $show;
    }

    protected function performance(Show $show, Venue|Space $place, string $from = '2026-03-12', ?string $to = null, ?string $problems = null): Performance
    {
        $performance = new Performance($show, $place instanceof Venue ? $place->getActiveSpaces()[0] : $place);
        $performance->setStartsOn(new \DateTimeImmutable($from))->setEndsOn(null === $to ? null : new \DateTimeImmutable($to))->setProblems($problems);
        $this->em()->persist($performance);
        $this->em()->flush();

        return $performance;
    }

    protected function attachment(Venue|Space|Show|Performance $place, User $owner, ?string $crew, bool $everyone, string $title = 'Lučni načrt', ?UploadedFile $file = null): Attachment
    {
        $attachment = new Attachment($place, $owner, new Scope(null === $crew ? null : $this->crew($crew), $everyone));
        $attachment->setKind(AttachmentKind::Plan)->setTitle($title);
        static::getContainer()->get(AttachmentManager::class)->create($attachment, $file ?? SampleFiles::upload('nacrt.pdf', SampleFiles::pdf()));

        return $attachment;
    }

    protected function patch(Venue|Space $place, User $owner, ?string $crew, bool $everyone, string $name = 'Hišni rig', ?string $contents = null): Patch
    {
        $patch = new Patch($place instanceof Venue ? $place->getActiveSpaces()[0] : $place, $owner, new Scope(null === $crew ? null : $this->crew($crew), $everyone));
        $patch->setName($name);
        $manager = static::getContainer()->get(PatchManager::class);
        $file = SampleVenueFile::upload($contents ?? SampleVenueFile::json());
        $manager->create($patch, $file, $manager->inspect($file));

        return $patch;
    }

    // Requests

    protected function signIn(User $user): void
    {
        $this->client->loginUser($user);
    }

    /** Administrators are like anybody else until they switch to their view. */
    protected function signInToAdminView(User $user): void
    {
        $this->signIn($user);
        $switch = $this->get('/account')->filter('form[action$="/administrator-view/on"]');
        // It stays on when the same browser signs in again.
        if (\count($switch) > 0) {
            $this->client->submit($switch->form());
            self::assertResponseRedirects('/crews');
        }
    }

    protected function get(string $path): Crawler
    {
        return $this->client->request('GET', $path);
    }

    /**
     * Fills in the form with this name on the current page and sends it, hidden fields included.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $files
     */
    protected function submit(string $form, array $values, array $files = []): Crawler
    {
        $found = $this->client->getCrawler()->filter(\sprintf('form[name="%s"]', $form));
        self::assertCount(1, $found, \sprintf('There is no form "%s" on this page.', $form));
        $filled = $found->form();
        $data = $filled->getPhpValues();
        $current = $data[$form] ?? [];
        \assert(\is_array($current));
        $data[$form] = array_replace_recursive($current, $values);

        return $this->client->request('POST', $filled->getUri(), $data, [] === $files ? [] : [$form => $files]);
    }

    /** Puts it on the map. */
    protected function at(Venue $venue, float $latitude, float $longitude): Venue
    {
        $venue->setLatitude($latitude)->setLongitude($longitude);
        $this->em()->flush();

        return $venue;
    }

    /** The token of the one-button forms. Everybody who sees a venue has it, so it can't be what stops a request. */
    protected function actionToken(Venue $venue): string
    {
        $page = $this->get('/venues/'.$venue->getId());
        self::assertResponseIsSuccessful();

        return (string) $page->filter('form[action$="/still-current"] input[name="_token"]')->attr('value');
    }

    /** Sends the form again with one box unticked, which browsers do by leaving it out. */
    protected function submitWithout(string $form, string ...$path): void
    {
        $filled = $this->client->getCrawler()->filter(\sprintf('form[name="%s"]', $form))->form();
        unset($filled[$form.'['.implode('][', $path).']']);
        $this->client->request('POST', $filled->getUri(), $filled->getPhpValues());
    }

    /** @param array<string, string> $parameters */
    protected function rows(string $table, string $where = 'TRUE', array $parameters = []): int
    {
        $count = $this->db()->fetchOne(\sprintf('SELECT count(*) FROM %s t WHERE %s', $table, $where), $parameters);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    /** @return list<string> */
    protected function column(string $sql): array
    {
        return array_values(array_filter($this->db()->fetchFirstColumn($sql), is_string(...)));
    }

    /** One of a crew, with what is in it now. */
    protected function sharedCalendar(User $lead, string $crew, string $url, CalendarKind $kind = CalendarKind::Crew, ?Show $show = null, string $name = 'Gostovanja'): ExternalCalendar
    {
        $this->crew($crew)->setCalendarEnabled(true);
        $calendar = new ExternalCalendar($this->crew($crew), new \DateTimeImmutable())->setName($name)->setKind($kind)->setShow($show);
        static::getContainer()->get(CalendarAddress::class)->put($calendar, $url, new \DateTimeImmutable());
        $this->em()->persist($calendar);
        $this->em()->flush();
        $calendar->stampCreated($calendar->getCreatedAt(), $lead);
        $this->em()->flush();
        static::getContainer()->get(CalendarSync::class)->read($calendar);

        return $calendar;
    }

    /** @param list<array<string, string>> $sections */
    protected function plan(Venue $venue, array $sections = [], string $name = 'Običajna'): SeatingPlan
    {
        $sections = [] === $sections ? [['name' => 'Parter', 'rows' => "1-3: 1-12 | 13-24\n\n4: 1-10 _ _ | _ _ 15-24"]] : $sections;
        $plan = new SeatingPlan($venue->getActiveSpaces()[0])->setName($name)->setSections(array_map(Section::fromArray(...), $sections));
        $this->em()->persist($plan);
        $this->em()->flush();

        return $plan;
    }

    /** Changes when anything is created, changed or deleted, because every such thing is logged. */
    protected function fingerprint(): string
    {
        return implode(',', array_map(
            fn (string $table): string => $table.':'.$this->rows($table),
            ['activity_entry', 'venue', 'space', 'seating_plan', 'contact', 'venue_contact', 'equipment_item', 'attachment', 'attachment_revision', 'patch', 'patch_revision', 'venue_feedback', 'show', 'performance', 'show_contact', 'invitation', 'venue_claim', 'venue_link', 'venue_origin', 'venue_import', 'idea', 'connected_device', 'app_user', 'crew', 'crew_membership', 'external_calendar', 'incoming_event', 'push_device'],
        ));
    }
}
