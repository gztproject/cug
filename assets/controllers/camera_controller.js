// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
import { add, isPossible, isReachable } from '../waiting.js';

/*
 * Takes a photo with the phone's own camera, which asks for its permission itself. The photo is
 * put aside on the phone first: it isn't in the gallery, so a lost connection would lose it.
 */
export default class extends Controller {
    static targets = ['input', 'status'];
    static values = { target: String, later: String };

    connect() {
        this.element.hidden = !isPossible();
    }

    open() {
        this.inputTarget.click();
    }

    async taken() {
        const files = [...this.inputTarget.files].map((file) => new File([file], this.name(file), { type: file.type }));
        this.inputTarget.value = '';
        if (files.length === 0) {
            return;
        }
        await add(files, this.targetValue);
        if (location.pathname + location.search === this.targetValue) {
            window.dispatchEvent(new Event('cug:waiting'));
        } else if (isReachable()) {
            Turbo.visit(this.targetValue);
        } else {
            this.statusTarget.hidden = false;
            this.statusTarget.textContent = this.laterValue;
        }
    }

    /** Cameras call them "image.jpg". When it was taken says more, and becomes the title. */
    name(file) {
        const now = new Date();
        const two = (number) => String(number).padStart(2, '0');
        const extension = file.name.match(/\.\w{2,5}$/)?.[0] ?? '.jpg';

        return `${now.getDate()}. ${now.getMonth() + 1}. ${now.getFullYear()} ${now.getHours()}.${two(now.getMinutes())}.${two(now.getSeconds())}${extension}`;
    }
}
