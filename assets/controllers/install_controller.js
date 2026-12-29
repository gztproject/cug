// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { isInstalled } from '../kept.js';
import { offer, takeOffer } from '../phone.js';

// Not one of the names that signing out clears, see forget() in assets/kept.js. A "no" is meant to last.
const ASKED = 'install-asked';

const isApple = () => /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
const isPhone = () => isApple() || /Android/.test(navigator.userAgent);

/* stimulusFetch: 'lazy' */
/*
 * Installing the site as an app: with a button in browsers that let a page ask, and in words in the others.
 * It is on the account page for whoever looks for it. With "offer" it is on the start page, on phones
 * and tablets only, and once: whatever somebody answers there, this device doesn't ask again.
 */
export default class extends Controller {
    static targets = ['button', 'steps', 'question', 'android', 'apple'];
    static values = { offer: Boolean };

    connect() {
        if (this.offerValue) {
            this.element.hidden = !isPhone() || isInstalled() || navigator.standalone === true || localStorage.getItem(ASKED) !== null;
            return;
        }
        this.update = () => {
            this.buttonTarget.hidden = offer === null;
            this.stepsTarget.hidden = offer !== null;
        };
        window.addEventListener('cug:installable', this.update);
        this.update();
    }

    disconnect() {
        window.removeEventListener('cug:installable', this.update);
    }

    async install() {
        // It can be used only once.
        await takeOffer()?.prompt();
        this.update();
    }

    async accept() {
        localStorage.setItem(ASKED, 'yes');
        const taken = takeOffer();
        if (taken) {
            this.element.hidden = true;
            await taken.prompt();
        } else {
            this.questionTarget.hidden = true;
            (isApple() ? this.appleTarget : this.androidTarget).hidden = false;
        }
    }

    decline() {
        localStorage.setItem(ASKED, 'no');
        this.element.hidden = true;
    }
}
