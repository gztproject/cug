// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * Reads a GDTF file (DIN SPEC 15800) here in the browser: a ZIP with a description.xml. For a
 * patch only the names, the modes and how many channels they have matter. So the file never
 * leaves the device, and it works without a connection.
 */
const MOST_SLOTS = 512;
const MOST_TEXT = 100;
const MOST_XML = 32 * 1024 * 1024;

export class GdtfProblem extends Error {}

/** @returns {Promise<{brand: string, model: string, modes: {name: string, channels: number}[]}>} */
export async function readGdtf(file) {
    const text = withoutTail(await description(file));
    // No fixture file has a document type, and with one the text could grow without end.
    const page = /<!DOCTYPE|<!ENTITY/i.test(text) ? null : new DOMParser().parseFromString(text, 'application/xml');
    const type = page?.documentElement.nodeName === 'GDTF' && !page.querySelector('parsererror') ? child(page.documentElement, 'FixtureType') : null;
    const brand = clean(type?.getAttribute('Manufacturer'));
    const model = clean(type?.getAttribute('LongName')) || clean(type?.getAttribute('Name'));
    if (!brand || !model) {
        throw new GdtfProblem('not_gdtf');
    }
    const modes = readModes(type);
    if (modes.length === 0) {
        throw new GdtfProblem('no_modes');
    }

    return { brand, model, modes };
}

function readModes(type) {
    const tops = [...child(type, 'Geometries')?.children ?? []];
    const topOf = new Map();
    for (const top of tops) {
        for (const part of [top, ...top.querySelectorAll('*')]) {
            const name = part.getAttribute('Name');
            if (name !== null && !['GeometryReference', 'Break'].includes(part.nodeName) && !topOf.has(name)) {
                topOf.set(name, top);
            }
        }
    }
    const modes = [];
    for (const mode of children(child(type, 'DMXModes'), 'DMXMode')) {
        const channels = count(mode, tops, topOf);
        if (channels >= 1 && channels <= MOST_SLOTS) {
            modes.push({ name: clean(mode.getAttribute('Name')) || `Mode ${modes.length + 1}`, channels });
        }
    }

    return modes;
}

/** How many addresses a mode takes, or 0 if that can't be told. */
function count(mode, tops, topOf) {
    const used = tops.filter((top) => top.getAttribute('Name') === mode.getAttribute('Geometry'));
    // A part that is there several times, such as a pixel, has its channels once for each place.
    const places = new Map();
    for (const place of used.flatMap((top) => [...top.querySelectorAll('GeometryReference')])) {
        const starts = new Map(children(place, 'Break').map((one) => [number(one.getAttribute('DMXBreak')) ?? 1, number(one.getAttribute('DMXOffset')) ?? 1]));
        places.set(place.getAttribute('Geometry'), [...places.get(place.getAttribute('Geometry')) ?? [], starts]);
    }
    // Some fixtures have several addresses. The parts of each follow one another.
    const taken = new Map();
    for (const channel of children(child(mode, 'DMXChannels'), 'DMXChannel')) {
        const offsets = (channel.getAttribute('Offset') ?? '').split(',').filter((offset) => /^\s*\d+\s*$/.test(offset)).map(Number);
        const own = number(channel.getAttribute('DMXBreak'));
        const top = topOf.get(channel.getAttribute('Geometry'));
        const copies = top && !used.includes(top) ? places.get(top.getAttribute('Name')) ?? [] : [];
        for (const starts of copies.length > 0 ? copies : [new Map()]) {
            const part = own ?? [...starts.keys()][0] ?? 1;
            const slots = taken.get(part) ?? new Set();
            taken.set(part, slots);
            for (const offset of offsets) {
                const slot = (starts.get(part) ?? 1) + offset - 1;
                if (slots.has(slot) || slot < 1 || slot > MOST_SLOTS) {
                    return 0;
                }
                slots.add(slot);
            }
        }
    }

    return [...taken.values()].reduce((sum, slots) => sum + Math.max(0, ...slots), 0);
}

/** Many files of well-known manufacturers have a zero after the last line, which no parser takes. */
function withoutTail(text) {
    let end = text.length;
    while (end > 0 && text.charCodeAt(end - 1) <= 32) {
        end--;
    }

    return text.slice(0, end);
}

const children = (parent, name) => [...parent?.children ?? []].filter((element) => element.nodeName === name);
const child = (parent, name) => children(parent, name)[0] ?? null;
const clean = (text) => [...(text ?? '').replace(/[\p{Cc}\u2028\u2029]+/gu, ' ').trim()].slice(0, MOST_TEXT).join('').trim();

function number(text) {
    const value = Number((text ?? '').trim() || NaN);

    return Number.isInteger(value) ? value : null;
}

/** The text of description.xml. Only the directory of the ZIP and this one part are read. */
async function description(file) {
    const view = async (from, to) => new DataView(await file.slice(from, to).arrayBuffer());
    const tail = await view(Math.max(0, file.size - 65557), file.size);
    let end = tail.byteLength - 22;
    while (end >= 0 && tail.getUint32(end, true) !== 0x06054b50) {
        end--;
    }
    if (end < 0) {
        throw new GdtfProblem('not_gdtf');
    }
    const start = tail.getUint32(end + 16, true);
    const list = await view(start, start + tail.getUint32(end + 12, true));
    for (let at = 0; at + 46 <= list.byteLength && list.getUint32(at, true) === 0x02014b50;) {
        const [method, packed, name] = [list.getUint16(at + 10, true), list.getUint32(at + 20, true), list.getUint16(at + 28, true)];
        if (at + 46 + name <= list.byteLength && new TextDecoder().decode(new Uint8Array(list.buffer, at + 46, name)) === 'description.xml') {
            const offset = list.getUint32(at + 42, true);
            const head = await view(offset, offset + 30);
            if (head.byteLength < 30 || ![0, 8].includes(method)) {
                break;
            }
            const from = offset + 30 + head.getUint16(26, true) + head.getUint16(28, true);

            return unpack(file.slice(from, from + packed), method === 8);
        }
        at += 46 + name + list.getUint16(at + 30, true) + list.getUint16(at + 32, true);
    }
    throw new GdtfProblem('not_gdtf');
}

async function unpack(part, isPacked) {
    const reader = (isPacked ? part.stream().pipeThrough(new DecompressionStream('deflate-raw')) : part.stream()).getReader();
    const decoder = new TextDecoder();
    let text = '';
    for (let size = 0; ;) {
        const { done, value } = await reader.read().catch(() => { throw new GdtfProblem('not_gdtf'); });
        if (done) {
            return text + decoder.decode();
        }
        size += value.byteLength;
        if (size > MOST_XML) {
            await reader.cancel().catch(() => {});
            throw new GdtfProblem('too_large');
        }
        text += decoder.decode(value, { stream: true });
    }
}
