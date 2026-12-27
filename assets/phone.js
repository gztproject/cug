// SPDX-License-Identifier: AGPL-3.0-or-later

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
