// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * A venue, or a place for one date only, in the same column of the page for many dates. Typing what is no
 * venue and choosing "just this once" puts it into the field for a place, and the address can go below it.
 * What is hidden and what isn't follows from what is filled in, so that nothing is ever sent unseen.
 * Without JavaScript all three fields are there.
 */
export default class extends Controller {
    static targets = ['venue', 'place', 'back'];

    connect() {
        this.backTarget.hidden = false;
        this.show();
    }

    take(event) {
        const isHere = this.venueTarget.contains(document.activeElement);
        this.fill(event.detail.text);
        if (isHere) {
            this.addressTarget.focus();
        }
    }

    back() {
        this.fill('', '');
        this.venueTarget.querySelector('input').focus();
    }

    fill(name, address = this.addressTarget.value) {
        this.nameTarget.value = name;
        this.addressTarget.value = address;
        this.show();
    }

    show() {
        const [name, address] = this.place;
        this.element.classList.toggle('is-once', Boolean(name || address));
        // With an address alone something is missing, and the message about that is at the venue.
        this.venueTarget.hidden = Boolean(name) && !this.venueTarget.querySelector('select').value;
    }

    get place() {
        return [this.nameTarget.value.trim(), this.addressTarget.value.trim()];
    }

    get nameTarget() {
        return this.placeTarget.querySelectorAll('input')[0];
    }

    get addressTarget() {
        return this.placeTarget.querySelectorAll('input')[1];
    }
}
