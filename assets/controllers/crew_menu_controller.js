// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Says who works, straight from the calendar: a right click on a performance, or a click on the
 * names in it, opens the crew, and every tick is saved at once. Without JavaScript the names lead
 * to the page that does the same.
 */
export default class extends Controller {
    static targets = ['entry', 'menu', 'title', 'people', 'person', 'error', 'page', 'tasks'];
    static values = { crews: Object, token: String };

    connect() {
        this.close();
        this.saving = Promise.resolve();
    }

    open(event) {
        // Whoever wants a new tab gets one.
        if (event.type === 'click' && (event.ctrlKey || event.metaKey || event.shiftKey)) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        this.entry = event.target.closest('.calendar-entry');
        this.opener = this.entry.querySelector('.calendar-people');
        const { title, page, crew, working } = this.entry.dataset;
        const at = JSON.parse(working);
        this.titleTarget.textContent = title;
        this.pageTarget.href = page;
        this.tasksTarget.href = `${page}/people`;
        this.errorTarget.hidden = true;
        // Somebody who has left the crew since can still be taken off.
        const people = { ...Object.fromEntries(Object.entries(at).map(([id, { name }]) => [id, name])), ...this.crewsValue[crew] };
        this.peopleTarget.replaceChildren(...Object.entries(people).sort(([, a], [, b]) => a.localeCompare(b, document.documentElement.lang)).map(([id, name]) => {
            const row = this.personTarget.content.cloneNode(true);
            const box = row.querySelector('input');
            box.value = id;
            box.checked = id in at;
            box.dataset.task = at[id]?.task ?? '';
            row.querySelector('span').textContent = name;
            row.querySelector('small').textContent = box.dataset.task;

            return row;
        }));
        this.menuTarget.hidden = false;
        this.place(event);
        this.menuTarget.querySelector('input, a').focus({ preventScroll: true });
    }

    /** Beside the pointer, or below the names when there was none, and always inside the window. */
    place(event) {
        const names = this.opener.getBoundingClientRect();
        const isPointer = event.type === 'contextmenu' && event.button === 2;
        const { width, height } = this.menuTarget.getBoundingClientRect();
        const left = Math.min(isPointer ? event.clientX : names.left, window.innerWidth - width - 16);
        const top = Math.min(isPointer ? event.clientY : names.bottom, window.innerHeight - height - 16);
        this.menuTarget.style.left = `${Math.max(left, 16) + window.scrollX}px`;
        this.menuTarget.style.top = `${Math.max(top, 16) + window.scrollY}px`;
    }

    close() {
        this.menuTarget.hidden = true;
    }

    dismiss() {
        if (!this.menuTarget.hidden) {
            this.close();
            this.opener.focus();
        }
    }

    closeOutside(event) {
        if (!this.menuTarget.hidden && !this.menuTarget.contains(event.target)) {
            this.close();
        }
    }

    toggle({ target: box }) {
        const { entry } = this;
        const wanted = box.checked;
        // One after the other, so that the names that come back last are the right ones.
        this.saving = this.saving.then(() => this.save(entry, box, wanted));
    }

    async save(entry, box, wanted) {
        const fields = new FormData();
        fields.set('_token', this.tokenValue);
        fields.set('works', wanted ? '1' : '0');
        fields.set('task', box.dataset.task);
        try {
            const response = await fetch(`${entry.dataset.page}/people/${box.value}`, { method: 'POST', body: fields, headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const { people, mine } = await response.json();
            const at = JSON.parse(entry.dataset.working);
            if (wanted) {
                at[box.value] = { name: box.closest('label').querySelector('span').textContent, task: box.dataset.task };
            } else {
                delete at[box.value];
            }
            // One that lasts several days is there several times.
            this.entryTargets.filter((one) => one.dataset.page === entry.dataset.page).forEach((one) => {
                one.dataset.working = JSON.stringify(at);
                one.classList.toggle('is-mine', mine);
                one.querySelector('[data-names]').textContent = people;
            });
            if (this.entry === entry) {
                this.errorTarget.hidden = true;
            }
        } catch {
            box.checked = !wanted;
            if (this.entry === entry) {
                this.errorTarget.hidden = false;
            }
        }
    }
}
