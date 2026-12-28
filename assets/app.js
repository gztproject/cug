// SPDX-License-Identifier: AGPL-3.0-or-later
// Stylesheets are linked in templates/base.html.twig: importing them here would need
// "data:" in the content security policy for scripts.
import './stimulus_bootstrap.js';
import './phone.js';

// A link to a place on the same page only scrolls there. Turbo would fetch the whole page again.
document.addEventListener('turbo:click', (event) => {
    const url = new URL(event.detail.url);
    if (url.hash && url.href.split('#')[0] === location.href.split('#')[0]) {
        event.preventDefault();
    }
});
