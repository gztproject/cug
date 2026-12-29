// SPDX-License-Identifier: AGPL-3.0-or-later
import { begin, isOn, keep } from './kept.js';
import { renew } from './push.js';

/** The browser's own offer to install the site, kept until somebody presses the button for it. */
export let offer = null;

export function takeOffer() {
    const taken = offer;
    offer = null;

    return taken;
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    offer = event;
    window.dispatchEvent(new Event('cug:installable'));
});

// Not there without HTTPS. The site works the same without it, only a lost connection looks worse.
navigator.serviceWorker?.register('/service-worker.js', { updateViaCache: 'none' }).catch(() => {});

document.addEventListener('turbo:load', async () => {
    const { user, kept } = document.body.dataset;
    if (!user) {
        return;
    }
    await begin(user);
    // Not worth a word if it doesn't work: tomorrow is another day.
    renew().catch(() => {});
    // Where they go next, so that it can be read there even if nobody opened it before.
    const ahead = [...document.querySelectorAll('a[data-keep]')].map((link) => link.pathname);
    if (ahead.length > 0 && !kept && isOn()) {
        await navigator.serviceWorker.ready;
        // And the page for photos that can't be sent there.
        await keep([...new Set(ahead), '/waiting']);
    }
});
