// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Says who works, straight from the calendar: a right click on a performance, or a click on the
 * names in it, opens the crew, and every tick is saved at once. Beside whoever is ticked is what
 * they answered, which a lead can enter for them after a phone call. Without JavaScript the names
 * lead to the page that does the same.
 */
export default class extends Controller {
    static targets = ['entry', 'menu', 'title', 'people', 'person', 'status', 'error', 'page', 'tasks'];
    static values = { crews: Object, token: String, saving: String, saved: String, notSaved: String, outside: String };

    /** A network that answers nothing must not keep the ticks after it waiting for ever. */
    static patience = 20000;

    connect() {
        this.close();
        this.saving = Promise.resolve();
        this.waiting = 0;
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
        this.statusTarget.textContent = '';
        // Whoever opens it again has seen that something wasn't saved, and sees here what is.
        this.like(this.entry).forEach((one) => one.querySelector('.calendar-unsaved')?.remove());
        // Somebody who has left the crew since can still be taken off.
        const people = { ...Object.fromEntries(Object.entries(at).map(([id, { name, outside }]) => [id, { name, outside }])), ...this.crewsValue[crew] };
        this.peopleTarget.replaceChildren(...Object.entries(people).sort(([, a], [, b]) => a.name.localeCompare(b.name, document.documentElement.lang)).map(([id, { name, outside }]) => {
            const row = this.personTarget.content.cloneNode(true);
            const box = row.querySelector('input');
            const answer = row.querySelector('select');
            box.value = id;
            box.checked = id in at;
            box.dataset.task = at[id]?.task ?? '';
            row.querySelector('span').textContent = name;
            // Somebody without an account is told nothing, so the lead has to know who that is.
            row.querySelector('small').textContent = [box.dataset.task, outside ? this.outsideValue : ''].filter(Boolean).join(', ');
            answer.dataset.person = id;
            answer.value = at[id]?.answer ?? 'asked';
            answer.hidden = !box.checked;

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

    /** A tick, or another answer beside somebody who is ticked. */
    toggle({ target }) {
        const { entry } = this;
        const row = target.closest('li');
        const box = row.querySelector('input');
        const answer = row.querySelector('select');
        const wanted = box.checked;
        // What to go back to if it can't be saved.
        const before = target === box ? !wanted : JSON.parse(entry.dataset.working)[box.value]?.answer ?? 'asked';
        this.waiting += 1;
        this.errorTarget.hidden = true;
        this.statusTarget.textContent = this.savingValue;
        // One after the other, so that the names that come back last are the right ones.
        this.saving = this.saving.then(() => this.save(entry, box, wanted, target === answer ? answer : null, before));
    }

    async save(entry, box, wanted, answer, before) {
        const fields = new FormData();
        fields.set('_token', this.tokenValue);
        fields.set('works', wanted ? '1' : '0');
        fields.set('task', box.dataset.task);
        if (answer) {
            fields.set('answer', answer.value);
        }
        const select = box.closest('li').querySelector('select');
        let isSaved = true;
        try {
            const response = await fetch(`${entry.dataset.page}/people/${box.value}`, { method: 'POST', body: fields, headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(this.constructor.patience) });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const { people, mine, working } = await response.json();
            this.like(entry).forEach((one) => {
                one.dataset.working = JSON.stringify(working);
                one.classList.toggle('is-mine', mine);
                one.querySelector('[data-names]').textContent = people;
                one.querySelector('.calendar-unsaved')?.remove();
            });
            // Whoever puts themselves there has said yes, and the server knows that.
            select.value = working[box.value]?.answer ?? 'asked';
            select.hidden = !(box.value in working);
        } catch {
            isSaved = false;
            if (answer) {
                answer.value = before;
            } else {
                box.checked = before;
            }
        }
        this.waiting -= 1;
        // The menu may be closed by now, or open at another performance. Then the performance itself has to say it.
        const isOpenHere = !this.menuTarget.hidden && this.entry === entry;
        if (!isSaved && !isOpenHere) {
            this.like(entry).filter((one) => !one.querySelector('.calendar-unsaved')).forEach((one) => {
                const note = document.createElement('p');
                note.className = 'calendar-unsaved';
                note.setAttribute('role', 'alert');
                note.textContent = this.notSavedValue;
                one.append(note);
            });
        } else if (!isSaved) {
            this.statusTarget.textContent = '';
            this.errorTarget.hidden = false;
        } else if (isOpenHere && this.waiting === 0 && this.errorTarget.hidden) {
            this.statusTarget.textContent = this.savedValue;
        }
    }

    /** One that lasts several days is there several times. */
    like(entry) {
        return this.entryTargets.filter((one) => one.dataset.page === entry.dataset.page);
    }
}
