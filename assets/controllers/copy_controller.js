// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/**
 * An address that is shown once, such as a calendar link, with a button that copies it. On a phone the
 * other way is to press on a long address and hope that all of it gets selected.
 */
export default class extends Controller {
    static targets = ['source', 'button'];

    static values = { done: String };

    connect() {
        // Not there without HTTPS. The field can still be copied by hand.
        this.buttonTarget.hidden = !navigator.clipboard;
        this.label = this.buttonTarget.textContent;
    }

    select() {
        this.sourceTarget.select();
    }

    async copy() {
        try {
            await navigator.clipboard.writeText(this.sourceTarget.value);
        } catch {
            // Not allowed here. Selected, so that the keyboard or a long press does the rest.
            this.sourceTarget.focus();
            this.sourceTarget.select();

            return;
        }
        this.buttonTarget.textContent = this.doneValue;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.buttonTarget.textContent = this.label; }, 2500);
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}
