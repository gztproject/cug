// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { count } from '../waiting.js';

/* stimulusFetch: 'lazy' */
/* Reminds of photos that wait on this device. */
export default class extends Controller {
    static targets = ['count'];

    async connect() {
        const waiting = await count();
        this.countTarget.textContent = waiting;
        this.element.hidden = waiting === 0;
    }
}
