// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * Where the heads of a patch are, as the patch editor moves them about on its drawing. Nothing here touches
 * the page, so it can be checked without a browser.
 *
 * A place is {x, y} in millimetres from the middle of the front edge of the stage: x to the right as the
 * audience sees it, y away from the audience. A bar is {name, spot, flown, distance, offset, length, angle,
 * height}, as the space has it; one that nobody measured has no distance. Its angle is in degrees: 0 for a
 * bar across the stage, 90 for one along it, and its distance and offset say where its middle is.
 */

/** Places that nobody measured better are kept to five centimetres. */
const STEP = 50;

/** One name for a bar, whatever its capitals and spaces. As App\Stage\Bar::key does it. */
export const barKey = (name) => (name ?? '').trim().replace(/\s+/g, ' ').toLocaleLowerCase();

// Just left of the middle rounds to minus zero, which is no other place and would look like one. Adding zero makes it zero.
const round = (millimetres) => Math.round(millimetres / STEP) * STEP + 0;

/**
 * Which way a bar runs: how far to the right and how far to the back one step along it goes.
 * As App\Stage\Bar::direction does it.
 *
 * @returns {[number, number]}
 */
export function direction(bar) {
    const angle = bar.angle ?? 0;
    if (angle === 0) {
        return [1, 0];
    }
    if (Math.abs(angle) === 90) {
        return [0, 1];
    }

    return [Math.cos((angle * Math.PI) / 180), Math.sin((angle * Math.PI) / 180)];
}

/** How far along a bar a place is from its middle, and how far beside it. */
function against(bar, place) {
    const [right, back] = direction(bar);
    const x = place.x - (bar.offset ?? 0);
    const y = place.y - bar.distance;

    return { along: x * right + y * back, beside: Math.abs(y * right - x * back) };
}

/**
 * The place on a bar that is nearest to another place. Across or along the stage it keeps to the steps of
 * the stage, so that the numbers stay round. At an angle the steps are counted along the bar from its middle.
 */
function onto(bar, place) {
    const [right, back] = direction(bar);
    if (back === 0) {
        return { x: round(place.x), y: bar.distance };
    }
    if (right === 0) {
        return { x: bar.offset ?? 0, y: round(place.y) };
    }
    const along = round(against(bar, place).along);

    return { x: Math.round((bar.offset ?? 0) + along * right) + 0, y: Math.round(bar.distance + along * back) + 0 };
}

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
    // A bar of a known length ends somewhere. One without a length runs on.
    const reaches = (bar) => bar.length === null || Math.abs(against(bar, place).along) <= bar.length / 2 + reach;
    const line = measured.filter((bar) => !bar.spot && reaches(bar) && against(bar, place).beside <= reach)
        .sort((a, b) => against(a, place).beside - against(b, place).beside)[0];

    return line ? { ...onto(line, place), bar: line } : { x: round(place.x), y: round(place.y), bar: null };
}

/**
 * Keeps a head on its bar when a length was typed for it: the other length follows. A bar across the stage
 * says how far back, one along the stage how far to the side, and that is only filled in when the bar is
 * chosen or nothing is there yet, and never when it was itself typed or cleared. At an angle the two belong
 * together, so the one that wasn't typed follows.
 *
 * @param {'bar'|'x'|'y'} field what was typed
 * @returns {?{x: number, y: number}} null where there is nothing to go by
 */
export function held(bar, head, field) {
    const [right, back] = direction(bar);
    const middle = { x: bar.offset ?? 0, y: bar.distance };
    const [hasX, hasY] = [Number.isInteger(head.x), Number.isInteger(head.y)];
    if (back === 0) {
        return field !== 'y' && hasX && (field === 'bar' || !hasY) ? { x: head.x, y: middle.y } : null;
    }
    if (right === 0) {
        return field !== 'x' && hasY && (field === 'bar' || !hasX) ? { x: middle.x, y: head.y } : null;
    }
    if (hasX && (field !== 'y' || !hasY)) {
        return { x: head.x, y: Math.round(middle.y + ((head.x - middle.x) * back) / right) + 0 };
    }

    return hasY ? { x: Math.round(middle.x + ((head.y - middle.y) * right) / back) + 0, y: head.y } : null;
}

/**
 * Moves a head a step with the arrow keys. Along its bar it stays on it: left and right on a bar across the
 * stage, up and down on one along it, and at an angle whichever of the two the bar runs more. Any other way
 * takes it off the bar, as dragging it away does.
 *
 * @param {Map<string, object>} bars by barKey
 * @param {number} right millimetres to the right, or 0
 * @param {number} back millimetres to the back, or 0
 */
export function step(head, bars, right, back) {
    const bar = bars.get(barKey(head.bar));
    const line = bar && !bar.spot && bar.distance !== null ? bar : null;
    const [runsRight, runsBack] = line ? direction(line) : [1, 0];
    const isAlong = right !== 0 ? Math.abs(runsRight) >= Math.abs(runsBack) : Math.abs(runsBack) > Math.abs(runsRight);
    if (!isAlong) {
        carry(head, { x: head.x + right, y: head.y + back, bar: null }, bars);
    } else if (runsBack === 0 || runsRight === 0) {
        Object.assign(head, { x: head.x + right, y: head.y + back });
    } else {
        // The way the key points, as far as the bar goes that way.
        const way = Math.sign(right * runsRight + back * runsBack) * Math.hypot(right, back);
        Object.assign(head, { x: Math.round(head.x + way * runsRight) + 0, y: Math.round(head.y + way * runsBack) + 0 });
    }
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
