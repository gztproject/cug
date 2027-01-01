// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

// What somebody has opened, until the site itself is loaded again. Not stored, so nothing of it stays on the device.
const opened = new Set();

/* stimulusFetch: 'lazy' */
/*
 * A long part of a page that starts closed. Whoever follows a link to it wants to read it, so that opens it: a link
 * on the same page, or one from the search. And whoever opened it finds it open when they come back from a form.
 * The server sends them to this part of the page, but Turbo doesn't hear of that: a browser keeps it to itself where
 * in the page a redirect leads. Without JavaScript it opens by hand.
 */
export default class extends Controller {
    connect() {
        this.part = this.element.closest('[id]');
        this.key = `${location.pathname}#${this.part.id}`;
        if (opened.has(this.key)) {
            this.element.open = true;
        }
        this.look();
    }

    remember() {
        opened[this.element.open ? 'add' : 'delete'](this.key);
    }

    look() {
        this.reveal(location.hash);
    }

    /** The address doesn't change when the same link is used twice. */
    follow(event) {
        const link = event.target.closest?.('a[href*="#"]');
        if (link && link.pathname === location.pathname) {
            this.reveal(link.hash);
        }
    }

    reveal(hash) {
        if (hash === `#${this.part.id}` && !this.element.open) {
            this.element.open = true;
            // The closed page may have been too short to get here.
            this.part.scrollIntoView();
        }
    }
}
