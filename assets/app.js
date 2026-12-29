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

// Something typed into a form, and then a tap beside it: the bottom of a phone's screen is full of links. Asks before
// the page goes. Only for what was typed, because a tick or a choice is quickly made again, and not where the page
// keeps a draft by itself.
let typed = null;
const isText = (field) => field.matches?.('textarea, input:not([type=checkbox], [type=radio], [type=file], [type=hidden], [type=submit], [type=button], [type=password])');
document.addEventListener('input', (event) => {
    const form = isText(event.target) ? event.target.closest('main form[method=post]:not([data-unguarded])') : null;
    if (form) {
        typed = form;
    }
});
// On its way to be saved. Also for forms that a script sends, which then moves on by itself.
document.addEventListener('submit', (event) => {
    if (event.target === typed) {
        typed = null;
    }
}, true);
// Back with a mistake in it: still not saved.
document.addEventListener('turbo:render', () => {
    typed = document.querySelector('main form[method=post]:not([data-unguarded]):has(.field-invalid)') ?? (typed?.isConnected ? typed : null);
});
document.addEventListener('turbo:before-visit', (event) => {
    if (!typed?.isConnected) {
        return;
    }
    if (confirm(document.body.dataset.unsaved)) {
        typed = null;
    } else {
        event.preventDefault();
    }
});
// Closing the tab, or a link that Turbo doesn't follow. The browser asks in its own words.
addEventListener('beforeunload', (event) => {
    if (typed?.isConnected) {
        event.preventDefault();
    }
});
