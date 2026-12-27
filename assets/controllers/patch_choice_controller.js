// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Offers only the patches of the chosen space. Without JavaScript all of them are listed,
 * and the server refuses one from another space.
 */
export default class extends Controller {
    static targets = ['space', 'field'];

    connect() {
        this.select = this.fieldTarget.querySelector('select');
        this.options = [...this.select.options];
        this.filter();
    }

    filter() {
        const chosen = this.select.selectedOptions[0];
        const fitting = this.options.filter((option) => !option.value || option.dataset.space === this.spaceTarget.value);
        this.select.replaceChildren(...fitting);
        this.select.value = fitting.includes(chosen) ? chosen.value : '';
        this.fieldTarget.hidden = fitting.length < 2;
    }
}
