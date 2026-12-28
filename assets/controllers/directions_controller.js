// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * On a phone, directions open in its own navigation app, which also works without a connection.
 * Everywhere else, and without JavaScript, the link leads to the map on the web.
 */
export default class extends Controller {
    static values = { latitude: Number, longitude: Number, name: String };

    connect() {
        const place = `${this.latitudeValue},${this.longitudeValue}`;
        if (/Android/i.test(navigator.userAgent)) {
            // Whichever app they have chosen for this, or Android asks. The name is what the pin is called.
            const name = this.nameValue.replace(/[()]/g, ' ').trim();
            this.element.href = `geo:${place}?q=${place}${name ? `(${encodeURIComponent(name)})` : ''}`;
        } else if (/iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1)) {
            // An iPad says that it is a Mac. "geo:" does nothing on either, this opens Maps.
            this.element.href = `https://maps.apple.com/?daddr=${place}`;
        }
    }
}
