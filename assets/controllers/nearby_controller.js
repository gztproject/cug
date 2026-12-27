// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { addPlace, createMap, L, pin, whereAmI } from '../map.js';

/* stimulusFetch: 'lazy' */
/*
 * All venues on a map, sorted by distance once the person asks for it. The location is only
 * used here, in the browser, and never sent anywhere.
 */
export default class extends Controller {
    static targets = ['button', 'status', 'map', 'list', 'place', 'nearest', 'how', 'name', 'due'];
    static values = { settings: Object, texts: Object, limit: Number };

    async connect() {
        this.buttonTarget.hidden = this.placeTargets.length === 0;
        if (this.hasMapTarget && this.placeTargets.length > 0) {
            this.map = createMap(this.mapTarget, this.settingsValue);
            const all = this.placeTargets.map((item) => {
                const link = item.querySelector('a');
                return addPlace(this.map, { name: link.querySelector('.row-title').textContent, latitude: item.dataset.latitude, longitude: item.dataset.longitude, url: link.href });
            });
            this.map.fitBounds(L.featureGroup(all).getBounds(), { padding: [40, 40], maxZoom: 14 });
        }

        // Somebody who has allowed it before needn't press the button again.
        const permission = await navigator.permissions?.query({ name: 'geolocation' }).catch(() => null);
        if (permission?.state === 'granted' && this.element.isConnected && this.placeTargets.length > 0) {
            this.locate();
        }
    }

    disconnect() {
        this.map?.remove();
        this.map = null;
    }

    async locate() {
        this.statusTarget.textContent = this.textsValue.searching;
        this.buttonTarget.disabled = true;
        try {
            const { latitude, longitude, accuracy } = await whereAmI();
            if (this.element.isConnected) {
                this.sort(L.latLng(latitude, longitude), accuracy);
                this.statusTarget.textContent = this.textsValue.sorted;
            }
        } catch {
            this.statusTarget.textContent = this.textsValue.denied;
        } finally {
            this.buttonTarget.disabled = false;
        }
    }

    sort(me, accuracy) {
        const sorted = this.placeTargets
            .map((item) => ({ item, metres: me.distanceTo([item.dataset.latitude, item.dataset.longitude]) }))
            .sort((a, b) => a.metres - b.metres);
        for (const { item, metres } of sorted) {
            item.querySelector('.row-side').textContent = distance(metres);
        }
        this.listTarget.append(...sorted.map(({ item }) => item));
        this.showNearest(sorted[0], accuracy);
        if (this.limitValue > 0) {
            // The first one is shown above the list already.
            sorted.forEach(({ item }, index) => { item.hidden = index === 0 || index > this.limitValue; });
            this.listTarget.hidden = sorted.length < 2;
            this.buttonTarget.hidden = true;
        }

        if (this.map) {
            this.me?.remove();
            this.me = L.marker(me, pin('me', this.textsValue.you)).addTo(this.map);
            const near = sorted.slice(0, 3).map(({ item }) => [item.dataset.latitude, item.dataset.longitude]);
            this.map.fitBounds([me, ...near], { padding: [40, 40], maxZoom: 15 });
        }
    }

    /** Being there is a good moment to ask whether everything is still like that. */
    showNearest({ item, metres }, accuracy) {
        // Inside a building a phone is often wrong by a few hundred metres, and says so.
        const here = metres <= 300 + Math.min(accuracy, 700);
        const link = item.querySelector('a');
        this.nearestTarget.href = link.href;
        this.howTarget.textContent = `${here ? this.textsValue.here : this.textsValue.nearest}, ${distance(metres)}`;
        this.nameTarget.textContent = link.querySelector('.row-title').textContent;
        this.dueTarget.hidden = !here || !('due' in item.dataset);
        this.nearestTarget.hidden = false;
    }
}

function distance(metres) {
    const [value, unit] = metres < 995 ? [Math.round(metres / 10) * 10, 'meter'] : [metres / 1000, 'kilometer'];

    return new Intl.NumberFormat(document.documentElement.lang, { style: 'unit', unit, maximumSignificantDigits: 2 }).format(value);
}
