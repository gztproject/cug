// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Many dates on one page: there is always an empty row at the end, Enter goes down a column, and
 * one button puts the usual venue, times and people wherever a row with a day has nothing yet.
 * Without JavaScript the rows that are there can be filled in by hand.
 */
export default class extends Controller {
    static targets = ['usual', 'rows', 'row', 'template', 'fill', 'remove', 'status'];
    static values = { most: Number, texts: Object };

    connect() {
        this.fillTarget.hidden = false;
        this.next = Math.max(-1, ...this.rowTargets.map((row) => Number(/\[rows]\[(\d+)]/.exec(row.querySelector('[name]').name)[1]))) + 1;
        this.grow();
    }

    removeTargetConnected(button) {
        button.hidden = false;
    }

    /** One Tab from the day to the venue. The calendar in between is for the mouse, typing does the same. */
    rowTargetConnected(row) {
        row.querySelector('.day-button').tabIndex = -1;
    }

    /** Keeps an empty row at the end. */
    grow() {
        const last = this.rowTargets.at(-1);
        if (this.rowTargets.length < this.mostValue && (!last || field(last, 'day').value.trim())) {
            const copy = document.createElement('template');
            copy.innerHTML = this.templateTarget.innerHTML.replaceAll('__name__', String(this.next++));
            this.rowsTarget.append(copy.content);
        }
    }

    changed(event) {
        const day = event.target.closest('[data-cell=day]');
        if (day) {
            this.addYear(event.target);
        }
        this.describe(event);
        this.grow();
    }

    /** The same field in the next row, so that one can type a whole column. */
    down(event) {
        const cell = event.target.closest('[data-cell]');
        if (!cell || !event.target.matches('input')) {
            return;
        }
        // Never sends the form by accident.
        event.preventDefault();
        if (event.target.type !== 'checkbox') {
            const row = cell.closest('.date-row').nextElementSibling;
            if (row) {
                field(row, cell.dataset.cell).focus();
            }
        }
    }

    stay(event) {
        if (event.target.matches('input')) {
            event.preventDefault();
        }
    }

    fill() {
        let filled = 0;
        const usual = [...this.usualTarget.querySelectorAll('[data-cell]')];
        for (const row of this.rowTargets.filter((one) => field(one, 'day').value.trim())) {
            for (const from of usual) {
                const to = row.querySelector(`[data-cell=${from.dataset.cell}]`);
                const copy = { people: this.copyPeople, space: this.copySpace }[from.dataset.cell] ?? this.copyText;
                filled += Number(copy.call(this, from, to));
            }
        }
        this.statusTarget.textContent = filled > 0 ? this.textsValue.filled : this.textsValue.nothing;
    }

    copyText(from, to) {
        const [source, target] = [from, to].map((cell) => cell.querySelector('input'));
        if (target.value.trim() || !source.value.trim()) {
            return false;
        }
        target.value = source.value;

        return true;
    }

    /** The venue, or the place for those who aren't at one. */
    copySpace(from, to) {
        const [chosen, list] = [from, to].map((cell) => cell.querySelector('select'));
        const [source, target] = [from, to].map((cell) => this.application.getControllerForElementAndIdentifier(cell, 'once'));
        const isPlace = source.place.some(Boolean);
        // By what is seen: a name that isn't in the list is for the person to put right.
        if ([...to.querySelectorAll('input')].some((input) => input.value.trim()) || !(chosen.value || isPlace)) {
            return false;
        }
        if (chosen.value) {
            list.value = chosen.value;
            this.application.getControllerForElementAndIdentifier(list.closest('.typeahead'), 'typeahead')?.show();
        } else {
            target.fill(...source.place);
        }

        return true;
    }

    copyPeople(from, to) {
        const chosen = boxes(from).filter((box) => box.checked).map((box) => box.value);
        if (chosen.length === 0 || boxes(to).some((box) => box.checked)) {
            return false;
        }
        boxes(to).forEach((box) => { box.checked = chosen.includes(box.value); });
        name(to.querySelector('details'));

        return true;
    }

    remove(event) {
        const row = event.target.closest('.date-row');
        const neighbour = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        this.grow();
        field(neighbour ?? this.rowTargets[0], 'day').focus();
    }

    describe(event) {
        const who = event.target.closest('details');
        if (who) {
            name(who);
        }
    }

    closeOthers(event) {
        this.element.querySelectorAll('details[open]').forEach((who) => {
            if (!(event.target instanceof Node) || !who.contains(event.target)) {
                who.open = false;
            }
        });
    }

    closeWho(event) {
        const who = event.target.closest('details[open]');
        if (who) {
            who.open = false;
            who.querySelector('summary').focus();
        }
    }

    /** "14. 3." is enough. The year is the one nearest to the row above, or else the one still to come. */
    addYear(input) {
        const typed = /^\s*(\d{1,2})\s*\.\s*(\d{1,2})\s*\.?\s*$/.exec(input.value);
        if (!typed) {
            return;
        }
        const [day, month] = [Number(typed[1]), Number(typed[2])];
        const above = this.rowTargets.slice(0, this.rowTargets.indexOf(input.closest('.date-row'))).map((row) => read(field(row, 'day').value)).findLast(Boolean);
        const now = new Date();
        const near = above ?? new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const possible = [-1, 0, 1, 2, 3, 4]
            .map((years) => new Date(near.getFullYear() + years, month - 1, day))
            .filter((one) => one.getMonth() === month - 1 && (above || one >= near))
            .sort((a, b) => Math.abs(a - near) - Math.abs(b - near));
        if (possible.length > 0) {
            input.value = `${day}. ${month}. ${possible[0].getFullYear()}`;
        }
    }
}

/** The one that is seen: a row without a venue has another one in that column. */
function field(row, cell) {
    const inputs = [...row.querySelectorAll(`[data-cell=${cell}] input`)];

    return inputs.find((input) => input.checkVisibility()) ?? inputs[0];
}

function boxes(cell) {
    return [...cell.querySelectorAll('input[type=checkbox]')];
}

function name(who) {
    const names = boxes(who).filter((box) => box.checked).map((box) => box.closest('label').textContent.trim());
    who.querySelector('summary').textContent = names.join(', ') || who.dataset.nobody;
}

function read(text) {
    const day = /^\s*(\d{1,2})\s*\.\s*(\d{1,2})\s*\.\s*(\d{4})/.exec(text);

    return day ? new Date(Number(day[3]), Number(day[2]) - 1, Number(day[1])) : null;
}
