// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/*
 * Adds and removes rows of the bars of a space, also many of the same kind at once, as fly bars are.
 * Without JavaScript the page has a few empty rows at its end, and saving it brings more.
 */
export default class extends Controller {
    static targets = ['rows', 'row', 'template', 'remove', 'tools', 'add', 'several', 'kind', 'count', 'first', 'step', 'length', 'height', 'full'];
    static values = { most: Number };

    connect() {
        this.next = this.rowTargets.length;
        this.toolsTarget.hidden = false;
        this.severalTarget.hidden = false;
        this.check();
    }

    removeTargetConnected(button) {
        button.hidden = false;
    }

    add() {
        const row = this.build({});
        this.rowsTarget.append(row);
        row.querySelector('input').focus();
        this.check();
    }

    addSeveral() {
        const filled = this.filled();
        const count = Math.min(Math.max(Math.floor(Number(this.countTarget.value)) || 0, 0), this.mostValue - filled.length);
        const label = this.kindTarget.selectedOptions[0].textContent.trim();
        const first = this.firstTarget.value === '' ? null : Number(this.firstTarget.value);
        const step = Number(this.stepTarget.value) || 0;
        const taken = new Set(filled.map((row) => this.field(row, 'name').value.trim().toLocaleLowerCase()));
        let after = filled.at(-1);
        let number = 1;
        for (let index = 0; index < count; index++) {
            while (taken.has(`${label} ${number}`.toLocaleLowerCase())) {
                number++;
            }
            const row = this.build({
                name: `${label} ${number++}`,
                kind: this.kindTarget.value,
                distance: first === null ? '' : Math.round((first + index * step) * 100) / 100,
                length: this.lengthTarget.value,
                height: this.heightTarget.value,
            });
            // Before the empty rows at the end.
            if (after) {
                after.after(row);
            } else {
                this.rowsTarget.prepend(row);
            }
            after = row;
        }
        after?.scrollIntoView({ block: 'nearest' });
        this.check();
    }

    remove(event) {
        const row = event.target.closest('.bar-row');
        const neighbour = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        (neighbour?.querySelector('input') ?? this.addTarget).focus();
        this.check();
    }

    build(values) {
        const copy = document.createElement('template');
        copy.innerHTML = this.templateTarget.innerHTML.replaceAll('__name__', String(this.next++));
        const row = copy.content.firstElementChild;
        for (const [name, value] of Object.entries(values)) {
            this.field(row, name).value = value;
        }

        return row;
    }

    field(row, name) {
        return row.querySelector(`[name$="[${name}]"]`);
    }

    filled() {
        return this.rowTargets.filter((row) => this.field(row, 'name').value.trim() !== '');
    }

    check() {
        this.fullTarget.hidden = this.filled().length < this.mostValue;
    }
}
