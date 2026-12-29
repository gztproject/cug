// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Says when the connection is gone, and that a page is a copy kept on this device. A form that
 * doesn't reach the server would otherwise look as if nothing had been pressed.
 */
export default class extends Controller {
    static values = { lost: String, failed: String, slow: String, kept: String, again: String };

    /** How long a form may be on its way before the page says that it is still waiting. */
    static patience = 15000;

    connect() {
        // The words break differently when the phone is turned.
        this.sizes = new ResizeObserver(() => this.measure());
        this.sizes.observe(this.element);
        const { kept } = document.body.dataset;
        if (kept) {
            this.show(this.keptValue.replace('#when', this.format(new Date(kept))));
        } else if (!navigator.onLine) {
            this.lost();
        }
        this.measure();
    }

    disconnect() {
        this.sizes.disconnect();
        clearTimeout(this.waiting);
    }

    lost() {
        if (!document.body.dataset.kept) {
            this.show(this.lostValue);
        }
    }

    failed() {
        this.show(navigator.onLine ? this.failedValue : this.lostValue);
    }

    back() {
        this.hide();
        if (document.body.dataset.kept) {
            const link = document.createElement('a');
            link.href = location.href;
            link.textContent = this.againValue;
            this.element.replaceChildren(link);
            this.element.hidden = false;
            this.measure();
        }
    }

    /** A form is on its way. A network that swallows it answers nothing at all, and the dimmed button alone looks stuck. */
    sending() {
        clearTimeout(this.waiting);
        this.waiting = setTimeout(() => {
            if (this.element.hidden) {
                this.show(this.slowValue);
                this.isSlow = true;
            }
        }, this.constructor.patience);
    }

    sent() {
        clearTimeout(this.waiting);
        if (this.isSlow) {
            this.hide();
        }
    }

    show(text) {
        this.isSlow = false;
        this.element.hidden = false;
        // Read aloud at once.
        this.element.setAttribute('role', 'alert');
        this.element.textContent = text;
        this.measure();
    }

    hide() {
        this.isSlow = false;
        this.element.hidden = true;
        this.element.removeAttribute('role');
        this.measure();
    }

    /** Whatever else stays on top while the page moves goes below this, see --connection in app.css. */
    measure() {
        document.documentElement.style.setProperty('--connection', `${this.element.offsetHeight}px`);
    }

    /** As everywhere on the site: 28. 12. 2026, 14:30. */
    format(date) {
        return `${date.getDate()}. ${date.getMonth() + 1}. ${date.getFullYear()}, ${date.getHours()}:${String(date.getMinutes()).padStart(2, '0')}`;
    }
}
