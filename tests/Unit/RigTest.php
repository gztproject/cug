<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Patch\PatchHead;
use App\Rig\InvalidRig;
use App\Rig\Rig;
use App\Rig\RigComparison;
use App\Rig\RigDifference;
use App\Rig\RigFixture;
use App\Rig\RigReader;
use App\Rig\RigView;
use App\Tests\Support\SampleRigs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Process\Process;

final class RigTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
    }

    public function testReadsLightsAndBoxes(): void
    {
        $rig = $this->read(SampleRigs::hall());
        self::assertSame(['1.6', 'Izmislek', 0], [$rig->version, $rig->provider, $rig->withoutBox]);
        self::assertSame([1, 2], $rig->universes());
        self::assertSame(['Profil 750' => 4], $rig->types());

        [$first, $second, $floor, $bare] = $rig->fixtures;
        self::assertSame(['1', 'Profil 1', 'Izmislek', 'Profil 750', 'Osnovni', 'Luči', 'Prvi cug'], [$first->id, $first->name, $first->maker(), $first->typeName(), $first->mode, $first->layer, $first->hangsOn]);
        self::assertSame([-2000, -1000, 5000], $first->at);
        self::assertEquals([0, 0, -1], $first->beam);
        self::assertEquals([0, 0, 1], $floor->beam);
        // A running number, universe and address with a point, and the first channel of the second universe.
        self::assertSame([[[1, 1]], [[1, 25]], [[2, 1]], []], [$first->addresses, $second->addresses, $floor->addresses, $bare->addresses]);

        [$stage, $bar] = $rig->shapes;
        self::assertSame(['object', 'Praktikabel', 'truss', 'Cev'], [$stage->kind, $stage->name, $bar->kind, $bar->name]);
        // glTF: 2 m wide, 0.4 m high and 1 m to the back.
        self::assertSame([[-1000, 0, 0], [1000, 1000, 400]], [$stage->corners[0], $stage->corners[7]]);
        self::assertSame([[-3000, -1025, 5075], [3000, -975, 5125]], [$bar->corners[0], $bar->corners[7]]);
    }

    public function testWhatIsInsideSomethingMovesWithIt(): void
    {
        // Turned by a quarter, so what was to the right is now to the back.
        $rig = $this->read(SampleRigs::rig('<Layer name="A"><Matrix>{1,0,0}{0,1,0}{0,0,1}{0,0,1000}</Matrix><ChildList><GroupObject name="G"><Matrix>{0,1,0}{-1,0,0}{0,0,1}{500,0,0}</Matrix><ChildList>'
            .SampleRigs::fixture('1', 'A', null, [2000, 0, 0]).'</ChildList></GroupObject></ChildList></Layer>'));
        self::assertSame([500, 2000, 1000], $rig->fixtures[0]->at);
    }

    public function testSymbolsAreResolvedAndCantMultiplyForEver(): void
    {
        $symbols = '<Symdef uuid="S0"><ChildList><Geometry3D fileName="a.glb"/></ChildList></Symdef>';
        for ($level = 1; $level <= 8; ++$level) {
            $symbols .= '<Symdef uuid="S'.$level.'"><ChildList>'.str_repeat('<Symbol symdef="s'.($level - 1).'"/>', 20).'</ChildList></Symdef>';
        }
        $object = static fn (string $symbol): string => SampleRigs::layer('A', '<SceneObject name="O"><Geometries><Symbol symdef="'.$symbol.'"/></Geometries></SceneObject>');
        $files = ['a.glb' => SampleRigs::glb([0, 0, 0], [1, 1, 1])];
        self::assertCount(20, $this->read(SampleRigs::rig($object('s1'), $files, $symbols))->shapes);
        self::assertLessThanOrEqual(5000, \count($this->read(SampleRigs::rig($object('s8'), $files, $symbols))->shapes));
        self::assertCount(0, $this->read(SampleRigs::rig($object('x'), $files, '<Symdef uuid="x"><ChildList><Symbol symdef="x"/></ChildList></Symdef>'))->shapes);
    }

    public function testModelsAreFoundTurnedAndLeftOut(): void
    {
        $rig = $this->read(SampleRigs::rig(
            SampleRigs::layer('A', SampleRigs::object('Obrnjen', 'A.GLB', [0, 0, 0]), SampleRigs::object('Brez končnice', 'b', [0, 0, 0]), SampleRigs::object('Manjka', 'ni.glb', [0, 0, 0]), SampleRigs::object('Pokvarjen', 'c.glb', [0, 0, 0]), SampleRigs::object('Pot', '../../etc/passwd', [0, 0, 0])),
            // A quarter turn around the height.
            ['a.glb' => SampleRigs::glb([0, 0, 0], [3, 1, 1], ['rotation' => [0, 0.70710678, 0, 0.70710678], 'scale' => [2, 1, 1], 'translation' => [0, 5, 0]]), 'b.3ds' => SampleRigs::model3ds([[0, 0, 0], [10, 20, 30]]), 'c.glb' => 'glTF'.str_repeat("\xff", 40)],
        ));
        self::assertSame(['Obrnjen', 'Brez končnice'], array_column($rig->shapes, 'name'));
        self::assertSame(3, $rig->withoutBox);
        self::assertSame([[0, 0, 5000], [1000, 6000, 6000]], [$rig->shapes[0]->corners[0], $rig->shapes[0]->corners[7]]);
    }

    /** One real program leaves a zero at the end of the description. */
    public function testReadsADescriptionWithStrayControlCharacters(): void
    {
        self::assertCount(1, $this->read(SampleRigs::zip(['generalscenedescription.xml' => '<GeneralSceneDescription><Scene><Layers>'.SampleRigs::layer('A', SampleRigs::fixture('1', "Luč\x07", '99999999999', [0, 0, 0]))."</Layers></Scene></GeneralSceneDescription>\n\0"]))->fixtures);
    }

    #[TestWith(['0'])]
    #[TestWith(['-5'])]
    #[TestWith(['1.513'])]
    #[TestWith(['0.5'])]
    #[TestWith(['x'])]
    #[TestWith([''])]
    #[TestWith(['99999999'])]
    public function testAnAddressThatCantBeIsNone(string $address): void
    {
        self::assertSame([], $this->read(SampleRigs::rig(SampleRigs::layer('A', SampleRigs::fixture('1', 'A', $address, [0, 0, 0]))))->fixtures[0]->addresses);
    }

    #[DataProvider('refused')]
    public function testRefusesWhatIsNoRigOrDoesHarm(string $bytes, string $reason): void
    {
        $this->expectExceptionObject(new InvalidRig($reason));
        $this->read($bytes);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        $scene = static fn (string $before, string $inside = ''): string => SampleRigs::zip(['GeneralSceneDescription.xml' => $before.'<GeneralSceneDescription><Scene><Layers>'.$inside.'</Layers></Scene></GeneralSceneDescription>']);
        yield 'empty' => ['', 'rig.refused.not_a_rig'];
        yield 'no archive' => [str_repeat('to ni arhiv ', 100), 'rig.refused.not_a_rig'];
        yield 'no scene' => [SampleRigs::zip(['beri.txt' => 'x']), 'rig.refused.not_a_rig'];
        yield 'no XML' => [SampleRigs::zip(['GeneralSceneDescription.xml' => 'x']), 'rig.refused.not_a_rig'];
        yield 'other XML' => [SampleRigs::zip(['GeneralSceneDescription.xml' => '<html/>']), 'rig.refused.not_a_rig'];
        yield 'cut off' => [substr(SampleRigs::hall(), 0, 600), 'rig.refused.not_a_rig'];
        yield 'reads a file' => [$scene('<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]>', '<Layer name="&a;"/>'), 'rig.refused.not_a_rig'];
        yield 'entities that multiply' => [$scene('<!DOCTYPE x [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;">]>'), 'rig.refused.not_a_rig'];
        yield 'entities in UTF-16' => [SampleRigs::zip(['GeneralSceneDescription.xml' => mb_convert_encoding('<!DOCTYPE x [<!ENTITY a "a">]><GeneralSceneDescription><Scene/></GeneralSceneDescription>', 'UTF-16LE', 'UTF-8')]), 'rig.refused.not_a_rig'];
        yield 'grows when unpacked' => [SampleRigs::zip(['GeneralSceneDescription.xml' => str_repeat(' ', 30 * 1024 * 1024)], claims: 100), 'rig.refused.too_large'];
        yield 'too many lights' => [SampleRigs::rig(SampleRigs::layer('A', ...array_fill(0, 5001, '<Fixture/>'))), 'rig.refused.too_large'];
    }

    /** What the process that opens the archive can reach: the file itself, and nothing else. */
    public function testTheReaderIsLockedIn(): void
    {
        $own = $this->file('own');
        $other = $this->file('other');
        $command = $this->reader()->command($own);
        $script = array_search(\dirname(__DIR__, 2).'/bin/read-mvr.php', $command, true);
        self::assertIsInt($script);
        $probe = \sprintf('echo json_encode([@file_get_contents(%s), @file_get_contents(%s), @file_get_contents("/proc/self/environ"), @file_get_contents("/etc/passwd"), @scandir(%s), @file_put_contents("/tmp/cug-rig-probe", "x"), @unlink(%2$s), (bool) @stream_socket_client("udp://127.0.0.1:53"), array_keys(getenv())]);', var_export($own, true), var_export($other, true), var_export(\dirname(__DIR__, 2), true));
        $process = new Process([...\array_slice($command, 0, $script), '-r', $probe], '/', input: RigReader::withoutNetwork());
        $process->mustRun();
        self::assertSame(['own', false, false, false, false, false, false, false, ['LC_ALL']], json_decode($process->getOutput(), true));
        self::assertFileExists($other);
    }

    public function testIsReadOnlyOnce(): void
    {
        $reader = $this->reader();
        $path = $this->file(SampleRigs::hall());
        $reader->read($path, 'a');
        file_put_contents($path, 'spremenjeno');
        self::assertCount(4, $reader->read($path, 'a')->fixtures);
        $this->expectException(InvalidRig::class);
        $reader->read($path, 'b');
    }

    public function testDrawsFromAboveAndFromTheFront(): void
    {
        $rig = $this->read(SampleRigs::hall());
        $above = RigView::fromAbove($rig);
        $front = RigView::fromTheFront($rig);
        self::assertNotNull($above);
        self::assertNotNull($front);
        // The audience is at the bottom, so what is at the front is further down.
        self::assertSame([[-200, 100], [200, 100], [0, -150], [0, -100]], array_map(static fn (array $light): array => [$light['x'], $light['y']], $above->fixtures));
        self::assertSame([[-200, -500], [200, -500], [0, -20], [0, -450]], array_map(static fn (array $light): array => [$light['x'], $light['y']], $front->fixtures));
        self::assertGreaterThan($front->fixtures[0]['y'], $front->fixtures[0]['toY'], 'It hangs, so it shines down.');
        self::assertLessThan($front->fixtures[2]['y'], $front->fixtures[2]['toY'], 'It stands, so it shines up.');
        self::assertSame(['1', '2', '11', ''], array_column($above->fixtures, 'label'));
        self::assertSame('object', $above->shapes[0]['kind'], 'What hangs higher is drawn later.');
        self::assertSame('-100,-100 100,-100 100,0 -100,0', $above->shapes[0]['points']);
        self::assertNull(RigView::fromAbove($this->read(SampleRigs::rig(''))));
    }

    public function testComparesWithAPatch(): void
    {
        $rig = $this->read(SampleRigs::rig(SampleRigs::layer('A',
            SampleRigs::fixture('1', 'Enaka', '1', [0, 0, 0]), SampleRigs::fixture('2', 'Preštevilčena', '10', [0, 0, 0]), SampleRigs::fixture('3', 'Prestavljena', '20', [0, 0, 0]),
            SampleRigs::fixture('4', 'Nova', '30', [0, 0, 0]), SampleRigs::fixture('5', 'Skupni naslov', '40', [0, 0, 0]), SampleRigs::fixture('6', 'Skupni naslov', '40', [0, 0, 0]), SampleRigs::fixture('', 'Brez številke', '50', [0, 0, 0]))));
        $head = static fn (?int $number, int $address): PatchHead => new PatchHead($number, 'Glava', 'Profil', null, 1, $address, 1);
        $comparison = RigComparison::of($rig, [$head(1, 1), $head(22, 10), $head(3, 25), $head(6, 40), $head(5, 40), $head(9, 50), $head(77, 60)]);

        self::assertSame(4, $comparison->same);
        self::assertSame([['number', 'Preštevilčena', 10], ['address', 'Prestavljena', 25], ['not_in_patch', 'Nova', null], ['not_in_rig', null, 60]], array_map(static fn (RigDifference $difference): array => [$difference->what(), $difference->fixture?->name, $difference->head?->address], $comparison->differences));
    }

    public function testListsByNumberAsPeopleCount(): void
    {
        $fixture = static fn (string $id, int $address): RigFixture => new RigFixture(1, $id, '', '', '', '', '', [0, 0, 0], [0, 0, -1], [[1, $address]]);
        $rig = new Rig('1.6', '', [$fixture('', 9), $fixture('10', 1), $fixture('', 2), $fixture('2', 5)], [], 0);
        self::assertSame(['2', '10', '', ''], array_column($rig->inOrder(), 'id'));
        self::assertSame([[1, 2]], $rig->inOrder()[2]->addresses);
    }

    private function read(string $bytes): Rig
    {
        return $this->reader()->read($this->file($bytes), 'x');
    }

    private function reader(): RigReader
    {
        return new RigReader(new ArrayAdapter(), new NullLogger(), \dirname(__DIR__, 2));
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rig');
        self::assertIsString($path);
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }
}
