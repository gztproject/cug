// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Finds something in a long list by typing any part of it, in any order and without accents:
 * "loka gled" finds "Gledališče, Škofja Loka". The list stays in the form and is what gets sent, so
 * without JavaScript it works as it is. Arrows choose, Enter and Tab take, Escape closes.
 *
 * With "other" the list ends with what was typed, for whoever means something that isn't in it. That is
 * never taken by itself, only when somebody chooses it: otherwise a typing mistake would be one.
 */
export default class extends Controller {
    static targets = ['select', 'input', 'list'];
    static values = { missing: String, other: String };

    connect() {
        // The label belongs to whichever of the two is seen.
        if (this.selectTarget.id) {
            this.inputTarget.id = this.selectTarget.id;
            this.selectTarget.removeAttribute('id');
        }
        // A browser can't point at a hidden field that it wants filled in, and then sends nothing at all.
        this.inputTarget.required ||= this.selectTarget.required;
        this.selectTarget.required = false;
        this.selectTarget.hidden = true;
        this.inputTarget.hidden = false;
        this.close();
        this.show();
    }

    /** Writes what the list has chosen, also after something else has changed it. */
    show() {
        this.inputTarget.value = this.selectTarget.value ? this.selectTarget.selectedOptions[0].text : '';
        this.inputTarget.setCustomValidity('');
    }

    search() {
        this.inputTarget.setCustomValidity('');
        this.fill(this.inputTarget.value);
        this.activate(this.inputTarget.value.trim() && !this.items[0]?.dataset.other ? 0 : -1);
    }

    /** All of them, because somebody who clicks on a chosen one wants to see what else there is. */
    open() {
        if (this.listTarget.hidden) {
            this.fill('');
            this.inputTarget.select();
            this.activate(this.items.findIndex((item) => item.dataset.value === this.selectTarget.value));
        }
    }

    key(event) {
        const isOpen = !this.listTarget.hidden;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (!isOpen) {
                this.open();
            } else if (this.items.length > 0) {
                const step = event.key === 'ArrowDown' ? 1 : -1;
                this.activate((Math.max(this.active + step, step < 0 && this.active < 0 ? -1 : 0) + this.items.length) % this.items.length);
            }
        } else if (event.key === 'Enter' && isOpen) {
            event.preventDefault();
            this.take(this.items[this.active]);
        } else if (event.key === 'Escape' && isOpen) {
            // Only the list, not what it is in.
            event.stopPropagation();
            this.close();
            this.show();
        }
    }

    /** Keeps the focus in the text field while the list is clicked or scrolled. */
    hold(event) {
        event.preventDefault();
    }

    choose(event) {
        this.take(event.target.closest('[role=option]'));
    }

    leave() {
        const typed = this.inputTarget.value.trim();
        if (!typed) {
            this.set('');
        } else if (!this.listTarget.hidden && this.active >= 0) {
            this.take(this.items[this.active]);
        } else if (typed !== this.selectTarget.selectedOptions[0]?.text) {
            // What isn't in the list can't be sent. It stays readable, and the browser says what is wrong.
            const found = this.find(typed);
            this.set(found.length === 1 ? found[0].value : '', found.length === 1);
            this.inputTarget.setCustomValidity(found.length === 1 ? '' : this.missingValue);
        }
        this.close();
    }

    take(item) {
        if (item?.dataset.other) {
            this.set('');
            this.close();
            this.dispatch('other', { detail: { text: item.dataset.other } });
        } else if (item) {
            this.set(item.dataset.value);
            this.close();
        }
    }

    set(value, show = true) {
        const isNew = this.selectTarget.value !== value;
        this.selectTarget.value = value;
        if (show) {
            this.show();
        }
        if (isNew) {
            this.selectTarget.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    close() {
        this.listTarget.hidden = true;
        this.listTarget.replaceChildren();
        this.active = -1;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    fill(typed) {
        this.listTarget.replaceChildren(...this.find(typed).map((option, index) => {
            const item = document.createElement('li');
            item.id = `${this.listTarget.id}_${index}`;
            item.setAttribute('role', 'option');
            item.dataset.value = option.value;
            item.textContent = option.text;

            return item;
        }));
        if (this.items.length === 0) {
            const nothing = document.createElement('li');
            nothing.className = 'typeahead-nothing';
            nothing.textContent = this.missingValue;
            this.listTarget.append(nothing);
        }
        if (this.otherValue && typed.trim()) {
            const other = document.createElement('li');
            other.id = `${this.listTarget.id}_other`;
            other.className = 'typeahead-other';
            other.setAttribute('role', 'option');
            other.dataset.other = typed.trim();
            other.textContent = this.otherValue.replace('%s', () => typed.trim());
            this.listTarget.append(other);
        }
        this.listTarget.hidden = false;
        this.listTarget.scrollIntoView({ block: 'nearest' });
        this.inputTarget.setAttribute('aria-expanded', 'true');
    }

    activate(index) {
        this.active = index < this.items.length ? index : -1;
        this.items.forEach((item, position) => item.setAttribute('aria-selected', String(position === this.active)));
        const item = this.items[this.active];
        if (item) {
            this.inputTarget.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({ block: 'nearest' });
        } else {
            this.inputTarget.removeAttribute('aria-activedescendant');
        }
    }

    get items() {
        return [...this.listTarget.querySelectorAll('[role=option]')];
    }

    /** Those that hold every word. The ones that begin with the first word come first. */
    find(typed) {
        const words = plain(typed).split(/[\s,]+/).filter(Boolean);
        const found = [...this.selectTarget.options]
            .filter((option) => option.value)
            .map((option) => ({ option, text: plain(option.text) }))
            .filter(({ text }) => words.every((word) => text.includes(word)));
        const rank = ({ text }) => {
            const place = words.length ? text.indexOf(words[0]) : 0;

            return place === 0 ? 0 : /[\s,]/.test(text[place - 1]) ? 1 : 2;
        };

        return found.sort((a, b) => rank(a) - rank(b)).map(({ option }) => option);
    }
}

function plain(text) {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replaceAll('đ', 'd').trim();
}
