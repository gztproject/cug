// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/* Marks the part of the page that is being read, in the links on top. Without it they still work. */
export default class extends Controller {
    static targets = ['link'];

    connect() {
        this.parts = this.linkTargets.map((link) => ({ link, part: document.getElementById(link.hash.slice(1)) })).filter(({ part }) => part);
        this.update = () => { this.frame ??= requestAnimationFrame(() => { this.frame = null; this.mark(); }); };
        addEventListener('scroll', this.update, { passive: true });
        // A part may stay hidden until another script finds that this device can use it.
        this.shown = new MutationObserver(this.update);
        this.parts.forEach(({ part }) => this.shown.observe(part, { attributes: true, attributeFilter: ['hidden'] }));
        this.mark();
    }

    disconnect() {
        removeEventListener('scroll', this.update);
        this.shown.disconnect();
        cancelAnimationFrame(this.frame);
    }

    mark() {
        // No link to a part that isn't there to be seen.
        const parts = this.parts.filter(({ link, part }) => !(link.hidden = part.offsetParent === null));
        // Whatever begins above this line is being read. At the very end it is the last one.
        const line = this.element.getBoundingClientRect().bottom + innerHeight / 5;
        const isAtEnd = innerHeight + scrollY >= document.documentElement.scrollHeight - 2;
        // The lowest of them. Of two that stand side by side it is the first, which is the one that is read first.
        const tops = new Map(parts.map((one) => [one, one.part.getBoundingClientRect().top]));
        const passed = parts.filter((one) => tops.get(one) <= line).reduce((lowest, one) => (lowest && tops.get(lowest) >= tops.get(one) ? lowest : one), undefined);
        const current = isAtEnd && scrollY > 0 ? parts.at(-1) : passed;
        if (current === this.current) {
            return;
        }
        this.current?.link.removeAttribute('aria-current');
        this.current = current;
        if (current) {
            current.link.setAttribute('aria-current', 'true');
            const { offsetLeft, offsetWidth } = current.link;
            this.element.scrollTo({ left: offsetLeft - (this.element.clientWidth - offsetWidth) / 2, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    }
}
