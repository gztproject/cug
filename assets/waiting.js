// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * Photos and files that wait on this device until they are sent: taken where there was no
 * connection, or shared by another app. Each knows the address of the form it is meant for, or
 * none yet. The service worker puts shared ones into the same store.
 */
const STORE = 'cug-waiting';

export const isPossible = () => 'caches' in window;

export async function add(files, target) {
    const cache = await caches.open(STORE);
    const now = Date.now();
    await Promise.all([...files].map((file, index) => cache.put(`/waiting/${now}-${index}`, new Response(file, {
        headers: { 'Content-Type': file.type || 'application/octet-stream', 'X-Name': encodeURIComponent(file.name), 'X-Target': target },
    }))));
    // Otherwise a browser may clear them away when space gets short.
    await navigator.storage?.persist?.().catch(() => {});
}

/** @returns {Promise<{key: string, name: string, target: ?string, taken: Date, file: File}[]>} the oldest first */
export async function all() {
    if (!isPossible() || !(await caches.has(STORE))) {
        return [];
    }
    const cache = await caches.open(STORE);
    const files = await Promise.all((await cache.keys()).map(async (request) => {
        const key = new URL(request.url).pathname;
        const kept = await cache.match(request);
        const name = decodeURIComponent(kept.headers.get('X-Name') ?? 'file');
        const type = kept.headers.get('Content-Type') ?? '';

        return { key, name, target: kept.headers.get('X-Target'), taken: new Date(Number(key.match(/(\d+)-\d+$/)[1])), file: new File([await kept.blob()], name, { type }) };
    }));

    return files.sort((a, b) => a.key.localeCompare(b.key, 'en', { numeric: true }));
}

export async function count() {
    return isPossible() && (await caches.has(STORE)) ? (await (await caches.open(STORE)).keys()).length : 0;
}

export async function remove(keys) {
    const cache = await caches.open(STORE);
    await Promise.all(keys.map((key) => cache.delete(key)));
}

export async function aim(keys, target) {
    const files = (await all()).filter((one) => keys.includes(one.key));
    const cache = await caches.open(STORE);
    await Promise.all(files.map((one) => cache.put(one.key, new Response(one.file, {
        headers: { 'Content-Type': one.file.type || 'application/octet-stream', 'X-Name': encodeURIComponent(one.name), 'X-Target': target },
    }))));
}

/** A page that is a kept copy means the server didn't answer a moment ago, whatever the phone says about its network. */
export const isReachable = () => navigator.onLine && !document.body.dataset.kept;
