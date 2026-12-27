<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleVenueFile;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiPublishTest extends AppTestCase
{
    use AppClientTrait;

    private User $editor;
    private Venue $venue;
    /** @var array{access_token: string, refresh_token: string, token_type: string, expires_in: int} */
    private array $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor, 'jug' => CrewRole::Viewer]);
        $this->venue = $this->venue($this->editor, 'sever', true);
        $this->tokens = $this->connect($this->editor);
    }

    public function testAPatchGoesUpAndComesBackByteForByte(): void
    {
        $contents = SampleVenueFile::json()."\n\n";
        self::assertSame(201, $this->create($contents, ['note' => 'Prva postavitev']));
        $id = $this->text('id');
        self::assertSame('Hišni rig', $this->value('name'));
        self::assertSame('crew', $this->value('visibility'), 'Kept to the crew unless the app says otherwise.');
        self::assertSame('Prva postavitev', $this->value('revisions.0.note'));
        self::assertSame('Nina', $this->value('revisions.0.author'));
        self::assertResponseHeaderSame('Location', '/api/v1/patches/'.$id);

        self::assertSame(200, $this->api($this->tokens, '/patches/'.$id.'/revisions/1/file'));
        self::assertSame($contents, $this->client->getInternalResponse()->getContent());
        self::assertSame(['published'], $this->column("SELECT action FROM activity_entry WHERE subject_type = 'PatchRevision'"));
    }

    public function testANewRevisionFollowsTheOneItWasMadeFrom(): void
    {
        $id = $this->created();
        self::assertSame(201, $this->publish($id, 1, SampleVenueFile::json(lastHead: ['address' => 49]), ['note' => 'Premaknjen spot']));
        self::assertSame(2, $this->value('number'));

        // Somebody else, or the same person on another phone, still has revision 1.
        self::assertSame(409, $this->publish($id, 1, SampleVenueFile::json(lastHead: ['address' => 65])));
        self::assertSame('urn:cug:problem:outdated-revision', $this->value('type'));
        self::assertSame('Medtem je bila objavljena različica 2 (Nina).', $this->value('detail'));
        self::assertSame([2, 'Nina', 'Premaknjen spot'], [$this->value('newest.number'), $this->value('newest.author'), $this->value('newest.note')]);
        self::assertNotEmpty($this->value('newest.created_at'));
        self::assertSame(2, $this->rows('patch_revision'));

        // The same bytes again are no conflict, whatever they were made from.
        self::assertSame(200, $this->publish($id, 1, SampleVenueFile::json(lastHead: ['address' => 49])));
        self::assertSame(2, $this->value('number'));
        self::assertSame(409, $this->publish($id, 7, SampleVenueFile::json()));
        self::assertSame(2, $this->rows('patch_revision'));
    }

    public function testARepeatedRequestIsDoneOnce(): void
    {
        $key = ['Idempotency-Key' => 'a1b2-c3d4'];
        self::assertSame(201, $this->create(SampleVenueFile::json(), headers: $key));
        $first = $this->text('id');
        self::assertSame(200, $this->create(SampleVenueFile::json(), headers: $key));
        self::assertSame($first, $this->value('id'));
        self::assertSame(1, $this->rows('patch'));

        // The answer to revision 2 got lost, and somebody published revision 3 before the retry.
        $second = SampleVenueFile::json(lastHead: ['address' => 49]);
        self::assertSame(201, $this->publish($first, 1, $second, headers: ['Idempotency-Key' => 'e5f6']));
        self::assertSame(201, $this->publish($first, 2, SampleVenueFile::json(lastHead: ['address' => 65])));
        self::assertSame(200, $this->publish($first, 1, $second, headers: ['Idempotency-Key' => 'e5f6']));
        self::assertSame(2, $this->value('number'));
        self::assertSame(3, $this->rows('patch_revision'));

        // The same key on something else is a mistake in the app.
        self::assertSame(422, $this->publish($first, 3, SampleVenueFile::json(), headers: ['Idempotency-Key' => 'e5f6']));
        self::assertSame('urn:cug:problem:idempotency-key-reused', $this->value('type'));
        self::assertSame(400, $this->publish($first, 3, SampleVenueFile::json(), headers: ['Idempotency-Key' => 'ima presledek']));

        // Keys are each user's own.
        $other = $this->connect($this->user('tine', ['sever' => CrewRole::Editor]));
        self::assertSame(201, $this->api($other, $this->newPatchPath(), 'POST', files: ['file' => SampleVenueFile::upload(SampleVenueFile::json())], headers: $key));
    }

    /** A refusal isn't remembered: the same key may succeed later. */
    public function testAKeyIsFreeAgainAfterARefusal(): void
    {
        $id = $this->created();
        $third = SampleVenueFile::json(lastHead: ['address' => 81]);
        self::assertSame(409, $this->publish($id, 5, $third, headers: ['Idempotency-Key' => 'k']));
        self::assertSame(0, $this->rows('idempotency_key'));
        self::assertSame(201, $this->publish($id, 1, $third, headers: ['Idempotency-Key' => 'k']));
    }

    public function testANewVenue(): void
    {
        $fields = ['name' => ' Kulturni dom Novo ', 'city' => 'Novo', 'country' => 'si'];
        self::assertSame(201, $this->api($this->tokens, '/venues', 'POST', $fields, headers: ['Idempotency-Key' => 'v']));
        $id = $this->text('id');
        $space = $this->text('spaces.0.id');
        self::assertSame(['Kulturni dom Novo', 'Novo', 'SI', 'everyone'], array_map($this->value(...), ['name', 'city', 'country', 'visibility']));
        self::assertSame(['Velika dvorana'], $this->value('spaces.*.name'));
        self::assertSame(200, $this->api($this->tokens, '/venues', 'POST', $fields, headers: ['Idempotency-Key' => 'v']));
        self::assertSame($id, $this->value('id'));
        self::assertSame(422, $this->api($this->tokens, '/venues', 'POST', [...$fields, 'city' => 'Drugo'], headers: ['Idempotency-Key' => 'v']));

        self::assertSame(201, $this->api($this->tokens, '/spaces/'.$space.'/patches', 'POST', files: ['file' => SampleVenueFile::upload(SampleVenueFile::json())]));

        self::assertSame(422, $this->api($this->tokens, '/venues', 'POST', ['name' => ' ', 'country' => 'XQ']));
        self::assertSame(['name', 'country'], $this->value('errors.*.field'));
        self::assertSame(400, $this->api($this->tokens, '/venues', 'POST', ['name' => ['x']]));
        $this->client->request('POST', '/api/v1/venues', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokens['access_token'], 'CONTENT_TYPE' => 'application/json'], content: '{"name":');
        self::assertResponseStatusCodeSame(400);
        self::assertSame(2, $this->rows('venue'));
    }

    public function testWhoMaySeeIt(): void
    {
        $north = $this->crew('sever')->getId()->toRfc4122();
        foreach ([
            [['visibility' => 'everyone'], 'everyone', 'sever'],
            [['visibility' => 'owner'], 'owner', null],
            [['visibility' => 'crew', 'crew_id' => $north], 'crew', 'sever'],
        ] as [$fields, $visibility, $crew]) {
            self::assertSame(201, $this->create(SampleVenueFile::json(), $fields));
            self::assertSame($visibility, $this->value('visibility'));
            self::assertSame([$crew ?? ''], $this->column("SELECT coalesce(c.slug, '') FROM patch p LEFT JOIN crew c ON c.id = p.crew_id ORDER BY p.id DESC LIMIT 1"));
        }
        foreach ([
            // Only a viewer there.
            ['visibility' => 'crew', 'crew_id' => $this->crew('jug')->getId()->toRfc4122()],
            ['visibility' => 'owner', 'crew_id' => $north],
            ['visibility' => 'javno'],
        ] as $fields) {
            self::assertSame(422, $this->create(SampleVenueFile::json(), $fields));
        }
        $viewer = $this->connect($this->user('vid', ['sever' => CrewRole::Viewer]));
        self::assertSame(422, $this->api($viewer, $this->newPatchPath(), 'POST', fields: ['visibility' => 'everyone'], files: ['file' => SampleVenueFile::upload(SampleVenueFile::json())]));
        self::assertSame(3, $this->rows('patch'));
    }

    public function testAViewerPublishesNothingForTheCrew(): void
    {
        $id = $this->created();
        $viewer = $this->connect($this->user('vid', ['sever' => CrewRole::Viewer]));
        self::assertSame(200, $this->api($viewer, '/patches/'.$id));
        self::assertFalse($this->value('can_publish'));
        self::assertSame(403, $this->api($viewer, '/patches/'.$id.'/revisions', 'POST', fields: ['base_revision' => '1'], files: ['file' => SampleVenueFile::upload(SampleVenueFile::json('Drugo'))]));
        self::assertSame('urn:cug:problem:forbidden', $this->value('type'));

        $stranger = $this->connect($this->user('tine', ['jug' => CrewRole::Editor]));
        self::assertSame(404, $this->api($stranger, '/patches/'.$id.'/revisions', 'POST', fields: ['base_revision' => '1'], files: ['file' => SampleVenueFile::upload(SampleVenueFile::json('Drugo'))]));
        self::assertSame(1, $this->rows('patch_revision'));
    }

    /** The user is an editor, but told this app to read only. */
    public function testAnAppThatMayOnlyReadCantPublish(): void
    {
        $id = $this->created();
        $tokens = $this->connect($this->editor, 'library.read');
        foreach (['/venues', '/patches/'.$id.'/revisions', $this->newPatchPath()] as $path) {
            self::assertSame(403, $this->api($tokens, $path, 'POST'), $path);
            self::assertSame('urn:cug:problem:insufficient-scope', $this->value('type'));
        }
    }

    public function testNothingIsAddedToWhatIsArchived(): void
    {
        $studio = new Space($this->again($this->venue))->setName('Mali oder');
        $this->em()->persist($studio);
        $this->em()->flush();
        $id = $this->created();
        $this->db()->executeStatement('UPDATE patch SET archived_at = now()');
        self::assertSame(403, $this->publish($id, 1, SampleVenueFile::json('Drugo')));
        self::assertSame('urn:cug:problem:archived', $this->value('type'));
        $this->db()->executeStatement("UPDATE space SET archived_at = now() WHERE name = 'Mali oder'");
        self::assertSame(403, $this->api($this->tokens, '/spaces/'.$studio->getId().'/patches', 'POST', files: ['file' => SampleVenueFile::upload(SampleVenueFile::json())]));
        self::assertSame(1, $this->rows('patch_revision'));
    }

    #[DataProvider('refusedFiles')]
    public function testAWrongFileLeavesNothingBehind(string $reason, string $contents): void
    {
        $id = $this->created();
        $files = iterator_count(static::getContainer()->get(FileStorage::class)->keys());
        self::assertSame(422, $this->publish($id, 1, $contents, headers: ['Idempotency-Key' => 'k']));
        self::assertSame(['urn:cug:problem:invalid-venue-file', $reason], [$this->value('type'), $this->value('reason')]);
        if ('different_patch' !== $reason) {
            self::assertSame(422, $this->create($contents));
        }

        self::assertSame(1, $this->rows('patch_revision'));
        self::assertSame(1, $this->rows('patch'));
        self::assertSame($files, iterator_count(static::getContainer()->get(FileStorage::class)->keys()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedFiles(): iterable
    {
        yield 'another kind' => ['not_a_venue_file', SampleFiles::pdf()];
        yield 'empty' => ['not_a_venue_file', ''];
        yield 'too large' => ['too_large', str_repeat(' ', 8 * 1024 * 1024 + 1)];
        yield 'another patch' => ['different_patch', SampleVenueFile::json(changes: ['id' => 'fedcba9876543210'])];
    }

    public function testWhatIsMissingIsNamed(): void
    {
        $id = $this->created();
        self::assertSame(422, $this->api($this->tokens, '/patches/'.$id.'/revisions', 'POST', fields: ['base_revision' => '1']));
        self::assertSame(['file'], $this->value('errors.*.field'));
        self::assertSame(422, $this->api($this->tokens, '/patches/'.$id.'/revisions', 'POST', files: ['file' => SampleVenueFile::upload('{}')]));
        self::assertSame(['base_revision'], $this->value('errors.*.field'));
        self::assertSame(422, $this->publish($id, 1, SampleVenueFile::json('Drugo'), ['note' => str_repeat('š', 2001)]));
        self::assertSame(['note'], $this->value('errors.*.field'));
        self::assertSame(422, $this->create(SampleVenueFile::json(), ['name' => str_repeat('š', 121)]));
        self::assertSame(['name'], $this->value('errors.*.field'));
    }

    private function newPatchPath(): string
    {
        return '/spaces/'.$this->venue->getActiveSpaces()[0]->getId().'/patches';
    }

    private function created(): string
    {
        self::assertSame(201, $this->create(SampleVenueFile::json()));

        return $this->text('id');
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function create(string $contents, array $fields = [], array $headers = []): int
    {
        return $this->api($this->tokens, $this->newPatchPath(), 'POST', fields: $fields, files: ['file' => SampleVenueFile::upload($contents)], headers: $headers);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function publish(string $id, int $base, string $contents, array $fields = [], array $headers = []): int
    {
        return $this->api($this->tokens, '/patches/'.$id.'/revisions', 'POST', fields: ['base_revision' => (string) $base, ...$fields], files: ['file' => SampleVenueFile::upload($contents)], headers: $headers);
    }
}
