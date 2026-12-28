// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { createMap, L, pin, whereAmI } from '../map.js';

/* stimulusFetch: 'lazy' */
/*
 * Picks where a venue is: from its address, from the phone, or by hand on the map. The two number
 * fields hold the result and work without this too.
 */
export default class extends Controller {
    static targets = ['tools', 'map', 'status', 'button', 'name', 'address', 'postalCode', 'city', 'country', 'latitude', 'longitude'];
    static values = { settings: Object, texts: Object, lookup: String, token: String, start: Array };

    connect() {
        this.toolsTarget.hidden = false;
        this.map = createMap(this.mapTarget, this.settingsValue);
        this.map.setView(this.startValue, 8);
        this.map.on('click', ({ latlng }) => this.set(latlng));
        this.show(16);
    }

    disconnect() {
        this.map.remove();
        this.marker = null;
    }

    /** The number fields were changed by hand. */
    typed() {
        this.show();
    }

    async find() {
        const fields = new FormData();
        fields.set('_token', this.tokenValue);
        for (const field of ['name', 'address', 'postalCode', 'city', 'country']) {
            fields.set(field, this[`${field}Target`].value);
        }
        await this.busy(async () => {
            const response = await fetch(this.lookupValue, { method: 'POST', body: fields, headers: { Accept: 'application/json' } });
            if (response.status === 429) {
                return this.textsValue.too_many;
            }
            if (!response.ok) {
                return this.textsValue.unavailable;
            }
            const { found } = await response.json();
            if (!found) {
                return this.textsValue.nothing;
            }
            this.set([found.latitude, found.longitude], found.exact ? 17 : 13);

            return (found.exact ? this.textsValue.found : this.textsValue.only_town).replace('%label%', found.label);
        }, this.textsValue.unavailable);
    }

    async here() {
        await this.busy(async () => {
            const { latitude, longitude } = await whereAmI();
            this.set([latitude, longitude], 17);

            return this.textsValue.here;
        }, this.textsValue.denied);
    }

    async busy(work, failed) {
        this.buttonTargets.forEach((button) => { button.disabled = true; });
        this.statusTarget.textContent = this.textsValue.searching;
        try {
            this.statusTarget.textContent = await work();
        } catch {
            this.statusTarget.textContent = failed;
        } finally {
            this.buttonTargets.forEach((button) => { button.disabled = false; });
        }
    }

    set(position, zoom) {
        const { lat, lng } = L.latLng(position).wrap();
        this.latitudeTarget.value = lat.toFixed(6);
        this.longitudeTarget.value = lng.toFixed(6);
        this.show(zoom);
    }

    show(zoom) {
        const [lat, lng] = [this.latitudeTarget.valueAsNumber, this.longitudeTarget.valueAsNumber];
        if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90) {
            this.marker?.remove();
            this.marker = null;
            return;
        }
        if (this.marker) {
            this.marker.setLatLng([lat, lng]);
        } else {
            this.marker = L.marker([lat, lng], { ...pin('here', this.textsValue.pin), draggable: true }).addTo(this.map);
            this.marker.on('dragend', () => this.set(this.marker.getLatLng()));
        }
        if (zoom) {
            this.map.setView([lat, lng], zoom);
        } else if (!this.map.getBounds().contains([lat, lng])) {
            this.map.panTo([lat, lng]);
        }
    }
}
