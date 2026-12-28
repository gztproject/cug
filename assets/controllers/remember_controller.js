// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/* Ticked from the start in the installed app. In a browser, which may be somebody else's, it is a choice. */
export default class extends Controller {
    connect() {
        if (matchMedia('(display-mode: standalone)').matches) {
            this.element.checked = true;
        }
    }
}
