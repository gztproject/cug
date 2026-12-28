// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
import { aim, all, isReachable, remove } from '../waiting.js';

/* stimulusFetch: 'lazy' */
/* Lists the photos and files that wait on this device, by where they are meant to go. */
export default class extends Controller {
    static targets = ['nothing', 'groups', 'group', 'file'];

    connect() {
        this.show();
    }

    async show() {
        const files = await all();
        const groups = new Map();
        files.forEach((one) => groups.set(one.target ?? '', [...(groups.get(one.target ?? '') ?? []), one]));
        this.nothingTarget.hidden = files.length > 0;
        this.groupsTarget.replaceChildren(...[...groups].map(([target, members]) => this.build(target, members)));
    }

    build(target, members) {
        const group = this.groupTarget.content.cloneNode(true).firstElementChild;
        const select = group.querySelector('select');
        const known = [...select.options].find((option) => option.value && option.value === target.split('?')[0]);
        const isAimed = target !== '';
        group.dataset.keys = JSON.stringify(members.map((one) => one.key));
        group.querySelector('[data-place]').textContent = known?.text ?? '';
        group.querySelector('[data-place]').hidden = !known;
        group.querySelector('[data-choose]').hidden = isAimed;
        group.querySelector('[data-send]').hidden = !isAimed;
        if (isAimed) {
            group.querySelector('[data-send] a').href = target;
        }
        group.querySelector('ul').replaceChildren(...members.map((one) => this.row(one)));

        return group;
    }

    row(one) {
        const row = this.fileTarget.content.cloneNode(true).firstElementChild;
        row.querySelector('.row-title').textContent = one.name;
        row.querySelector('button').dataset.key = one.key;
        this.draw(one.file, row.querySelector('canvas'));

        return row;
    }

    /** A small picture of it. Not every browser can read every kind, HEIC for one. */
    async draw(file, canvas) {
        const picture = file.type.startsWith('image/') ? await createImageBitmap(file, { resizeHeight: 192, resizeQuality: 'medium' }).catch(() => null) : null;
        if (picture) {
            const side = Math.min(picture.width, picture.height);
            canvas.getContext('2d').drawImage(picture, (picture.width - side) / 2, (picture.height - side) / 2, side, side, 0, 0, canvas.width, canvas.height);
            canvas.hidden = false;
        }
    }

    async aim(event) {
        const target = event.target.value;
        if (!target) {
            return;
        }
        const keys = JSON.parse(event.target.closest('section').dataset.keys);
        const isPhotos = (await all()).filter((one) => keys.includes(one.key)).every((one) => one.file.type.startsWith('image/'));
        const address = isPhotos ? `${target}?kind=photo` : target;
        await aim(keys, address);
        if (isReachable()) {
            Turbo.visit(address);
        } else {
            this.show();
        }
    }

    async remove(event) {
        await remove([event.currentTarget.dataset.key]);
        this.show();
    }
}
