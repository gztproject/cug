// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/**
 * A drawing that is wider than the screen and moved about with a finger, such as a seating plan on a phone.
 * It starts in the middle, where the stage is, and not at its left edge.
 */
export default class extends Controller {
    connect() {
        this.element.scrollLeft = (this.element.scrollWidth - this.element.clientWidth) / 2;
    }
}
