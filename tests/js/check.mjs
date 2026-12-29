// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * The checks of the JavaScript. Nothing in the site needs Node; it is only in the development image, for this.
 *
 *   node --experimental-vm-modules tests/js/check.mjs
 *
 * First, every script of ours is read as the browser would read it, so a slip of the keyboard is found here
 * and not on somebody's phone. Then assets/gdtf.js, which has to count the channels of a fixture as the
 * Unbound 512 app does: a patch with a wrong count puts every head after it on a wrong address.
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
