// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Suggests what somebody may be looking for while they type. Enter still searches everything, unless
 * an arrow has chosen a suggestion. Without a connection nothing opens, and the form works as before.
 */
export default class extends Controller {
    static targets = ['input', 'list'];
    static values = { url: String };

    connect() {
        this.close();
        // "/" goes to the search from anywhere on the page, as it does on many sites.
        this.shortcut = (event) => {
            const typing = event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable]');
            if (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                this.inputTarget.focus();
                this.inputTarget.select();
            }
        };
        document.addEventListener('keydown', this.shortcut);
    }

    disconnect() {
        document.removeEventListener('keydown', this.shortcut);
        this.stop();
        this.close();
    }

    type() {
        this.stop();
        const typed = this.inputTarget.value.trim();
        if (typed.length < 2) {
            this.close();
            return;
        }
        this.timer = setTimeout(() => this.ask(typed), 150);
    }

    async ask(typed) {
        const { signal } = this.request = new AbortController();
        const response = await fetch(`${this.urlValue}?q=${encodeURIComponent(typed)}`, { signal }).catch(() => null);
        // Redirected means signed out.
        const list = response?.ok && !response.redirected ? await response.text().catch(() => null) : null;
        // They have typed on.
        if (signal.aborted) {
            return;
        }
        // No connection, or they went elsewhere. Older suggestions wouldn't fit what is typed now.
        if (list === null || document.activeElement !== this.inputTarget) {
            this.close();
            return;
        }
        this.listTarget.innerHTML = list;
        this.listTarget.hidden = false;
        this.listTarget.scrollTop = 0;
        this.active = -1;
        this.inputTarget.setAttribute('aria-expanded', 'true');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    key(event) {
        if (event.key === 'Escape' && !this.listTarget.hidden) {
            // Only the list, not what was typed.
            event.preventDefault();
            this.stop();
            this.close();
        } else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && !this.listTarget.hidden) {
            event.preventDefault();
            this.step(event.key === 'ArrowDown' ? 1 : -1);
        } else if (event.key === 'Enter') {
            this.stop();
            if (!this.listTarget.hidden && this.active >= 0) {
                event.preventDefault();
                this.items[this.active].click();
            }
            this.close();
        }
    }

    /** Through the suggestions and back to the field itself, where Enter searches everything. */
    step(by) {
        const { items } = this;
        const places = items.length + 1;
        this.active = ((this.active + 1 + by + places) % places) - 1;
        items.forEach((item, index) => item.setAttribute('aria-selected', String(index === this.active)));
        const item = items[this.active];
        if (item) {
            this.inputTarget.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({ block: 'nearest' });
        } else {
            this.inputTarget.removeAttribute('aria-activedescendant');
        }
    }

    /** Keeps the focus in the field while the list is touched or scrolled. */
    hold(event) {
        event.preventDefault();
    }

    leave(event) {
        if (!this.element.contains(event.relatedTarget)) {
            this.stop();
            this.close();
        }
    }

    stop() {
        clearTimeout(this.timer);
        this.request?.abort();
    }

    close() {
        this.active = -1;
        this.listTarget.hidden = true;
        this.listTarget.replaceChildren();
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    get items() {
        return [...this.listTarget.querySelectorAll('[role=option]')];
    }
}
