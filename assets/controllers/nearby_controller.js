// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { addPlace, createMap, L, pin, whereAmI } from '../map.js';

/* stimulusFetch: 'lazy' */
/*
 * All venues on a map, sorted by distance once the person asks for it. The location is only
 * used here, in the browser, and never sent anywhere.
 */
export default class extends Controller {
    static targets = ['button', 'status', 'map', 'list', 'place'];
    static values = { settings: Object, texts: Object };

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
            const { latitude, longitude } = await whereAmI();
            if (this.element.isConnected) {
                this.sort(L.latLng(latitude, longitude));
                this.statusTarget.textContent = this.textsValue.sorted;
            }
        } catch {
            this.statusTarget.textContent = this.textsValue.denied;
        } finally {
            this.buttonTarget.disabled = false;
        }
    }

    sort(me) {
        const format = new Intl.NumberFormat(document.documentElement.lang, { style: 'unit', unit: 'kilometer', maximumSignificantDigits: 2 });
        const sorted = this.placeTargets
            .map((item) => ({ item, metres: me.distanceTo([item.dataset.latitude, item.dataset.longitude]) }))
            .sort((a, b) => a.metres - b.metres);
        for (const { item, metres } of sorted) {
            item.querySelector('.row-side').textContent = format.format(metres / 1000);
        }
        this.listTarget.append(...sorted.map(({ item }) => item));

        if (this.map) {
            this.me?.remove();
            this.me = L.marker(me, pin('me', this.textsValue.you)).addTo(this.map);
            const near = sorted.slice(0, 3).map(({ item }) => [item.dataset.latitude, item.dataset.longitude]);
            this.map.fitBounds([me, ...near], { padding: [40, 40], maxZoom: 15 });
        }
    }
}
