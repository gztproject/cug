// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * Changes to a patch that somebody made and hasn't published yet. They are only on this device, so
 * that they survive a closed page and a missing connection. Signing out removes them, see kept.js.
 */
const START = 'cug-draft-patch-';

export function read(patch) {
    try {
        return JSON.parse(localStorage.getItem(START + patch));
    } catch {
        return null;
    }
}

/** @returns {boolean} false when there is no room for it */
export function write(patch, draft) {
    try {
        localStorage.setItem(START + patch, JSON.stringify(draft));

        return true;
    } catch {
        return false;
    }
}

export const remove = (patch) => localStorage.removeItem(START + patch);

/** @returns {{patch: string, title: string}[]} */
export function all() {
    return Object.keys(localStorage)
        .filter((key) => key.startsWith(START))
        .map((key) => key.slice(START.length))
        .map((patch) => ({ patch, title: read(patch)?.title ?? '' }))
        .filter(({ title }) => title);
}
