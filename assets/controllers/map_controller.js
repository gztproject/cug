// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { addPlace, createMap } from '../map.js';

/* stimulusFetch: 'lazy' */
/* A venue and what is near it. */
export default class extends Controller {
    static values = { settings: Object, places: Array };

    connect() {
        this.map = createMap(this.element, this.settingsValue);
        this.placesValue.forEach((place) => addPlace(this.map, place));
        const here = this.placesValue[0];
        this.map.setView([here.latitude, here.longitude], 14);
    }

    disconnect() {
        this.map.remove();
    }
}
