// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import { all } from '../drafts.js';

/* stimulusFetch: 'lazy' */
/* Reminds of changes to patches that wait on this device. */
export default class extends Controller {
    static targets = ['list'];
    static values = { only: String };

    connect() {
        const drafts = all().filter(({ patch }) => !this.onlyValue || patch === this.onlyValue);
        this.element.hidden = drafts.length === 0;
        this.listTarget.replaceChildren(...drafts.map(({ patch, title }) => {
            const row = document.createElement('li');
            const link = document.createElement('a');
            const text = document.createElement('span');
            link.className = 'row-link';
            link.href = `/patches/${patch}/heads`;
            text.className = 'row-title';
            text.textContent = title;
            link.append(text);
            row.append(link);

            return row;
        }));
    }
}
