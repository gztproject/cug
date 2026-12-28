// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { count, isOn, isPossible, keep, turn } from '../kept.js';

/* stimulusFetch: 'lazy' */
/* Turns keeping pages on this device on and off, or keeps everything about one venue at once. */
export default class extends Controller {
    static targets = ['switch', 'count', 'button', 'status'];
    static values = { count: String, progress: String, done: String, failed: String, also: Array };

    connect() {
        this.element.hidden = !isPossible();
        if (this.hasSwitchTarget) {
            this.switchTarget.checked = isOn();
            this.showCount();
        }
        if (this.hasButtonTarget) {
            this.element.hidden = !isOn();
        }
    }

    async toggle() {
        await turn(this.switchTarget.checked);
        this.showCount();
        // The service worker is a moment behind.
        setTimeout(() => this.showCount(), 1000);
    }

    async showCount() {
        const kept = await count();
        this.countTarget.hidden = kept === 0;
        this.countTarget.textContent = this.countValue.replace('#count', kept);
    }

    async all() {
        this.buttonTarget.disabled = true;
        const urls = [...new Set([location.pathname, ...this.alsoValue])];
        const failed = await keep(urls, (done) => {
            this.statusTarget.textContent = this.progressValue.replace('#done', done).replace('#all', urls.length);
        });
        this.statusTarget.textContent = failed === 0 ? this.doneValue : this.failedValue;
        this.buttonTarget.disabled = false;
    }
}
