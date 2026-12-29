// SPDX-License-Identifier: AGPL-3.0-or-later
import { stop } from './push.js';

/*
 * Pages on this device, to read without a connection. templates/phone/service_worker.js.twig keeps
 * and gives them out; here they are turned on and off. In the installed app they are on from the
 * start. In a browser, which may be somebody else's, only for whoever turns them on.
 */
const PAGES = 'cug-pages';
const STORES = [PAGES, 'cug-assets', 'cug-pictures', 'cug-documents'];
const CHOICE = 'cug-keep';
const OWNER = 'cug-owner';

export const isInstalled = () => matchMedia('(display-mode: standalone)').matches;

/** Not there without HTTPS. */
export const isPossible = () => 'caches' in window && 'serviceWorker' in navigator;

export const isOn = () => isPossible() && (localStorage.getItem(CHOICE) ?? (isInstalled() ? 'on' : 'off')) === 'on';

export async function turn(on) {
    localStorage.setItem(CHOICE, on ? 'on' : 'off');
    if (on) {
        await caches.open(PAGES);
        await keep([location.pathname]);
        await keepLoaded();
    } else {
        await clear();
    }
}

/** On every page of somebody who is signed in. What belongs to somebody else goes first. */
export async function begin(owner) {
    if (!isPossible()) {
        return;
    }
    if (localStorage.getItem(OWNER) !== owner) {
        await forget();
        localStorage.setItem(OWNER, owner);
    }
    if (isOn()) {
        await caches.open(PAGES);
        await keepLoaded();
    }
}

/** Typefaces and scripts that this page got before the service worker was there to see them. */
async function keepLoaded() {
    await navigator.serviceWorker.ready;
    const loaded = performance.getEntriesByType('resource').map(({ name }) => new URL(name)).filter((url) => url.origin === location.origin && url.pathname.startsWith('/assets/'));
    await Promise.all(loaded.map((url) => fetch(url).catch(() => {})));
}

/** Opens pages in the background, a few at a time, so that the service worker keeps them. */
export async function keep(urls, progress = () => {}) {
    const left = [...urls];
    let done = 0;
    let failed = 0;
    const work = async () => {
        while (left.length > 0) {
            const response = await fetch(left.shift(), { headers: { Accept: 'text/html,*/*' } }).catch(() => null);
            // Read to the end, or the service worker's copy never gets there.
            await response?.arrayBuffer().catch(() => {});
            failed += response?.ok ? 0 : 1;
            progress(++done);
        }
    };
    await Promise.all([work(), work(), work(), work()]);

    return failed;
}

export async function count() {
    return isPossible() && (await caches.has(PAGES)) ? (await (await caches.open(PAGES)).keys()).length : 0;
}

/** Everything that signing out has to take along, also photos that weren't sent and patches that weren't published. */
export async function forget() {
    await stop().catch(() => {});
    if (!isPossible()) {
        return;
    }
    await clear();
    await caches.delete('cug-waiting');
    Object.keys(localStorage).filter((key) => key.startsWith('cug-')).forEach((key) => localStorage.removeItem(key));
}

async function clear() {
    await Promise.all(STORES.map((name) => caches.delete(name)));
}
