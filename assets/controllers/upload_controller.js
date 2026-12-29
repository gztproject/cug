// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
import { all, remove } from '../waiting.js';

/*
 * Sends files one at a time and shows how far each has got. A dropped connection then
 * costs one file, not all of them. Without JavaScript the form still works as it is.
 *
 * Photos that wait on this device for this form are in it from the start, and leave the device
 * once they have arrived.
 */
export default class extends Controller {
    static targets = ['list', 'button', 'stop'];
    static values = { failed: String, waiting: String, stalled: String, stopped: String };

    /*
     * With nothing moving for this long the connection is taken for gone: a network without a way out answers
     * nothing at all. Once a file has arrived the server may be busy with it for a while, so that gets more.
     */
    static patience = { sending: 30000, storing: 300000 };

    connect() {
        this.waitingFiles = new Map();
        this.collect = this.collect.bind(this);
        window.addEventListener('cug:waiting', this.collect);
        this.collect();
    }

    /** Whoever leaves the page has given up on what was still on its way. */
    disconnect() {
        window.removeEventListener('cug:waiting', this.collect);
        this.stop();
    }

    stop() {
        this.isStopped = true;
        this.giveUp?.('');
    }

    /** Adds what waits to what was chosen by hand. */
    async collect() {
        const input = this.element.querySelector('input[type=file][name]');
        const waiting = (await all()).filter((one) => one.target === location.pathname + location.search);
        const fresh = waiting.filter((one) => !this.waitingFiles.has(sameAs(one.file)));
        if (!input?.multiple || fresh.length === 0) {
            return;
        }
        const files = new DataTransfer();
        [...input.files, ...fresh.map((one) => one.file)].forEach((file) => files.items.add(file));
        fresh.forEach((one) => this.waitingFiles.set(sameAs(one.file), one.key));
        input.files = files.files;
        this.listTarget.hidden = false;
        this.listTarget.replaceChildren(...[...input.files].map((file) => {
            const row = document.createElement('li');
            row.textContent = file.name;

            return row;
        }));
    }

    async start(event) {
        const input = this.element.querySelector('input[type=file][name]');
        if (!input?.files.length) {
            return;
        }
        event.preventDefault();

        const files = [...input.files];
        const title = this.element.querySelector('input[name$="[title]"]')?.value.trim() ?? '';
        this.isStopped = false;
        this.buttonTarget.disabled = true;
        this.element.setAttribute('aria-busy', 'true');
        this.stopTargets.forEach((button) => { button.hidden = false; });
        this.listTarget.hidden = false;
        this.listTarget.replaceChildren();

        const failed = new DataTransfer();
        let location = null;
        for (const [index, file] of files.entries()) {
            // The ones after a stop stay chosen, for the next try.
            if (this.isStopped) {
                failed.items.add(file);
                continue;
            }
            const data = new FormData(this.element);
            data.set(input.name, file);
            if (title && files.length > 1) {
                data.set(this.element.querySelector('input[name$="[title]"]').name, `${title} ${index + 1}`);
            }
            const row = this.addRow(file.name);
            try {
                location = await this.send(data, row);
                row.dataset.state = 'done';
                await remove([this.waitingFiles.get(sameAs(file))].filter(Boolean)).catch(() => {});
            } catch (error) {
                row.dataset.state = this.isStopped ? 'stopped' : 'failed';
                row.querySelector('output').textContent = this.isStopped ? this.stoppedValue : error.message || this.failedValue;
                failed.items.add(file);
            }
        }
        this.stopTargets.forEach((button) => { button.hidden = true; });
        this.element.removeAttribute('aria-busy');
        // Nobody is looking at this form any more.
        if (!this.element.isConnected) {
            return;
        }

        if (failed.files.length === 0) {
            Turbo.visit(location, { action: 'replace' });
            return;
        }
        // Leave only the ones that failed, so that the same button tries them again.
        input.files = failed.files;
        this.buttonTarget.disabled = false;
    }

    send(data, row) {
        const progress = row.querySelector('progress');
        const output = row.querySelector('output');

        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            const { sending, storing } = this.constructor.patience;
            let timer;
            // Says so itself: a request that never got anywhere doesn't tell that it was given up.
            this.giveUp = (why) => {
                clearTimeout(timer);
                request.abort();
                reject(new Error(why));
            };
            const expectWithin = (time) => {
                clearTimeout(timer);
                timer = setTimeout(() => this.giveUp(this.stalledValue), time);
            };
            request.open('POST', this.element.action || window.location.href);
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            request.setRequestHeader('Accept', 'application/json');
            request.upload.addEventListener('progress', (event) => {
                expectWithin(sending);
                if (event.lengthComputable) {
                    const percent = Math.floor((event.loaded / event.total) * 100);
                    progress.value = percent;
                    output.textContent = percent < 100 ? `${percent} %` : this.waitingValue;
                }
            });
            request.upload.addEventListener('load', () => expectWithin(storing));
            request.addEventListener('loadend', () => clearTimeout(timer));
            request.addEventListener('load', () => {
                let answer = {};
                try {
                    answer = JSON.parse(request.responseText);
                } catch {
                    // A proxy may answer with a page of its own, for example when the file is too large for it.
                }
                if (request.status === 201 && answer.location) {
                    progress.value = 100;
                    output.textContent = '';
                    resolve(answer.location);
                } else {
                    reject(new Error(answer.error ?? ''));
                }
            });
            request.addEventListener('error', () => reject(new Error('')));
            request.send(data);
            expectWithin(sending);
        });
    }

    addRow(name) {
        const row = document.createElement('li');
        const label = document.createElement('span');
        const progress = document.createElement('progress');
        label.textContent = name;
        progress.max = 100;
        progress.value = 0;
        progress.setAttribute('aria-label', name);
        row.append(label, progress, document.createElement('output'));
        this.listTarget.append(row);

        return row;
    }
}

/** A form hands out new objects for the files put into it. */
function sameAs(file) {
    return `${file.name}|${file.size}`;
}
