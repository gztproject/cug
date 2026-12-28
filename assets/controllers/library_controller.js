// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { isReachable } from '../waiting.js';

/* stimulusFetch: 'lazy' */
/*
 * Finds a fixture on GDTF Share, through this server. Everybody signs in with their own account
 * there; if they had it saved, it opens by itself, see src/GdtfShare/SavedAccount.php. What is chosen goes to whoever listens to "library:chosen", with all its modes.
 */
export default class extends Controller {
    static targets = ['dialog', 'signIn', 'submit', 'shelf', 'query', 'found', 'busy', 'problem'];
    static values = { url: String, token: String, texts: Object };

    disconnect() {
        clearTimeout(this.waiting);
        if (this.hasDialogTarget) {
            this.dialogTarget.close();
        }
    }

    async open() {
        this.say('');
        this.dialogTarget.showModal();
        await this.look();
    }

    dismiss() {
        this.dialogTarget.close();
    }

    typed() {
        clearTimeout(this.waiting);
        this.waiting = setTimeout(() => this.look(), 200);
    }

    async look(mayOpen = true) {
        const asked = this.queryTarget.value.trim();
        const answer = await this.ask(`?${new URLSearchParams({ q: asked })}`);
        // The list is kept for a day. After that it is fetched again.
        if (answer?.saved && !answer.open && mayOpen) {
            await this.openSaved();
            return;
        }
        // Somebody may have typed on in the meantime.
        if (!answer || asked !== this.queryTarget.value.trim()) {
            return;
        }
        this.show(answer.open);
        this.foundTarget.replaceChildren(...answer.fixtures.map((fixture) => this.line(fixture)));
        if (answer.open && answer.fixtures.length === 0) {
            const nothing = document.createElement('li');
            nothing.className = 'empty';
            nothing.textContent = this.textsValue[asked ? 'nothing' : 'none'];
            this.foundTarget.append(nothing);
        }
    }

    async openSaved() {
        if (this.isOpening) {
            return;
        }
        this.isOpening = true;
        this.busyTarget.hidden = false;
        const answer = await this.ask('', new URLSearchParams({ saved: '1' }));
        this.busyTarget.hidden = true;
        this.isOpening = false;
        if (answer?.open) {
            await this.look(false);
            this.queryTarget.focus();
        } else if (answer) {
            this.show(false);
            this.say(answer.message);
        }
    }

    line(fixture) {
        const item = document.createElement('li');
        const button = document.createElement('button');
        const name = document.createElement('span');
        const detail = document.createElement('span');
        button.type = 'button';
        name.className = 'row-title';
        name.textContent = `${fixture.brand} ${fixture.model}`;
        detail.className = 'row-detail';
        // Who uploaded it has to be said with each one, that is a rule of the library.
        detail.textContent = `${this.textsValue[fixture.by_manufacturer ? 'manufacturer' : 'user']}, ${this.textsValue.modes}: ${fixture.modes.map((mode) => mode.channels).join(', ')}`;
        button.append(name, detail);
        button.addEventListener('click', () => {
            this.dismiss();
            this.dispatch('chosen', { detail: { brand: fixture.brand, model: fixture.model, modes: fixture.modes } });
        });
        item.append(button);

        return item;
    }

    async signIn() {
        const password = this.signInTarget.elements.password;
        this.submitTarget.disabled = true;
        this.say('');
        const answer = await this.ask('', new URLSearchParams(new FormData(this.signInTarget)));
        this.submitTarget.disabled = false;
        password.value = '';
        if (answer?.open) {
            await this.look(false);
            this.queryTarget.focus();
        } else if (answer) {
            this.say(answer.message);
            password.focus();
        }
    }

    async signOut() {
        const answer = await this.ask('/close', new URLSearchParams());
        if (answer) {
            this.queryTarget.value = '';
            this.show(false);
        }
    }

    show(isOpen) {
        this.shelfTarget.hidden = !isOpen;
        this.signInTarget.hidden = isOpen;
        this.say('');
    }

    /** @returns {Promise<?object>} null when there was no proper answer, which is then said */
    async ask(path, body = null) {
        try {
            const response = await fetch(this.urlValue + path, body ? { method: 'POST', body, headers: { Accept: 'application/json', 'X-Token': this.tokenValue } } : { headers: { Accept: 'application/json' } });
            if (!response.redirected && (response.ok || response.status === 422)) {
                return await response.json();
            }
        } catch {
            // Said below.
        }
        this.say(this.textsValue[isReachable() ? 'failed' : 'no_connection']);

        return null;
    }

    say(problem) {
        this.problemTarget.textContent = problem;
        this.problemTarget.hidden = !problem;
    }
}
