// SPDX-License-Identifier: AGPL-3.0-or-later
import L from 'leaflet';

/** An empty map in this element. The pictures come from the server set in MAP_TILE_URL. */
export function createMap(element, settings) {
    element.hidden = false;
    // Turbo may bring back a copy of the page with an old map in it.
    element.replaceChildren();
    const map = L.map(element, { scrollWheelZoom: false, attributionControl: false });
    const attribution = document.createElement('a');
    attribution.textContent = settings.attribution;
    attribution.href = 'https://www.openstreetmap.org/copyright';
    attribution.rel = 'noreferrer';
    L.control.attribution({ prefix: false }).addTo(map);
    L.tileLayer(settings.tiles, {
        maxZoom: 19,
        attribution: attribution.outerHTML,
        // The page itself sends no address to other sites, but OpenStreetMap wants to know which site asks.
        referrerPolicy: 'strict-origin-when-cross-origin',
    }).addTo(map);

    return map;
}

/** @param {'here'|'other'|'me'} kind */
export function pin(kind, title = '') {
    return { title, alt: title, icon: L.divIcon({ className: `map-pin map-pin-${kind}`, iconSize: kind === 'me' ? [18, 18] : [26, 26], iconAnchor: kind === 'me' ? [9, 9] : [13, 26] }) };
}

/** A pin that opens the name of a venue, as text and never as HTML. */
export function addPlace(map, { name, latitude, longitude, url, here }) {
    const marker = L.marker([latitude, longitude], pin(here ? 'here' : 'other', name)).addTo(map);
    const label = document.createElement(url ? 'a' : 'strong');
    label.textContent = name;
    if (url) {
        label.href = url;
    }

    return marker.bindPopup(label, { offset: [0, -20] });
}

export function whereAmI() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject(new Error('unsupported'));
            return;
        }
        navigator.geolocation.getCurrentPosition(({ coords }) => resolve(coords), reject, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
}

export { L };
