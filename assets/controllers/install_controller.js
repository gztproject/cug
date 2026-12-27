// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { offer, takeOffer } from '../phone.js';

/* stimulusFetch: 'lazy' */
/* A button to install the site as an app, in browsers that let a page ask. The others get the steps in words. */
export default class extends Controller {
    static targets = ['button', 'steps'];

    connect() {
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
}
