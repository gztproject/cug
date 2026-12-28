// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';

const LOOKS = { space: [-28, 22], above: [0, 90], front: [0, 0], side: [90, 0] };
const EDGES = [[0, 1], [2, 3], [4, 5], [6, 7], [0, 2], [1, 3], [4, 6], [5, 7], [0, 4], [1, 5], [2, 6], [3, 7]];

/* stimulusFetch: 'lazy' */
/*
 * A rig to turn and to zoom: boxes for what stands and hangs, dots for the lights, and a line for
 * where each of them shines. Without perspective, so that what is in line looks in line.
 */
export default class extends Controller {
    static targets = ['canvas', 'details', 'look', 'layer'];
    static values = { rig: Object };

    connect() {
        this.pointers = new Map();
        this.picked = null;
        this.resizer = new ResizeObserver(() => this.fit());
        this.resizer.observe(this.canvasTarget);
        this.zoomed = (event) => this.wheel(event);
        this.canvasTarget.addEventListener('wheel', this.zoomed, { passive: false });
        this.themes = new MutationObserver(() => this.draw());
        this.themes.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        this.turnTo('space');
    }

    disconnect() {
        this.resizer.disconnect();
        this.themes.disconnect();
        this.canvasTarget.removeEventListener('wheel', this.zoomed);
    }

    look({ params }) {
        this.turnTo(params.look);
    }

    turnTo(look) {
        this.free = look === 'space';
        [this.turn, this.tilt] = LOOKS[look];
        this.lookTargets.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.rigLookParam === look)));
        this.fit();
    }

    /** Everything that is shown, as large as it goes. */
    fit() {
        const { clientWidth: width, clientHeight: height } = this.canvasTarget;
        if (!width || !height) {
            return;
        }
        const sharp = Math.min(window.devicePixelRatio || 1, 2);
        this.canvasTarget.width = width * sharp;
        this.canvasTarget.height = height * sharp;
        this.sharp = sharp;
        this.width = width;
        this.height = height;
        const lights = this.fixtures().map((fixture) => fixture.slice(2, 5));
        const things = this.shapes().map((shape) => Array.from({ length: 8 }, (_, corner) => shape.slice(2 + 3 * corner, 5 + 3 * corner)));
        let places = lights.length ? lights : things.flat();
        let [low, high] = this.reach(places);
        // What stands or hangs around the lights has to fit too, but not a hall that is much larger.
        const beyond = Math.max(2000, ...high.map((value, axis) => 0.35 * (value - low[axis])));
        places = places.concat(...things.filter((corners) => corners.every((corner) => corner.every((value, axis) => value > low[axis] - beyond && value < high[axis] + beyond))));
        [low, high] = this.reach(places);
        this.middle = low.map((value, axis) => (value + high[axis]) / 2);
        this.scale = 1;
        this.shift = [0, 0];
        const seen = places.map((place) => this.see(place));
        const farthest = (axis, half) => seen.reduce((most, point) => Math.max(most, Math.abs(point[axis] - half)), 1000);
        this.scale = 0.88 * Math.min(width / 2 / farthest(0, width / 2), height / 2 / farthest(1, height / 2));
        this.draw();
    }

    /** @returns {number[][]} the lowest and the highest value along each axis */
    reach(places) {
        const [first = [0, 0, 0]] = places;
        return [Math.min, Math.max].map((most) => places.reduce((so, place) => so.map((value, axis) => most(value, place[axis])), first));
    }

    /** Where a place in the rig is on the picture, and how near it is. */
    see([x, y, z]) {
        const [turn, tilt] = [this.turn * Math.PI / 180, this.tilt * Math.PI / 180];
        const [a, b, c] = [x - this.middle[0], y - this.middle[1], z - this.middle[2]];
        const across = a * Math.cos(turn) + b * Math.sin(turn);
        const away = b * Math.cos(turn) - a * Math.sin(turn);
        const up = c * Math.cos(tilt) + away * Math.sin(tilt);
        return [this.width / 2 + this.shift[0] + across * this.scale, this.height / 2 + this.shift[1] - up * this.scale, c * Math.sin(tilt) - away * Math.cos(tilt)];
    }

    draw() {
        if (!this.width) {
            return;
        }
        const pen = this.canvasTarget.getContext('2d');
        const colours = getComputedStyle(this.canvasTarget);
        const colour = (name) => colours.getPropertyValue(name).trim();
        pen.setTransform(this.sharp, 0, 0, this.sharp, 0, 0);
        pen.clearRect(0, 0, this.width, this.height);
        pen.lineWidth = 1;
        for (const truss of [0, 1]) {
            pen.beginPath();
            this.shapes().filter((shape) => shape[1] === truss).forEach((shape) => {
                const corners = Array.from({ length: 8 }, (_, corner) => this.see(shape.slice(2 + 3 * corner, 5 + 3 * corner)));
                EDGES.forEach(([from, to]) => { pen.moveTo(corners[from][0], corners[from][1]); pen.lineTo(corners[to][0], corners[to][1]); });
            });
            pen.strokeStyle = colour(truss ? '--rope' : '--edge');
            pen.globalAlpha = truss ? 0.9 : 0.55;
            pen.stroke();
        }
        pen.globalAlpha = 1;
        const size = Math.max(3, Math.min(9, 150 * this.scale));
        this.drawn = this.fixtures().map((fixture) => ({ fixture, at: this.see(fixture.slice(2, 5)) })).sort((a, b) => a.at[2] - b.at[2]);
        pen.beginPath();
        this.drawn.forEach(({ fixture, at }) => {
            const to = this.see([0, 1, 2].map((axis) => fixture[2 + axis] + 900 * fixture[5 + axis]));
            pen.moveTo(at[0], at[1]);
            pen.lineTo(to[0], to[1]);
        });
        pen.strokeStyle = colour('--lamp-line');
        pen.stroke();
        pen.font = `600 13px ${colour('--font') || 'sans-serif'}`;
        pen.textBaseline = 'middle';
        this.drawn.forEach(({ fixture, at }) => {
            const picked = fixture[0] === this.picked;
            pen.beginPath();
            pen.arc(at[0], at[1], picked ? size + 3 : size, 0, 2 * Math.PI);
            pen.fillStyle = colour(picked ? '--cue' : '--lamp-line');
            pen.fill();
            pen.lineWidth = 1.5;
            pen.strokeStyle = colour('--ground');
            pen.stroke();
            if (fixture[8] && (picked || size > 6)) {
                pen.fillStyle = colour('--text');
                pen.fillText(fixture[8], at[0] + size + 5, at[1]);
            }
        });
    }

    fixtures() {
        return this.rigValue.fixtures.filter((fixture) => this.isShown(fixture[1]));
    }

    shapes() {
        return this.rigValue.shapes.filter((shape) => this.isShown(shape[0]));
    }

    isShown(layer) {
        return !this.hasLayerTarget || this.layerTarget.value === '' || Number(this.layerTarget.value) === layer;
    }

    down(event) {
        this.canvasTarget.setPointerCapture(event.pointerId);
        this.pointers.set(event.pointerId, [event.offsetX, event.offsetY]);
        this.travelled = this.pointers.size > 1 ? Infinity : 0;
    }

    move(event) {
        const before = this.pointers.get(event.pointerId);
        if (!before) {
            return;
        }
        const now = [event.offsetX, event.offsetY];
        const other = [...this.pointers].find(([id]) => id !== event.pointerId)?.[1];
        if (other) {
            const apart = (point) => Math.hypot(point[0] - other[0], point[1] - other[1]);
            this.zoom(apart(now) / Math.max(1, apart(before)), [(now[0] + other[0]) / 2, (now[1] + other[1]) / 2]);
            this.shift = this.shift.map((shift, axis) => shift + (now[axis] - before[axis]) / 2);
        } else if (this.free && !event.shiftKey) {
            this.turn = (this.turn - (now[0] - before[0]) * 0.4) % 360;
            this.tilt = Math.max(-90, Math.min(90, this.tilt + (now[1] - before[1]) * 0.4));
        } else {
            this.shift = this.shift.map((shift, axis) => shift + now[axis] - before[axis]);
        }
        this.travelled += Math.hypot(now[0] - before[0], now[1] - before[1]);
        this.pointers.set(event.pointerId, now);
        this.draw();
    }

    up(event) {
        if (this.pointers.delete(event.pointerId) && event.type === 'pointerup' && this.travelled < 6) {
            this.pick(event.offsetX, event.offsetY);
        }
    }

    wheel(event) {
        event.preventDefault();
        this.zoom(Math.exp(-Math.sign(event.deltaY) * 0.15), [event.offsetX, event.offsetY]);
        this.draw();
    }

    key(event) {
        const step = { ArrowLeft: [8, 0], ArrowRight: [-8, 0], ArrowUp: [0, 8], ArrowDown: [0, -8] }[event.key];
        if (step && this.free) {
            this.turn += step[0];
            this.tilt = Math.max(-90, Math.min(90, this.tilt + step[1]));
        } else if (step) {
            this.shift = [this.shift[0] + 4 * step[0], this.shift[1] + 4 * step[1]];
        } else if (event.key === '+' || event.key === '-') {
            this.zoom(event.key === '+' ? 1.25 : 0.8, [this.width / 2, this.height / 2]);
        } else {
            return;
        }
        event.preventDefault();
        this.draw();
    }

    /** What is under the finger stays under it. */
    zoom(factor, [x, y]) {
        const scale = Math.max(0.002, Math.min(2, this.scale * factor));
        const by = scale / this.scale;
        this.shift = [(this.shift[0] + this.width / 2 - x) * by + x - this.width / 2, (this.shift[1] + this.height / 2 - y) * by + y - this.height / 2];
        this.scale = scale;
    }

    pick(x, y) {
        const near = this.drawn.map(({ fixture, at }) => [Math.hypot(at[0] - x, at[1] - y), fixture]).filter(([distance]) => distance < 26).sort((a, b) => a[0] - b[0])[0];
        this.picked = near ? near[1][0] : null;
        const row = near && document.getElementById(`fixture-${this.picked}`);
        this.detailsTarget.replaceChildren();
        document.querySelectorAll('.rig-fixtures .is-picked').forEach((other) => other.classList.remove('is-picked'));
        if (row) {
            row.classList.add('is-picked');
            const link = document.createElement('a');
            link.href = `#${row.id}`;
            link.textContent = [...row.querySelectorAll('.fixture-number, .row-title')].map((part) => part.textContent.trim()).filter(Boolean).join(' ');
            const more = [...row.querySelectorAll('.row-detail, .fixture-address')].map((part) => part.textContent.trim().replace(/\s+/g, ' ')).filter(Boolean).join(', ');
            this.detailsTarget.append(link, ` ${more}`);
        }
        this.draw();
    }
}
