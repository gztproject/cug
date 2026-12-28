// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Says when the connection is gone, and that a page is a copy kept on this device. A form that
 * doesn't reach the server would otherwise look as if nothing had been pressed.
 */
export default class extends Controller {
    static values = { lost: String, failed: String, kept: String, again: String };

    connect() {
        const { kept } = document.body.dataset;
        if (kept) {
            this.show(this.keptValue.replace('#when', this.format(new Date(kept))));
        } else if (!navigator.onLine) {
            this.lost();
        }
    }

    lost() {
        if (!document.body.dataset.kept) {
            this.show(this.lostValue);
        }
    }

    failed() {
        this.show(navigator.onLine ? this.failedValue : this.lostValue);
    }

    back() {
        this.element.hidden = true;
        this.element.removeAttribute('role');
        if (document.body.dataset.kept) {
            const link = document.createElement('a');
            link.href = location.href;
            link.textContent = this.againValue;
            this.element.replaceChildren(link);
            this.element.hidden = false;
        }
    }

    show(text) {
        this.element.hidden = false;
        // Read aloud at once.
        this.element.setAttribute('role', 'alert');
        this.element.textContent = text;
    }

    /** As everywhere on the site: 28. 12. 2026, 14:30. */
    format(date) {
        return `${date.getDate()}. ${date.getMonth() + 1}. ${date.getFullYear()}, ${date.getHours()}:${String(date.getMinutes()).padStart(2, '0')}`;
    }
}
