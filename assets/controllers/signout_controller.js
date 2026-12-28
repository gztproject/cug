// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { forget } from '../kept.js';
import { count } from '../waiting.js';

/* Nothing of this person stays on the device after they sign out, not even if there is no connection now. */
export default class extends Controller {
    static values = { unsent: String };

    async leave(event) {
        event.preventDefault();
        const unsent = (await count()) > 0 || Object.keys(localStorage).some((key) => key.startsWith('cug-draft-'));
        if (unsent && !confirm(this.unsentValue)) {
            return;
        }
        await forget();
        this.element.submit();
    }
}
