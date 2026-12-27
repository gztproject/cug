// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Draws the seating plan while it is being typed. The server draws it, so the rules for the rows exist only once.
 * Without JavaScript the first section can be filled in, and the plan shows after saving.
 */
export default class extends Controller {
    static targets = ['form', 'sections', 'section', 'template', 'tools', 'add', 'preview'];
    static values = { url: String, most: Number };

    connect() {
        this.next = this.sectionTargets.length;
        this.count();
        if ([...this.sectionsTarget.querySelectorAll('textarea')].some((field) => field.value.trim())) {
            this.draw();
        }
    }

    disconnect() {
        clearTimeout(this.waiting);
        this.request?.abort();
    }

    toolsTargetConnected(tools) {
        tools.hidden = false;
    }

    changed() {
        clearTimeout(this.waiting);
        this.waiting = setTimeout(() => this.draw(), 350);
    }

    async draw() {
        this.request?.abort();
        this.request = new AbortController();
        try {
            const response = await fetch(this.urlValue, { method: 'POST', body: new FormData(this.formTarget), signal: this.request.signal });
            // 422 says what isn't right yet. Signed out meanwhile, or no connection: the last drawing stays, and saving says so.
            if ([200, 422].includes(response.status) && !response.redirected) {
                this.previewTarget.innerHTML = await response.text();
            }
        } catch (error) {
            if (error.name !== 'AbortError' && !(error instanceof TypeError)) {
                throw error;
            }
        }
    }

    add() {
        const copy = document.createElement('template');
        copy.innerHTML = this.templateTarget.innerHTML.replaceAll('__name__', String(this.next++));
        this.sectionsTarget.append(copy.content);
        this.sectionTargets.at(-1).querySelector('input').focus();
        this.count();
        this.changed();
    }

    up(event) {
        const section = event.target.closest('.seating-section');
        section.previousElementSibling?.before(section);
        event.target.focus();
        this.changed();
    }

    remove(event) {
        const section = event.target.closest('.seating-section');
        const neighbour = section.previousElementSibling ?? section.nextElementSibling;
        section.remove();
        (neighbour?.querySelector('input') ?? this.addTarget).focus();
        this.count();
        this.changed();
    }

    count() {
        this.addTarget.hidden = this.sectionTargets.length >= this.mostValue;
    }
}
