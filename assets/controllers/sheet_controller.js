// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/* The printable venue sheet. Without JavaScript a button takes the choices, and the browser's menu prints. */
export default class extends Controller {
    static targets = ['form', 'print'];

    connect() {
        this.printTarget.hidden = false;
    }

    refresh() {
        this.formTarget.requestSubmit();
    }

    async print() {
        // A photo that is still on its way would be missing on the paper.
        await Promise.allSettled([...document.querySelectorAll('.sheet img')].map((image) => image.decode()));
        window.print();
    }
}
