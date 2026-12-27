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
        this.mark();
    }

    disconnect() {
        removeEventListener('scroll', this.update);
        cancelAnimationFrame(this.frame);
    }

    mark() {
        // Whatever begins above this line is being read. At the very end it is the last one.
        const line = this.element.getBoundingClientRect().bottom + innerHeight / 5;
        const isAtEnd = innerHeight + scrollY >= document.documentElement.scrollHeight - 2;
        const passed = this.parts.filter(({ part }) => part.getBoundingClientRect().top <= line);
        const current = isAtEnd && scrollY > 0 ? this.parts.at(-1) : passed.at(-1);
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
