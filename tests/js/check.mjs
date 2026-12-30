// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * The checks of the JavaScript. Nothing in the site needs Node; it is only in the development image, for this.
 *
 *   node --experimental-vm-modules tests/js/check.mjs
 *
 * First, every script of ours is read as the browser would read it, so a slip of the keyboard is found here
 * and not on somebody's phone. Then assets/gdtf.js, which has to count the channels of a fixture as the
 * Unbound 512 app does: a patch with a wrong count puts every head after it on a wrong address. Then
 * assets/plot.js, which decides where a head that is let go on the drawing of a plot belongs.
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { deflateRawSync } from 'node:zlib';
import { DOMParser } from './xml.mjs';

const root = new URL('../../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const scripts = (folder) => readdirSync(new URL(folder, root)).filter((name) => name.endsWith('.js')).map((name) => folder + name);

test('every script can be read', () => {
    const ours = [...scripts('assets/'), ...scripts('assets/controllers/')];
    assert.ok(ours.length >= 30, 'Fewer scripts than there are: the folders have moved.');
    assert.throws(() => new vm.SourceTextModule('const = 1;'), SyntaxError, 'This way of reading finds nothing.');
    for (const path of ours) {
        assert.doesNotThrow(() => new vm.SourceTextModule(read(path), { identifier: path }), path);
    }
});

/**
 * Reading a script finds no name that hides one it imports: that is allowed, and then calling it fails only
 * when somebody gets there. It happened with the arrow keys of the patch editor.
 */
test('no script gives a name it imports to something else', () => {
    const hidden = (source) => {
        const imported = [...source.matchAll(/^import\s+(?:(\w+)\s*,?\s*)?(?:\{([^}]*)\})?\s*from\s/gm)]
            .flatMap(([, whole, named]) => [whole, ...(named ?? '').split(',').map((one) => one.trim().split(/\s+as\s+/).pop())])
            .filter(Boolean);

        return imported.filter((name) => new RegExp(`\\b(?:const|let|var)\\s+(?:[\\[{][^=;]*)?\\b${name}\\b(?![^=;]*:)`).test(source));
    };
    assert.deepEqual(hidden("import { a, step as go } from './x.js';\nfunction f() { const go = 1; }"), ['go'], 'This way of looking finds nothing.');
    assert.deepEqual(hidden("import { a } from './x.js';\nconst [b, a] = [1, 2];"), ['a']);
    assert.deepEqual(hidden("import one, { a } from './x.js';\nconst b = a + one;"), []);
    for (const path of [...scripts('assets/'), ...scripts('assets/controllers/')]) {
        assert.deepEqual(hidden(read(path)), [], path);
    }
});

test('the service worker can be read', () => {
    // Made from a template with a few values in it, and each is JSON, so "null" stands for them here.
    const template = read('templates/phone/service_worker.js.twig');
    assert.ok(!/\{%|\{#/.test(template), 'The template now has more than values in it. This check has to learn to fill it in.');
    assert.doesNotThrow(() => new vm.Script(template.replace(/\{\{.*?\}\}/g, 'null'), { filename: 'service_worker.js' }));
});

// --- Fixture files ---

globalThis.DOMParser = DOMParser;
const gdtf = new vm.SourceTextModule(read('assets/gdtf.js'), { identifier: 'assets/gdtf.js' });
await gdtf.link(() => { throw new Error('assets/gdtf.js stands by itself.'); });
await gdtf.evaluate();
const { readGdtf, GdtfProblem } = gdtf.namespace;

/** A ZIP with one or more parts, packed or not, as a fixture file is one. */
function zip(parts, packed = false) {
    const local = [];
    const directory = [];
    let at = 0;
    for (const [name, text] of Object.entries(parts)) {
        const plain = Buffer.from(text);
        const data = packed ? deflateRawSync(plain) : plain;
        const head = Buffer.alloc(30);
        head.writeUInt32LE(0x04034b50, 0);
        head.writeUInt16LE(packed ? 8 : 0, 8);
        head.writeUInt32LE(data.length, 18);
        head.writeUInt32LE(plain.length, 22);
        head.writeUInt16LE(Buffer.byteLength(name), 26);
        const entry = Buffer.alloc(46);
        entry.writeUInt32LE(0x02014b50, 0);
        entry.writeUInt16LE(packed ? 8 : 0, 10);
        entry.writeUInt32LE(data.length, 20);
        entry.writeUInt32LE(plain.length, 24);
        entry.writeUInt16LE(Buffer.byteLength(name), 28);
        entry.writeUInt32LE(at, 42);
        local.push(head, Buffer.from(name), data);
        directory.push(entry, Buffer.from(name));
        at += 30 + Buffer.byteLength(name) + data.length;
    }
    const list = Buffer.concat(directory);
    const end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50, 0);
    end.writeUInt16LE(Object.keys(parts).length, 8);
    end.writeUInt16LE(Object.keys(parts).length, 10);
    end.writeUInt32LE(list.length, 12);
    end.writeUInt32LE(at, 16);

    return new Blob([...local, list, end]);
}

const channel = (offset, more = '') => `<DMXChannel Offset="${offset}" ${more}/>`;
const mode = (name, geometry, channels) => `<DMXMode Name="${name}" Geometry="${geometry}"><DMXChannels>${channels.join('')}</DMXChannels></DMXMode>`;
const fixture = (modes, geometries = '<Geometry Name="Base"><Beam Name="Lamp"/></Geometry>', type = 'Manufacturer="Izmišljeno" Name="Žaromet" LongName="Žaromet 300"') => (
    `<?xml version="1.0" encoding="UTF-8"?>\n<GDTF DataVersion="1.2"><FixtureType ${type}><Geometries>${geometries}</Geometries><DMXModes>${modes.join('')}</DMXModes></FixtureType></GDTF>\n`
);
const modesOf = async (xml, packed = false) => (await readGdtf(zip({ 'description.xml': xml }, packed))).modes;
const refused = (xml, why) => assert.rejects(readGdtf(xml instanceof Blob ? xml : zip({ 'description.xml': xml })), (problem) => problem instanceof GdtfProblem && problem.message === why);

test('names, and one channel for each address', async () => {
    const read = await readGdtf(zip({ 'description.xml': fixture([
        mode('Osnovni', 'Base', [channel('1'), channel('2'), channel('3')]),
        mode('', 'Base', [channel('1')]),
    ]) }));
    assert.deepEqual(read, { brand: 'Izmišljeno', model: 'Žaromet 300', modes: [{ name: 'Osnovni', channels: 3 }, { name: 'Mode 2', channels: 1 }] });
});

test('the short name where there is no long one', async () => {
    const read = await readGdtf(zip({ 'description.xml': fixture([mode('A', 'Base', [channel('1')])], undefined, 'Manufacturer="Izmišljeno" Name="Žaromet"') }));
    assert.equal(read.model, 'Žaromet');
});

test('fine channels take two addresses, and virtual ones none', async () => {
    assert.deepEqual(await modesOf(fixture([mode('16 bit', 'Base', [channel('1,2'), channel('3,4'), channel('5'), channel(''), channel('None')])])), [{ name: '16 bit', channels: 5 }]);
});

test('a mode is as long as its last address, also with a gap', async () => {
    assert.deepEqual(await modesOf(fixture([mode('Z luknjo', 'Base', [channel('1'), channel('2'), channel('10')])])), [{ name: 'Z luknjo', channels: 10 }]);
});

test('a part that is there several times has its channels at each place', async () => {
    const bar = `<Geometry Name="Bar">${[1, 4, 7, 10].map((start, index) => `<GeometryReference Name="P${index + 1}" Geometry="Pixel"><Break DMXBreak="1" DMXOffset="${start}"/></GeometryReference>`).join('')}</Geometry>`
        + '<Geometry Name="Pixel"><Beam Name="PixelBeam"/></Geometry>';
    const rgb = [channel('1', 'Geometry="PixelBeam"'), channel('2', 'Geometry="PixelBeam"'), channel('3', 'Geometry="PixelBeam"')];
    assert.deepEqual(await modesOf(fixture([mode('12', 'Bar', rgb)], bar)), [{ name: '12', channels: 12 }]);
    // With a master in front, on the bar itself.
    const shifted = bar.replaceAll(/DMXOffset="(\d+)"/g, (whole, start) => `DMXOffset="${Number(start) + 1}"`);
    assert.deepEqual(await modesOf(fixture([mode('13', 'Bar', [channel('1', 'Geometry="Bar"'), ...rgb])], shifted)), [{ name: '13', channels: 13 }]);
});

test('a fixture with two addresses is as long as both together', async () => {
    assert.deepEqual(await modesOf(fixture([mode('Dva', 'Base', [channel('1'), channel('2'), channel('3'), channel('1', 'DMXBreak="2"'), channel('2', 'DMXBreak="2"')])])), [{ name: 'Dva', channels: 5 }]);
});

test('a mode that can not be counted is left out, and a fixture needs one that can', async () => {
    const twice = mode('Dvakrat', 'Base', [channel('1'), channel('1')]);
    const long = mode('Predolg', 'Base', [channel('513')]);
    const empty = mode('Prazen', 'Base', []);
    assert.deepEqual(await modesOf(fixture([twice, long, empty, mode('Dober', 'Base', [channel('1')])])), [{ name: 'Dober', channels: 1 }]);
    await refused(fixture([twice, long, empty]), 'no_modes');
});

test('packed, and with the zero that some manufacturers leave after the last line', async () => {
    const xml = fixture([mode('A', 'Base', [channel('1'), channel('2')])]);
    assert.deepEqual(await modesOf(xml, true), [{ name: 'A', channels: 2 }]);
    assert.deepEqual(await modesOf(`${xml}\0`), [{ name: 'A', channels: 2 }]);
});

test('what is no fixture file is refused', async () => {
    await refused(new Blob(['not a zip at all']), 'not_gdtf');
    await refused(zip({ 'other.xml': fixture([mode('A', 'Base', [channel('1')])]) }), 'not_gdtf');
    await refused('<Rig><FixtureType Manufacturer="A" Name="B"/></Rig>', 'not_gdtf');
    await refused(fixture([mode('A', 'Base', [channel('1')])]).replace('<GDTF', '<GDTF><Open>'), 'not_gdtf');
    await refused(fixture([mode('A', 'Base', [channel('1')])], undefined, 'Name="Brez znamke"'), 'not_gdtf');
    // A document type could make the text grow without end, and no fixture file has one.
    await refused(fixture([mode('A', 'Base', [channel('1')])]).replace('<GDTF', '<!DOCTYPE GDTF [<!ENTITY a "a">]>\n<GDTF'), 'not_gdtf');
});

test('description.xml is found among other parts', async () => {
    const file = zip({ 'thumbnail.svg': '<svg/>', 'description.xml': fixture([mode('A', 'Base', [channel('1')])]), 'models/base.3ds': 'x'.repeat(300) }, true);
    assert.equal((await readGdtf(file)).modes[0].channels, 1);
});

// --- The plot ---

/*
 * assets/plot.js decides where a head that is let go on the drawing belongs. What it writes goes into the
 * venue file as it is, so it has to be whole millimetres, and a head has to be on the bar it was put on.
 */
const plot = new vm.SourceTextModule(read('assets/plot.js'), { identifier: 'assets/plot.js' });
await plot.link(() => { throw new Error('assets/plot.js stands by itself.'); });
await plot.evaluate();
const { barKey, carry, direction, held, piles, sheetOf, snap, step } = plot.namespace;

const bar = (name, values = {}) => ({ name, spot: false, flown: true, distance: null, offset: null, length: null, height: null, ...values });
const house = [
    bar('Cug 1', { distance: 1500, height: 6000 }),
    bar('Cug 2', { distance: 1700, height: 6500 }),
    bar('Rampa', { flown: false, distance: 200, length: 4000, height: 0 }),
    bar('Stolp levo', { spot: true, flown: false, distance: 2000, offset: -5600, height: 3000 }),
    bar('Most', { distance: -3000, height: 7000 }),
    bar('Galerija'),
];
const byKey = new Map(house.map((one) => [barKey(one.name), one]));
// 12 units of a drawing with 67 of them to a metre.
const near = 180;

test('a name of a bar is the same whatever its capitals and spaces', () => {
    assert.equal(barKey('  CUG \t 2 '), 'cug 2');
    assert.equal(barKey(null), '');
    assert.equal(byKey.get(barKey('stolp  LEVO')).name, 'Stolp levo');
});

test('a head that is let go near a bar is on it, and otherwise where it is', () => {
    const on = snap({ x: 1234.4, y: 1640.2 }, house, near);
    assert.deepEqual([on.x, on.y, on.bar.name], [1250, 1700, 'Cug 2'], 'The nearer of two bars, and five centimetres along it.');
    assert.equal(snap({ x: 0, y: 1590 }, house, near).bar.name, 'Cug 1');
    assert.deepEqual(snap({ x: 1234.4, y: 3333.3 }, house, near), { x: 1250, y: 3350, bar: null });
    assert.equal(snap({ x: 0, y: -2900 }, house, near).bar.name, 'Most', 'In front of the edge too.');
    // What comes out goes into the file as it is.
    for (const place of [{ x: -0.4, y: 0.4 }, { x: 999999.9, y: -1234.5 }, { x: 12.3, y: 1699.9 }]) {
        const to = snap(place, house, near);
        assert.ok(Number.isInteger(to.x) && Number.isInteger(to.y), JSON.stringify(to));
    }
    assert.equal(Object.is(snap({ x: -0.4, y: 3000 }, house, near).x, -0), false, 'No minus zero either: the editor would take it for a change.');
    assert.equal(Object.is(snap({ x: 0, y: -0.4 }, house, near).y, -0), false);
});

test('a boom is one spot, and a bar of a known length ends', () => {
    assert.deepEqual(snap({ x: -5500, y: 2100 }, house, near), { x: -5600, y: 2000, bar: byKey.get('stolp levo') });
    assert.equal(snap({ x: -5300, y: 2100 }, house, near).bar, null, 'Too far from it.');
    assert.equal(snap({ x: 1900, y: 250 }, house, near).bar.name, 'Rampa');
    assert.equal(snap({ x: 2100, y: 250 }, house, near).bar.name, 'Rampa', 'A little past its end still counts.');
    assert.equal(snap({ x: 3000, y: 250 }, house, near).bar, null);
    assert.equal(snap({ x: 0, y: 0 }, [bar('Galerija')], near).bar, null, 'A bar that nobody measured is nowhere.');
});

// A truss by the left wall, a fly bar that crosses it, and a truss that hangs at an angle.
const turned = [
    bar('Truss levo', { distance: 4000, offset: -5000, length: 6000, angle: 90, height: 5500 }),
    bar('Cug 3', { distance: 4000, height: 6200 }),
    bar('Poševni', { distance: 3000, offset: 3000, length: 5000, angle: 45, height: 5000 }),
];
const turnedByKey = new Map(turned.map((one) => [barKey(one.name), one]));

test('a bar along the stage takes hold of what is let go beside it', () => {
    assert.deepEqual(direction(turned[0]), [0, 1]);
    assert.deepEqual(direction(turned[1]), [1, 0]);
    const on = snap({ x: -4900, y: 2233 }, turned, near);
    // At the wall, and in steps of five centimetres from the edge of the stage.
    assert.deepEqual([on.x, on.y, on.bar.name], [-5000, 2250, 'Truss levo']);
    assert.equal(snap({ x: -5000, y: 700 }, turned, near).bar, null, 'It ends three metres from its middle.');
    assert.equal(snap({ x: -5000, y: 900 }, turned, near).bar.name, 'Truss levo', 'A little past its end still counts.');
    assert.equal(snap({ x: -4700, y: 2233 }, turned, near).bar, null, 'Too far beside it.');
    assert.equal(snap({ x: -4900, y: 4010 }, turned, near).bar.name, 'Cug 3', 'Where two cross, the nearer one.');
    assert.equal(snap({ x: -4990, y: 4100 }, turned, near).bar.name, 'Truss levo');
});

test('at an angle the steps are counted along the bar from its middle', () => {
    const on = snap({ x: 4000, y: 4100 }, [turned[2]], near);
    // 1485 mm along it, kept to 1500: that is 1061 to the right and 1061 to the back.
    assert.deepEqual([on.x, on.y, on.bar.name], [4061, 4061, 'Poševni']);
    assert.equal(snap({ x: 4000, y: 4400 }, [turned[2]], near).bar, null, 'Too far beside it.');
    assert.equal(snap({ x: 5000, y: 5000 }, [turned[2]], near).bar, null, 'Past its end.');
    assert.deepEqual(snap({ x: 3000.3, y: 2999.6 }, [turned[2]], near), { x: 3000, y: 3000, bar: turned[2] });
});

test('a typed length keeps a head on its bar', () => {
    const [truss, cug, slanted] = turned;
    assert.deepEqual(held(cug, { x: 1000, y: null }, 'x'), { x: 1000, y: 4000 });
    assert.equal(held(cug, { x: 1000, y: 3000 }, 'x'), null, 'What somebody typed stays.');
    assert.deepEqual(held(cug, { x: 1000, y: 3000 }, 'bar'), { x: 1000, y: 4000 });
    assert.equal(held(cug, { x: 1000, y: null }, 'y'), null, 'What was cleared stays empty.');
    assert.equal(held(cug, { x: null, y: null }, 'bar'), null);
    // Along the stage it is the side that the bar knows.
    assert.deepEqual(held(truss, { x: null, y: 2500 }, 'y'), { x: -5000, y: 2500 });
    assert.deepEqual(held(truss, { x: 123, y: 2500 }, 'bar'), { x: -5000, y: 2500 });
    assert.equal(held(truss, { x: 123, y: 2500 }, 'y'), null);
    assert.equal(held(truss, { x: null, y: 2500 }, 'x'), null);
    // At 45 degrees a metre to the right is a metre to the back.
    assert.deepEqual(held(slanted, { x: 4000, y: null }, 'x'), { x: 4000, y: 4000 });
    assert.deepEqual(held(slanted, { x: 4000, y: 4000 }, 'x'), { x: 4000, y: 4000 });
    assert.deepEqual(held(slanted, { x: 4000, y: 2000 }, 'y'), { x: 2000, y: 2000 });
    assert.deepEqual(held(slanted, { x: 4000, y: 2000 }, 'bar'), { x: 4000, y: 4000 });
    assert.deepEqual(held(slanted, { x: null, y: 2000 }, 'bar'), { x: 2000, y: 2000 });
    assert.equal(held(slanted, { x: null, y: null }, 'bar'), null);
});

test('the arrow keys move a head along its bar, whichever way that runs', () => {
    const onTruss = { x: -5000, y: 2500, z: 5500, bar: 'truss levo' };
    step(onTruss, turnedByKey, 0, 50);
    assert.deepEqual(onTruss, { x: -5000, y: 2550, z: 5500, bar: 'truss levo' });
    step(onTruss, turnedByKey, -50, 0);
    assert.deepEqual(onTruss, { x: -5050, y: 2550, z: null, bar: null }, 'Sideways it leaves the bar, and the height that was the bar\'s.');

    const onCug = { x: 0, y: 4000, z: 6200, bar: 'Cug 3' };
    step(onCug, turnedByKey, 500, 0);
    assert.deepEqual(onCug, { x: 500, y: 4000, z: 6200, bar: 'Cug 3' });
    step(onCug, turnedByKey, 0, -50);
    assert.deepEqual(onCug, { x: 500, y: 3950, z: null, bar: null });

    const onSlanted = { x: 3000, y: 3000, z: 5000, bar: 'Poševni' };
    step(onSlanted, turnedByKey, 50, 0);
    assert.deepEqual(onSlanted, { x: 3035, y: 3035, z: 5000, bar: 'Poševni' }, 'Five centimetres along it, not to the right.');
    step(onSlanted, turnedByKey, -50, 0);
    assert.deepEqual([onSlanted.x, onSlanted.y], [3000, 3000]);
    step(onSlanted, turnedByKey, 0, 50);
    assert.equal(onSlanted.bar, null, 'At 45 degrees left and right are along it, and up and down take it off.');

    const free = { x: 100, y: 100, z: null, bar: null };
    step(free, turnedByKey, 50, 0);
    step(free, turnedByKey, 0, 50);
    assert.deepEqual(free, { x: 150, y: 150, z: null, bar: null });
});

test('on a bar a head takes its name and height, and off it loses them again', () => {
    const head = { name: 'Par 1', x: null, y: null, z: null, bar: null };
    carry(head, snap({ x: 1000, y: 1700 }, house, near), byKey);
    assert.deepEqual(head, { name: 'Par 1', x: 1000, y: 1700, z: 6500, bar: 'Cug 2' });
    carry(head, snap({ x: 1000, y: 3300 }, house, near), byKey);
    assert.deepEqual(head, { name: 'Par 1', x: 1000, y: 3300, z: null, bar: null });

    // A height that somebody typed is theirs, and so is a bar the space doesn't have.
    const typed = { x: 0, y: 1700, z: 5000, bar: 'Cug 2' };
    carry(typed, snap({ x: 0, y: 4000 }, house, near), byKey);
    assert.deepEqual(typed, { x: 0, y: 4000, z: 5000, bar: null });
    const elsewhere = { x: 0, y: 0, z: null, bar: 'Galerija desno' };
    carry(elsewhere, snap({ x: 500, y: 4000 }, house, near), byKey);
    assert.equal(elsewhere.bar, 'Galerija desno');
});

test('the heads of a boom are one above the other', () => {
    const head = { x: null, y: null, z: 1500, bar: null };
    carry(head, snap({ x: -5600, y: 2000 }, house, near), byKey);
    assert.deepEqual(head, { x: -5600, y: 2000, z: 1500, bar: 'Stolp levo' }, 'The boom is 3 m high and says nothing about this head.');
    carry(head, snap({ x: 0, y: 5000 }, house, near), byKey);
    assert.deepEqual(head, { x: 0, y: 5000, z: 1500, bar: null });
});

test('the kind of the bar says what is flown, and only then the height', () => {
    assert.equal(sheetOf({ bar: 'cug 2', z: 0 }, byKey), 'flown');
    assert.equal(sheetOf({ bar: 'Stolp levo', z: 3000 }, byKey), 'floor', 'A boom has a height and stands on the floor.');
    assert.equal(sheetOf({ bar: 'Nekaj', z: 4000 }, byKey), 'flown');
    assert.equal(sheetOf({ bar: null, z: 0 }, byKey), 'floor');
    assert.equal(sheetOf({ bar: null, z: -1500 }, byKey), 'floor', 'In a pit.');
    assert.equal(sheetOf({ bar: null, z: null }, byKey), 'unknown');
    assert.equal(sheetOf({}, byKey), 'unknown');
});

test('heads at one spot are counted, so that each can be drawn beside the last', () => {
    const heads = [{ x: 0, y: 0 }, { x: -5600, y: 2000 }, { x: -5600, y: 2000 }, { x: 0, y: 2000 }, { x: -5600, y: 2000 }];
    assert.deepEqual([...piles(heads).values()], [0, 0, 1, 0, 2]);
});
