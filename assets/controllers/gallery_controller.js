// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/*
 * Shows the photos of a page one after another over the whole screen. Without JavaScript
 * each photo is a link to its own page, which has the same steps.
 */
export default class extends Controller {
    static targets = ['photo', 'viewer', 'image', 'title', 'detail', 'position', 'page', 'step'];
    static values = { position: String };

    open(event) {
        // Opening it in a new tab stays possible.
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        this.viewerTarget.showModal();
        this.show(this.photoTargets.indexOf(event.currentTarget));
    }

    show(index) {
        const photo = this.photoTargets[index];
        if (!photo) {
            return;
        }
        this.index = index;
        const { title, detail, large } = photo.dataset;
        this.titleTarget.textContent = title;
        this.detailTarget.textContent = detail;
        this.positionTarget.textContent = this.positionValue.replace('#number', index + 1).replace('#count', this.photoTargets.length);
        this.pageTarget.href = photo.href;
        for (const button of this.stepTargets) {
            button.hidden = this.photoTargets.length < 2;
            button.disabled = !this.photoTargets[index + Number(button.dataset.galleryByParam)];
        }

        // The small one is here already. It stays when the larger one doesn't arrive.
        this.imageTarget.alt = title;
        this.imageTarget.src = photo.querySelector('img').src;
        this.load(large).then((image) => {
            if (this.index === index) {
                this.imageTarget.src = image.src;
            }
            const next = this.photoTargets[index + 1];
            if (next) {
                this.load(next.dataset.large).catch(() => {});
            }
        }).catch(() => {});
    }

    step({ params }) {
        this.show(this.index + params.by);
    }

    key(event) {
        const by = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
        if (by) {
            event.preventDefault();
            this.show(this.index + by);
        }
    }

    touch(event) {
        // Two fingers zoom, and a photo that is zoomed in is moved around, not changed.
        this.from = event.touches.length === 1 && (window.visualViewport?.scale ?? 1) < 1.05 ? event.touches[0] : null;
    }

    swipe(event) {
        const to = event.changedTouches[0];
        if (!this.from || event.touches.length > 0) {
            return;
        }
        const x = to.clientX - this.from.clientX;
        const y = to.clientY - this.from.clientY;
        this.from = null;
        if (Math.abs(x) > 50 && Math.abs(x) > 2 * Math.abs(y)) {
            this.show(this.index + (x < 0 ? 1 : -1));
        }
    }

    /* Also before Turbo keeps a copy of the page, which must not have the viewer in it. */
    close() {
        this.viewerTarget.close();
    }

    closed() {
        this.photoTargets[this.index]?.focus();
        this.index = null;
        this.imageTarget.removeAttribute('src');
    }

    async load(url) {
        const image = new Image();
        image.src = url;
        await image.decode();

        return image;
    }
}
