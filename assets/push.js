// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * Notifications on this device. The browser registers it with its maker's push service, and this
 * site gets the address and the keys, see App\Push\Pusher. What arrives is shown by the service worker.
 */
// When this device last told the server where to send to. There only while notifications are on.
const TOLD = 'cug-push';
const DAILY = 24 * 60 * 60 * 1000;

/** Safari on an iPhone has this only for a site on the home screen. */
export const isPossible = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

export const isBlocked = () => isPossible() && Notification.permission === 'denied';

export async function isOn() {
    return isPossible() && Notification.permission === 'granted' && localStorage.getItem(TOLD) !== null && (await subscription()) !== null;
}

/** Only from a click, or the browser doesn't ask. @returns whether they are on now */
export async function turnOn() {
    // Before anything else is waited for: Safari forgets the click.
    if ((await Notification.requestPermission()) !== 'granted') {
        return false;
    }
    await tell();

    return true;
}

export async function turnOff() {
    const current = await subscription();
    await stop();
    if (current) {
        const { token } = await site();
        await post('/notifications/off', token, { endpoint: current.endpoint });
    }
}

/** @returns how many devices it was sent to */
export async function test() {
    const { token } = await site();

    return (await (await post('/notifications/test', token, {})).json()).sent;
}

/** Once a day, because a browser may change the address, and the server its key, without saying so. */
export async function renew() {
    const told = Number(localStorage.getItem(TOLD) ?? 0);
    if (told > 0 && Date.now() - told > DAILY && isPossible() && Notification.permission === 'granted') {
        await tell();
    }
}

/** Without asking the server, which finds out when it next sends something. Also works without a connection. */
export async function stop() {
    localStorage.removeItem(TOLD);
    await (await subscription())?.unsubscribe();
}

async function tell() {
    const { key, token } = await site();
    const { pushManager } = await navigator.serviceWorker.ready;
    let current = await pushManager.getSubscription();
    if (current && encode(current.options.applicationServerKey) !== key) {
        await current.unsubscribe();
        current = null;
    }
    current ??= await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
    await post('/notifications/on', token, { endpoint: current.endpoint, public_key: encode(current.getKey('p256dh')), auth_token: encode(current.getKey('auth')) });
    localStorage.setItem(TOLD, Date.now());
}

async function subscription() {
    // Not "ready", which waits forever where there is no service worker.
    const registration = isPossible() ? await navigator.serviceWorker.getRegistration() : null;

    return (await registration?.pushManager.getSubscription()) ?? null;
}

async function site() {
    return (await checked(await fetch('/notifications/key', { headers: { Accept: 'application/json' } }))).json();
}

async function post(path, token, fields) {
    return checked(await fetch(path, { method: 'POST', body: new URLSearchParams({ _token: token, ...fields }), headers: { Accept: 'application/json' } }));
}

function checked(response) {
    // Somebody whose session ended gets the page for signing in.
    if (!response.ok || response.redirected) {
        throw new Error(`The server answered ${response.status}.`);
    }

    return response;
}

function encode(buffer) {
    return btoa(String.fromCharCode(...new Uint8Array(buffer ?? []))).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');
}
