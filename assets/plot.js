// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * Where the heads of a patch are, as the patch editor moves them about on its drawing. Nothing here touches
 * the page, so it can be checked without a browser.
 *
 * A place is {x, y} in millimetres from the middle of the front edge of the stage: x to the right as the
 * audience sees it, y away from the audience. A bar is {name, spot, flown, distance, offset, length, height},
 * as the space has it; one that nobody measured has no distance.
 */

/** Places that nobody measured better are kept to five centimetres. */
const STEP = 50;

/** One name for a bar, whatever its capitals and spaces. As App\Stage\Bar::key does it. */
export const barKey = (name) => (name ?? '').trim().replace(/\s+/g, ' ').toLocaleLowerCase();

// Just left of the middle rounds to minus zero, which is no other place and would look like one. Adding zero makes it zero.
const round = (millimetres) => Math.round(millimetres / STEP) * STEP + 0;

/**
 * Flown or on the floor: the kind of its bar says it, because a boom has a name and stands on the floor.
 * Only without a bar that the space knows does the height say it, and without either nobody knows.
 *
 * @param {Map<string, object>} bars by barKey
 * @returns {'flown'|'floor'|'unknown'}
 */
export function sheetOf(head, bars) {
    const bar = bars.get(barKey(head.bar));
    if (bar) {
        return bar.flown ? 'flown' : 'floor';
    }

    return Number.isInteger(head.z) ? (head.z > 0 ? 'flown' : 'floor') : 'unknown';
}

/**
 * Where something that was let go at a place belongs: on a boom or a stand that is near, otherwise on the
 * nearest bar that runs past it, otherwise where it is.
 *
 * @param {{x: number, y: number}} place
 * @param {Iterable<object>} bars those that can be seen
 * @param {number} reach how near counts, in millimetres
 * @returns {{x: number, y: number, bar: ?object}}
 */
export function snap(place, bars, reach) {
    const measured = [...bars].filter((bar) => bar.distance !== null);
    const away = (bar) => Math.hypot(place.x - (bar.offset ?? 0), place.y - bar.distance);
    const spot = measured.filter((bar) => bar.spot && away(bar) <= reach).sort((a, b) => away(a) - away(b))[0];
    if (spot) {
        return { x: spot.offset ?? 0, y: spot.distance, bar: spot };
    }
    // A bar of a known length ends somewhere. One without a length runs across the whole stage.
    const reaches = (bar) => bar.length === null || Math.abs(place.x - (bar.offset ?? 0)) <= bar.length / 2 + reach;
    const line = measured.filter((bar) => !bar.spot && reaches(bar) && Math.abs(place.y - bar.distance) <= reach)
        .sort((a, b) => Math.abs(place.y - a.distance) - Math.abs(place.y - b.distance))[0];

    return line ? { x: round(place.x), y: line.distance, bar: line } : { x: round(place.x), y: round(place.y), bar: null };
}

/**
 * Puts a head where it was let go. On a bar it takes the name of the bar and its height; off a bar that
 * the space has measured it loses both again. A boom says nothing about the height: its heads are one
 * above the other.
 *
 * @param {Map<string, object>} bars by barKey
 * @param {{x: number, y: number, bar: ?object}} to as snap() gives it
 */
export function carry(head, to, bars) {
    const from = bars.get(barKey(head.bar));
    head.x = to.x;
    head.y = to.y;
    if (to.bar) {
        head.bar = to.bar.name;
        if (!to.bar.spot && to.bar.height !== null) {
            head.z = to.bar.height;
        }
    } else if (from && from.distance !== null) {
        head.bar = null;
        if (!from.spot && (head.z ?? null) === from.height) {
            head.z = null;
        }
    }
}

/**
 * Heads at one spot would hide each other, so each is drawn a little to the right of the one before.
 *
 * @param {Array<{x: number, y: number}>} heads those that have a place
 * @returns {Map<object, number>} how many are at its spot before it
 */
export function piles(heads) {
    const seen = new Map();

    return new Map(heads.map((head) => {
        const key = `${head.x} ${head.y}`;
        const before = seen.get(key) ?? 0;
        seen.set(key, before + 1);

        return [head, before];
    }));
}
