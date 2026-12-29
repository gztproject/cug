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

// A form that came back with something wrong in it: go to the first such field. The page would otherwise stand at
// its top, and with the mistake far below it looks as if nothing had been saved and nothing were wrong.
function showMistake() {
    const first = [...document.querySelectorAll('main .field-invalid, main .form-error[role=alert]')].find((part) => part.offsetParent !== null);
    if (!first) {
        return;
    }
    const field = [...first.querySelectorAll('input:not([type=hidden]), select, textarea')].find((one) => one.offsetParent !== null);
    field?.focus({ preventScroll: true });
    first.scrollIntoView({ block: 'center' });
}
// Turbo puts the page at its top after it has shown the form again, so this has to come later than that.
document.addEventListener('turbo:render', () => setTimeout(showMistake));
addEventListener('DOMContentLoaded', showMistake);
