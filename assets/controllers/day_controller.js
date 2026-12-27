// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * A calendar beside a day field. The day is written as 27. 12. 2026 in the text field, and that is
 * what gets sent. The browser's own date field would write it in the browser's language, so it stays
 * invisible and only lends its calendar. Without JavaScript the text field is enough.
 */
export default class extends Controller {
    static targets = ['text', 'button', 'picker'];

    connect() {
        this.buttonTarget.hidden = !('showPicker' in this.pickerTarget);
    }

    open() {
        const typed = /^\s*(\d{1,2})\s*\.\s*(\d{1,2})\s*\.\s*(\d{4})/.exec(this.textTarget.value);
        this.pickerTarget.value = typed ? `${typed[3]}-${typed[2].padStart(2, '0')}-${typed[1].padStart(2, '0')}` : '';
        this.pickerTarget.showPicker();
    }

    pick() {
        const [year, month, day] = this.pickerTarget.value.split('-').map(Number);
        this.textTarget.value = day ? `${day}. ${month}. ${year}` : '';
        this.textTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }
}
