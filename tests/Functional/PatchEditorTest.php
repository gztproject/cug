<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Patch;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Stage\Bar;
use App\Storage\FileStorage;
use App\Tests\Support\SampleVenueFile;

/** What the browser sends is in assets/controllers/heads_controller.js. */
final class PatchEditorTest extends AppTestCase
{
    private const array RENAMED = ['changed' => ['1' => ['name' => 'Par levo', 'address' => 9]]];

    private User $editor;
    private Venue $venue;
    private Patch $patch;
    private string $token = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true);
        $this->patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $this->signIn($this->editor);
    }

    public function testThePageGivesTheBrowserWhatIsInTheFile(): void
    {
        $page = $this->get('/patches/'.$this->patch->getId());
        self::assertSelectorExists('a[href="/patches/'.$this->patch->getId().'/heads"]');
        $page = $this->get('/patches/'.$this->patch->getId().'/heads');
        $editor = $page->filter('[data-controller~="heads"]');

        self::assertSame('1', $editor->attr('data-heads-base-value'));
        self::assertSame(['at' => 2, 'type' => 0, 'name' => 'Par 1', 'universe' => 1, 'address' => 1, 'number' => 7, 'x' => null, 'y' => null, 'z' => null, 'bar' => null], self::decode((string) $editor->attr('data-heads-heads-value'))[0] ?? null);
        // Places are for a server that says so, and this one doesn't.
        self::assertSame('false', $editor->attr('data-heads-plot-value'));
        self::assertSelectorNotExists('[data-heads-target="places"], [data-heads-target="newUnpatched"]');
        self::assertStringNotContainsString('data-field="bar"', (string) $this->client->getResponse()->getContent());
        self::assertSame(['label' => 'Izmislek Žarek, Mode 1', 'channels' => 24], self::decode((string) $editor->attr('data-heads-types-value'))[2] ?? null);
        self::assertSame(['label' => 'Dimmer', 'channels' => 1], self::decode((string) $editor->attr('data-heads-simple-value'))['dimmer'] ?? null);
        self::assertStringNotContainsString('patch.', implode('', array_filter(self::decode((string) $editor->attr('data-heads-texts-value')), is_string(...))));
    }

    public function testChangesBecomeANewRevision(): void
    {
        $answer = $this->publish([...self::RENAMED, 'removed' => [0], 'added' => [['type' => 'dimmer', 'name' => 'Dimmer 1', 'universe' => 1, 'address' => 100, 'number' => null]]], note: 'Po vaji');
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['location' => '/patches/'.$this->patch->getId()], $answer);

        $page = $this->get('/patches/'.$this->patch->getId());
        self::assertSelectorTextContains('.flash-success, .flash', 'Nova različica je objavljena.');
        self::assertSelectorTextContains('.lead', '4 naprave');
        self::assertSelectorTextContains('main', 'Po vaji');
        self::assertSame(['Par 1', 'Par levo', 'Spot <b>1</b>', 'Dimmer 1'], $page->filter('.heads .row-title')->each(static fn ($name): string => $name->text()));
        $this->get('/patches/'.$this->patch->getId().'/revisions/1/file');
        self::assertSame(SampleVenueFile::json(), $this->client->getInternalResponse()->getContent(), 'The older one stays as it was.');
        $this->get('/patches/'.$this->patch->getId().'/revisions/2/file');
        self::assertStringContainsString('"nekaj_novega":{"a":1.0}', (string) $this->client->getInternalResponse()->getContent());
        self::assertSame([SampleVenueFile::ID], $this->column('SELECT external_id FROM patch'), 'The app still knows it as the same one.');
    }

    /** Written as the app shares it: names and how many channels, so that the phone adds the rest from its own file. */
    public function testATypeOutOfAFixtureFileComesWithItsNamesOnly(): void
    {
        $type = ['brand' => 'Žarnica', 'model' => 'Wash 600 LED', 'mode' => 'Razširjeni', 'channels' => 37, 'nekaj' => 'odveč'];
        $this->publish(['added' => [
            ['type' => $type, 'name' => 'Wash 1', 'universe' => 3, 'address' => 1, 'number' => 41],
            ['type' => $type, 'name' => 'Wash 2', 'universe' => 3, 'address' => 38, 'number' => 42],
        ]]);
        self::assertResponseStatusCodeSame(201);

        $this->get('/patches/'.$this->patch->getId().'/revisions/2/file');
        $file = (string) $this->client->getInternalResponse()->getContent();
        self::assertSame(1, substr_count($file, '{"name":"Žarnica Wash 600 LED","lib":{"source":"Your GDTF file","brand":"Žarnica","model":"Wash 600 LED","mode":"Razširjeni"},"count":37}'), 'Once for both.');
        self::assertStringNotContainsString('odveč', $file);
        $this->get('/patches/'.$this->patch->getId());
        self::assertSelectorTextContains('.heads', 'Razširjeni');
    }

    /** Never merged and never overwritten. What they made may become a patch of its own. */
    public function testAnOlderBaseIsHeldBackAndMayBecomeAPatchOfItsOwn(): void
    {
        $this->publish(['changed' => ['3' => ['name' => 'Prvi je bil hitrejši']]]);
        $answer = $this->publish(self::RENAMED);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(2, $answer['newest'] ?? null);
        self::assertIsString($answer['message'] ?? null);
        self::assertStringContainsString('različica 2 (Nina)', $answer['message']);
        self::assertSame(2, $this->rows('patch_revision'));

        $answer = $this->publish(self::RENAMED, separate: true);
        self::assertResponseStatusCodeSame(201);
        self::assertIsString($answer['location'] ?? null);
        self::assertNotSame('/patches/'.$this->patch->getId(), $answer['location']);
        $this->get($answer['location']);
        self::assertSelectorTextSame('h1', 'Hišni rig (Nina)');
        self::assertSelectorTextContains('.heads', 'Par levo');
        self::assertSelectorTextNotContains('.heads', 'hitrejši');
        self::assertCount(2, array_unique($this->column('SELECT external_id FROM patch')));
        self::assertSame(1, $this->rows('patch', "visibility = 'everyone'"), 'A new one is for their crew until they decide otherwise.');
    }

    /** The answer got lost on the way, so the browser sends it all again. */
    public function testTheSameRequestAgainPublishesOnce(): void
    {
        $first = $this->publish(self::RENAMED, key: 'enkrat');
        self::assertResponseStatusCodeSame(201);
        $this->token = '';
        self::assertSame($first, $this->publish(self::RENAMED, key: 'enkrat'));
        self::assertResponseStatusCodeSame(200);
        self::assertSame(2, $this->rows('patch_revision'));

        $this->publish(['removed' => [0]], key: 'enkrat');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->rows('patch_revision'));
    }

    public function testPlacesAreWrittenOnlyWhereTheServerSaysSo(): void
    {
        $placed = ['changed' => [1 => ['x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => 'Cug 2']]];
        self::assertSame(['message' => 'Ta strežnik mest naprav in naprav brez naslova še ne zapisuje.'], $this->publish($placed));
        self::assertResponseStatusCodeSame(422);
        $this->publish(['added' => [['type' => 'dimmer', 'name' => 'Kontra']]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->rows('patch_revision'));

        $this->restartWith(['PLOT_EDIT_ENABLED' => 'true']);
        $this->signIn($this->editor);
        $this->token = '';
        $space = $this->em()->find(Space::class, $this->venue->getActiveSpaces()[0]->getId());
        self::assertNotNull($space);
        $space->setStageWidth('10')->setStageDepth('8.5')->setBars([Bar::fromArray(['name' => 'Cug 2', 'kind' => 'fly_bar', 'distance' => 4000, 'height' => 6200])]);
        $this->em()->flush();

        $page = $this->get('/patches/'.$this->patch->getId().'/heads');
        $editor = $page->filter('[data-controller~="heads"]');
        self::assertSame('true', $editor->attr('data-heads-plot-value'));
        self::assertSame([['name' => 'Cug 2', 'spot' => false, 'flown' => true, 'distance' => 4000, 'offset' => null, 'length' => null, 'angle' => 0, 'height' => 6200]], self::decode((string) $editor->attr('data-heads-bars-value')));
        self::assertSelectorExists('[data-heads-target="places"]');
        self::assertSelectorExists('[data-heads-target="newUnpatched"]');
        self::assertSame(['Cug 2'], $page->filter('#bar-names option')->each(static fn ($option): ?string => $option->attr('value')));
        // The drawing they are moved about on: the stage of the space with its bar, and where a millimetre is on it.
        $drawing = $page->filter('.plot-editor svg[data-heads-target="plan"]');
        self::assertCount(1, $drawing);
        self::assertCount(1, $drawing->filter('.plan-bar'));
        self::assertCount(1, $drawing->filter('g[data-heads-target="marks"]'));
        // 8.5 m of stage with 4 m in front of it, 1 m behind and 0.3 m around all of it are 14.1 m on 700 units.
        // The middle is 7.3 m from the left, and the front edge 9.8 m from the top.
        self::assertSame([round(700 / 14.1, 4), round(7.3 * 700 / 14.1, 1), round(9.8 * 700 / 14.1, 1)], [round((float) $drawing->attr('data-scale'), 4), (float) $drawing->attr('data-centre'), (float) $drawing->attr('data-edge')]);
        self::assertSelectorExists('[data-heads-target="readout"]');

        $this->publish([...$placed, 'added' => [['type' => 'dimmer', 'name' => 'Kontra', 'universe' => null, 'address' => null, 'x' => 0, 'y' => 4000]]]);
        self::assertResponseStatusCodeSame(201);
        $this->get('/patches/'.$this->patch->getId().'/revisions/2/file');
        $file = (string) $this->client->getInternalResponse()->getContent();
        self::assertStringContainsString('"version":2,', $file);
        self::assertStringContainsString('"stage":{"width":10000,"depth":8500}', $file);
        self::assertStringContainsString('"x":-2500,"y":4000,"z":6200,"bar":"Cug 2"', $file);
        // And the plot of the new version is on the page of the patch.
        $page = $this->get('/patches/'.$this->patch->getId());
        self::assertCount(2, $page->filter('#plot svg .plot-mark'));
        self::assertSelectorTextContains('#plot .hang-group h3', 'Cug 2');
        $heads = self::decode((string) $this->get('/patches/'.$this->patch->getId().'/heads')->filter('[data-controller~="heads"]')->attr('data-heads-heads-value'));
        self::assertSame(['at' => 1, 'type' => 0, 'name' => 'Par 2', 'universe' => 1, 'address' => 5, 'number' => null, 'x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => 'Cug 2'], $heads[1] ?? null);
        $last = $heads[4] ?? null;
        self::assertIsArray($last);
        self::assertSame(['Kontra', null, null, 0, 4000], [$last['name'] ?? null, $last['universe'] ?? null, $last['address'] ?? null, $last['x'] ?? null, $last['y'] ?? null], 'The one without an address is the last.');
    }

    public function testASpaceThatNobodyMeasuredHasNoDrawingToPutHeadsOn(): void
    {
        $this->restartWith(['PLOT_EDIT_ENABLED' => 'true']);
        $this->signIn($this->editor);
        $this->get('/patches/'.$this->patch->getId().'/heads');

        self::assertSelectorNotExists('.plot-editor svg');
        self::assertSelectorTextContains('.plot-editor', 'Za risbo so potrebne mere odra ali vsaj ena izmerjena cev tega prostora.');
        self::assertSelectorExists('.plot-editor a[href$="/bars"]');
        // The fields of each head are there all the same.
        self::assertStringContainsString('data-field="bar"', (string) $this->client->getResponse()->getContent());
    }

    public function testWhatCannotBeIsExplainedAndNothingIsKept(): void
    {
        $files = iterator_count(static::getContainer()->get(FileStorage::class)->keys());
        self::assertSame(['message' => 'Izmislek: zadnji kanal bi bil 519, univerza pa jih ima 512.'], $this->publish(['added' => [['type' => 1, 'name' => 'Izmislek', 'universe' => 1, 'address' => 504]]]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => 'Nič ni spremenjeno.'], $this->publish([]));
        self::assertResponseStatusCodeSame(422);
        $this->publish(self::RENAMED, base: 7);
        self::assertResponseStatusCodeSame(404);

        self::assertSame(1, $this->rows('patch_revision'));
        self::assertSame($files, iterator_count(static::getContainer()->get(FileStorage::class)->keys()));
    }

    public function testOthersCannotChangeIt(): void
    {
        // Everybody may change what is their own, so there is a token on its page.
        $others = array_map(fn (User $other): array => [$other, $this->venue($other, null, false, 'Zasebno')->getId()], [$this->user('oto', ['sever' => CrewRole::Viewer]), $this->user('tine', ['jug' => CrewRole::Editor])]);
        foreach ($others as [$other, $own]) {
            $this->signIn($other);
            $this->get('/patches/'.$this->patch->getId());
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('a[href$="/heads"]');
            $this->get('/patches/'.$this->patch->getId().'/heads');
            self::assertResponseStatusCodeSame(403);
            $this->publish(self::RENAMED, token: $this->tokenFrom('/venues/'.$own));
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame(1, $this->rows('patch_revision'));
    }

    public function testARequestWithoutTheTokenIsRefused(): void
    {
        $this->publish(self::RENAMED, token: 'izmišljen');
        self::assertResponseRedirects('http://localhost/login', message: 'As everywhere. The browser then asks for a new token.');
        self::assertSame(1, $this->rows('patch_revision'));
    }

    public function testAnArchivedPatchAndOneFromANewerAppCannotBeChanged(): void
    {
        $newer = $this->patch($this->venue, $this->editor, 'sever', true, 'Iz prihodnosti', SampleVenueFile::json(changes: ['version' => 3, 'patch' => 'drugače']));
        $token = $this->token();
        $this->get('/patches/'.$newer->getId());
        self::assertSelectorNotExists('a[href$="/heads"]');
        $this->get('/patches/'.$newer->getId().'/heads');
        self::assertResponseStatusCodeSame(404);

        $this->again($this->patch)->archive(new \DateTimeImmutable());
        $this->em()->flush();
        $this->get('/patches/'.$this->patch->getId().'/heads');
        self::assertResponseStatusCodeSame(404);
        $this->publish(self::RENAMED, token: $token);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(2, $this->rows('patch_revision'));
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<array-key, mixed>
     */
    private function publish(array $changes, int $base = 1, string $note = '', bool $separate = false, ?string $key = null, ?string $token = null): array
    {
        $token ??= $this->token();
        $this->client->request('POST', '/patches/'.$this->patch->getId().'/heads', array_filter(['base' => (string) $base, 'changes' => json_encode((object) $changes), 'note' => $note, 'separate' => $separate ? '1' : null], is_string(...)), [], array_filter([
            'HTTP_X_TOKEN' => $token, 'HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_ACCEPT' => 'application/json',
        ], is_string(...)));

        return $this->client->getResponse()->getStatusCode() < 500 && str_starts_with((string) $this->client->getResponse()->headers->get('Content-Type'), 'application/json') ? self::decode((string) $this->client->getResponse()->getContent()) : [];
    }

    private function token(): string
    {
        return $this->token = $this->token ?: $this->tokenFrom('/patches/'.$this->patch->getId().'/heads');
    }

    private function tokenFrom(string $path): string
    {
        $page = $this->get($path);
        self::assertResponseIsSuccessful();

        return (string) ($page->filter('[data-heads-token-value]')->count() > 0 ? $page->filter('[data-heads-token-value]')->attr('data-heads-token-value') : $page->filter('input[name="_token"]')->first()->attr('value'));
    }

    /** @return array<array-key, mixed> */
    private static function decode(string $json): array
    {
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
