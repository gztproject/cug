// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Says when the connection is gone. A form that doesn't reach the server would otherwise look
 * as if nothing had been pressed.
 */
export default class extends Controller {
    static values = { lost: String, failed: String };

    connect() {
        if (!navigator.onLine) {
            this.lost();
        }
    }

    lost() {
        this.show(this.lostValue);
    }

    failed() {
        this.show(navigator.onLine ? this.failedValue : this.lostValue);
    }

    back() {
        this.element.hidden = true;
        this.element.removeAttribute('role');
    }

    show(text) {
        this.element.hidden = false;
        // Read aloud at once.
        this.element.setAttribute('role', 'alert');
        this.element.textContent = text;
    }
}
