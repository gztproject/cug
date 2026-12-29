// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { isInstalled } from '../kept.js';
import { isBlocked, isOn, isPossible, test, turnOff, turnOn } from '../push.js';

const ASKED = 'cug-push-asked';

/* stimulusFetch: 'lazy' */
/* Notifications on this device: a switch on the account page, and an offer that the installed app makes once. */
export default class extends Controller {
    static targets = ['switch', 'elsewhere', 'status', 'test'];
    static values = { offer: Boolean, blocked: String, failed: String, on: String, sent: String, none: String };

    async connect() {
        if (this.offerValue) {
            this.element.hidden = !isInstalled() || !isPossible() || Notification.permission !== 'default' || localStorage.getItem(ASKED) !== null;
            return;
        }
        this.element.hidden = !window.isSecureContext;
        this.elsewhereTarget.hidden = isPossible();
        this.switchTarget.closest('label').hidden = !isPossible();
        await this.show();
    }

    async toggle() {
        this.say('');
        this.switchTarget.disabled = true;
        const wanted = this.switchTarget.checked;
        try {
            await (wanted ? turnOn() : turnOff());
            if (wanted && (await isOn())) {
                this.say(this.onValue);
            }
        } catch {
            this.say(this.failedValue);
        }
        this.switchTarget.disabled = false;
        await this.show();
    }

    async accept() {
        localStorage.setItem(ASKED, 'yes');
        try {
            if (await turnOn()) {
                this.say(this.onValue);
                this.element.querySelectorAll('button').forEach((button) => { button.hidden = true; });
            } else {
                this.element.hidden = true;
            }
        } catch {
            this.say(this.failedValue);
        }
    }

    decline() {
        localStorage.setItem(ASKED, 'no');
        this.element.hidden = true;
    }

    async test() {
        this.testTarget.disabled = true;
        try {
            this.say((await test()) > 0 ? this.sentValue : this.noneValue);
        } catch {
            this.say(this.failedValue);
        }
        this.testTarget.disabled = false;
    }

    async show() {
        const on = await isOn();
        this.switchTarget.checked = on;
        this.testTarget.hidden = !on;
        if (isBlocked()) {
            this.say(this.blockedValue);
        }
    }

    say(text) {
        this.statusTarget.textContent = text;
        this.statusTarget.hidden = text === '';
    }
}
