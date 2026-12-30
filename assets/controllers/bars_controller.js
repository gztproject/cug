// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { barKey } from '../plot.js';

/* stimulusFetch: 'lazy' */
/*
 * Adds and removes rows of the bars of a space, also many of the same kind at once, as fly bars are.
 * Without JavaScript the page has a few empty rows at its end, and saving it brings more.
 *
 * It also keeps the drawing of the stage in step with what is typed. The server draws it, as it draws every
 * other stage plan, so there is one way of drawing a bar and not two that have to agree.
 */
export default class extends Controller {
    static targets = ['rows', 'row', 'template', 'remove', 'tools', 'add', 'several', 'kind', 'count', 'first', 'step', 'length', 'height', 'full', 'preview'];
    static values = { most: Number, url: String };

    connect() {
        this.next = this.rowTargets.length;
        this.toolsTarget.hidden = false;
        this.severalTarget.hidden = false;
        this.check();
    }

    disconnect() {
        clearTimeout(this.waiting);
        this.request?.abort();
    }

    /** Something of a bar was typed. The fields for adding many at once have no name and are no bar yet. */
    changed(event) {
        if (event && !event.target.name) {
            return;
        }
        this.mark();
        clearTimeout(this.waiting);
        this.waiting = setTimeout(() => this.draw(), 300);
    }

    /** The bar of the row somebody is in stands out on the drawing. */
    chosen(event) {
        const row = event.target.closest('.bar-row');
        if (row && row !== this.current) {
            this.current = row;
            this.mark();
        }
    }

    async draw() {
        this.request?.abort();
        this.request = new AbortController();
        try {
            const response = await fetch(this.urlValue, { method: 'POST', body: new FormData(this.element), signal: this.request.signal });
            // Signed out meanwhile, or no connection: the last drawing stays, and saving says so.
            if (response.ok && !response.redirected) {
                this.previewTarget.innerHTML = await response.text();
                this.mark();
            }
        } catch (error) {
            if (error.name !== 'AbortError' && !(error instanceof TypeError)) {
                throw error;
            }
        }
    }

    mark() {
        const name = this.current?.isConnected ? barKey(this.field(this.current, 'name').value) : null;
        for (const bar of this.previewTarget.querySelectorAll('.plan-bar')) {
            bar.classList.toggle('is-current', name !== null && barKey(bar.dataset.bar) === name);
        }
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
        this.changed();
    }

    remove(event) {
        const row = event.target.closest('.bar-row');
        const neighbour = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        (neighbour?.querySelector('input') ?? this.addTarget).focus();
        this.check();
        this.changed();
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
