// SPDX-License-Identifier: AGPL-3.0-or-later
import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
import * as drafts from '../drafts.js';
import { GdtfProblem, readGdtf } from '../gdtf.js';
import { barKey, carry, held, piles, sheetOf, snap, step } from '../plot.js';
import { isReachable } from '../waiting.js';

/* stimulusFetch: 'lazy' */
/*
 * Changes the heads of a patch, also without a connection. Every change is kept on this device at
 * once, together with the heads it was made from, so it doesn't matter what the page shows the next
 * time. Publishing is always done by hand. The server puts the changes into the original file, so
 * only what was changed is sent.
 *
 * A row is {at, type, name, universe, address, number, bar, x, y, z, was, gone}. "at" is its place in
 * the file and "was" what is there; a new row has neither. "type" is an index in the file, the name of
 * a simple type, or the key of a type out of a GDTF file, which has its names in "lib".
 *
 * Where a head is, is kept as in the file: whole millimetres from the middle of the front edge of the
 * stage, x to the right as the audience sees it and y away from the audience, z above the stage floor.
 * It is typed in metres. A head may be without an address, and is then on no universe.
 */
const FIELDS = ['number', 'name', 'universe', 'address'];
const PLACE = ['bar', 'x', 'y', 'z'];
const LIMITS = { number: 999999, universe: 63999, address: 512 };
/** How far a place may be, in millimetres. */
const REACH = { x: 1000000, y: 1000000, z: 100000 };
const BAR_NAME = 80;
const SVG = 'http://www.w3.org/2000/svg';
/** How near a bar takes hold of a head that is let go, and how far apart heads at one spot are drawn, in the units of the drawing. */
const GRIP = 12;
const PILE = 13;
/** One step of an arrow key, in millimetres. */
const NUDGE = 50;
const SLOTS = 512;
const MANY = 12;

export default class extends Controller {
    static targets = ['conflict', 'conflictText', 'adding', 'newType', 'newCount', 'newUniverse', 'newAddress', 'newUnpatched', 'newProblem', 'filterField', 'filter', 'places', 'plan', 'marks', 'readout', 'unplaced', 'chips', 'rows', 'row', 'bar', 'count', 'review', 'list', 'newer', 'note', 'problem', 'publish'];
    static values = { patch: String, title: String, base: Number, token: String, heads: Array, types: Object, simple: Object, texts: Object, plot: Boolean, bars: Array };

    connect() {
        // Turbo may show a page again that it kept with the rows in it.
        this.rowsTarget.replaceChildren();
        this.types = new Map([...Object.entries(this.typesValue).map(([key, type]) => [Number(key), type]), ...Object.entries(this.simpleValue)]);
        this.draft = drafts.read(this.patchValue);
        this.base = this.draft?.base ?? this.baseValue;
        // The rows of a draft may be of an older revision, and so are its types.
        Object.entries(this.draft?.types ?? {}).forEach(([key, type]) => this.types.set(type.lib ? key : Number(key), type));
        // Where the server doesn't write places yet, they are neither shown nor sent.
        this.fields = this.plotValue ? [...FIELDS, ...PLACE] : FIELDS;
        this.bars = new Map(this.barsValue.map((bar) => [barKey(bar.name), bar]));
        this.heads = this.draft?.heads ?? this.headsValue.map((head) => ({ ...head, was: Object.fromEntries(this.fields.map((field) => [field, head[field]])) }));
        this.noteTarget.value = this.draft?.note ?? '';
        this.rowOf = new Map();
        this.rowsTarget.append(...this.heads.map((head) => this.build(head)));
        this.filterFieldTarget.hidden = this.heads.length <= MANY;
        if (this.hasPlacesTarget) {
            this.placesTarget.checked = this.heads.some((head) => PLACE.some((field) => (head[field] ?? null) !== null));
            this.showPlaces();
        }
        this.fillTypes();
        this.suggest();
        this.check();
        this.plot();
        this.element.hidden = false;
        if (this.hasPlanTarget) {
            // On a phone the drawing is wider than the screen. It starts in the middle, where the stage is, which it couldn't while it was hidden.
            const frame = this.planTarget.closest('.plot-scroll');
            frame.scrollLeft = (frame.scrollWidth - frame.clientWidth) / 2;
        }
        if (this.draft && this.base < this.baseValue) {
            this.showConflict(this.text('newer', { number: this.baseValue }));
            // Our own, if only the answer got lost the last time.
            if (this.draft.key && isReachable()) {
                this.send(this.draft.separate ?? false).then(({ location }) => location && this.leave(location)).catch(() => {});
            }
        }
    }

    disconnect() {
        clearTimeout(this.waiting);
        this.element.hidden = true;
    }

    // Rows

    build(head) {
        const row = this.rowTarget.content.cloneNode(true).firstElementChild;
        this.fill(row, head);
        row.querySelector('.head-type').textContent = this.types.get(head.type)?.label ?? '';
        this.rowOf.set(row, head);
        this.draw(row, head);

        return row;
    }

    /** Writes what a head has into the fields of its row. A length is typed in metres. */
    fill(row, head, fields = this.fields) {
        for (const field of fields) {
            const value = head[field] ?? null;
            row.querySelector(`[data-field=${field}]`).value = value === null ? '' : field in REACH ? value / 1000 : value;
        }
    }

    typed(event) {
        const row = event.target.closest('.head-row');
        const head = this.rowOf.get(row);
        const field = event.target.dataset.field;
        const value = event.target.value.trim();
        if (field in REACH) {
            // The browser gives nothing for what is no number, and says so.
            // Adding zero makes the minus zero of "-0" a plain one.
            head[field] = value === '' ? (event.target.validity.badInput ? NaN : null) : Math.round(Number(value) * 1000) + 0;
        } else if (field === 'bar') {
            head.bar = value === '' ? null : value;
        } else {
            head[field] = field === 'name' ? value : value === '' ? null : /^\d+$/.test(value) ? Number(value) : value;
        }
        // An address needs a universe, and a head that had neither gets the one new heads get.
        if (field === 'address' && head.address !== null && (head.universe ?? null) === null) {
            head.universe = Number(this.newUniverseTarget.value) || 1;
            this.fill(row, head, ['universe']);
        }
        this.draw(row, head);
        clearTimeout(this.waiting);
        this.waiting = setTimeout(() => this.settled(), 250);
    }

    /** What was typed is complete, so it is worth keeping and comparing. */
    settled(event) {
        clearTimeout(this.waiting);
        const field = event?.target?.dataset?.field;
        if (field === 'bar' || field === 'x' || field === 'y') {
            const row = event.target.closest('.head-row');
            this.hang(row, this.rowOf.get(row), field);
        }
        this.check();
        this.keep();
        this.plot();
    }

    /**
     * A measured bar knows how far back and how high it is, so nobody has to type that for every head on it.
     * One that runs along the stage knows how far to the side instead. A boom or a stand is one spot, and its
     * heads are all there.
     */
    hang(row, head, field) {
        const bar = this.bars.get(barKey(head.bar));
        if (!bar || bar.distance === null) {
            return;
        }
        if (bar.spot) {
            if (field === 'bar') {
                Object.assign(head, { x: bar.offset ?? 0, y: bar.distance });
            }
        } else {
            Object.assign(head, held(bar, head, field) ?? {});
        }
        if (!bar.spot && field === 'bar' && bar.height !== null) {
            head.z = bar.height;
        }
        this.fill(row, head, PLACE);
        this.draw(row, head);
    }

    showPlaces() {
        this.rowsTarget.classList.toggle('shows-places', this.placesTarget.checked);
    }

    // The drawing

    /** Draws every head that has a place, and lists those that have none yet. */
    plot() {
        if (!this.hasMarksTarget || this.dragging) {
            return;
        }
        const focused = this.headOf?.get(document.activeElement) ?? this.chipOf?.get(document.activeElement);
        const placed = this.heads.filter((head) => !head.gone && Number.isInteger(head.x) && Number.isInteger(head.y));
        const waiting = this.heads.filter((head) => !head.gone && (head.x ?? null) === null && (head.y ?? null) === null);
        const before = piles(placed);
        this.armed = waiting.includes(this.armed) ? this.armed : null;
        this.headOf = new WeakMap();
        this.chipOf = new WeakMap();
        this.shown = new Map();
        this.marksTarget.replaceChildren(...placed.map((head) => this.mark(head, before.get(head))));
        this.unplacedTarget.hidden = waiting.length === 0;
        this.chipsTarget.replaceChildren(...waiting.map((head) => this.chip(head)));
        // The one the keyboard was on is still the same head, drawn anew.
        this.shown.get(focused)?.focus({ preventScroll: true });
    }

    mark(head, pile) {
        const { x, y } = this.toPoint(head);
        const mark = document.createElementNS(SVG, 'g');
        mark.setAttribute('class', `plot-mark is-${sheetOf(head, this.bars)}${(head.address ?? null) === null ? ' is-unpatched' : ''}`);
        mark.setAttribute('transform', `translate(${x + pile * PILE} ${y})`);
        mark.setAttribute('tabindex', '0');
        mark.setAttribute('role', 'button');
        mark.setAttribute('aria-label', this.says(head));
        // Something a finger can take hold of, the head itself, and its number.
        const [hold, dot] = [16, 7].map((radius) => {
            const circle = document.createElementNS(SVG, 'circle');
            circle.setAttribute('r', radius);

            return circle;
        });
        hold.setAttribute('class', 'plot-hold');
        const number = document.createElementNS(SVG, 'text');
        number.setAttribute('class', 'plot-number');
        number.setAttribute('y', '-11');
        number.setAttribute('text-anchor', 'middle');
        number.textContent = head.number ?? '·';
        mark.append(hold, dot, number);
        this.headOf.set(mark, head);
        this.shown.set(head, mark);

        return mark;
    }

    chip(head) {
        const item = document.createElement('li');
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'plot-chip';
        chip.setAttribute('aria-pressed', String(head === this.armed));
        chip.textContent = `${head.number ?? ''} ${head.name}`.trim();
        item.append(chip);
        this.chipOf.set(chip, head);
        this.shown.set(head, chip);

        return item;
    }

    /** A head and where it is, in words. */
    says(head) {
        const where = [head.bar, ...['x', 'y', 'z'].filter((field) => (head[field] ?? null) !== null).map((field) => `${this.text(field).toLocaleLowerCase()} ${this.show(field, head[field])}`)].filter(Boolean);

        return `${head.number ?? ''} ${head.name}${where.length > 0 ? `: ${where.join(', ')}` : ''}`.trim();
    }

    /** Where on the stage a click or a finger is, in millimetres. */
    toPlace(event) {
        const at = new DOMPoint(event.clientX, event.clientY).matrixTransform(this.planTarget.getScreenCTM().inverse());
        const { scale, centre, edge } = this.planTarget.dataset;

        return { x: ((at.x - centre) / scale) * 1000, y: ((edge - at.y) / scale) * 1000 };
    }

    toPoint(place) {
        const { scale, centre, edge } = this.planTarget.dataset;

        return { x: Math.round((Number(centre) + (place.x / 1000) * scale) * 10) / 10, y: Math.round((edge - (place.y / 1000) * scale) * 10) / 10 };
    }

    /** Where it would be if it were let go here. Only the bars that are drawn take hold of it. */
    letGo(event) {
        const sheet = this.element.querySelector('.plot-sheets input:checked')?.value ?? 'all';
        const bars = [...this.bars.values()].filter((bar) => sheet === 'all' || (sheet === 'flown') === bar.flown);
        const to = snap(this.toPlace(event), bars, (GRIP / this.planTarget.dataset.scale) * 1000);

        return { ...to, x: Math.max(-REACH.x, Math.min(REACH.x, to.x)), y: Math.max(-REACH.y, Math.min(REACH.y, to.y)) };
    }

    grab(event) {
        const mark = event.target.closest('.plot-mark');
        const head = mark && this.headOf.get(mark);
        if (!head || event.button > 0) {
            return;
        }
        mark.setPointerCapture(event.pointerId);
        this.dragging = { mark, head, pointer: event.pointerId, from: [event.clientX, event.clientY], to: null };
        this.readoutTarget.textContent = this.says(head);
    }

    drag(event) {
        const dragging = this.dragging;
        if (!dragging || event.pointerId !== dragging.pointer) {
            return;
        }
        // A finger that only touched it has moved nothing.
        if (!dragging.to && Math.hypot(event.clientX - dragging.from[0], event.clientY - dragging.from[1]) < 4) {
            return;
        }
        dragging.to = this.letGo(event);
        const { x, y } = this.toPoint(dragging.to);
        dragging.mark.setAttribute('transform', `translate(${x} ${y})`);
        dragging.mark.classList.toggle('is-held', Boolean(dragging.to.bar));
        const there = { ...dragging.head };
        carry(there, dragging.to, this.bars);
        this.readoutTarget.textContent = this.says(there);
    }

    drop(event) {
        const dragging = this.dragging;
        if (!dragging || event.pointerId !== dragging.pointer) {
            return;
        }
        this.dragging = null;
        // The click that follows is the end of this, and puts nothing else there.
        this.dropped = true;
        setTimeout(() => { this.dropped = false; }, 0);
        if (dragging.to && event.type === 'pointerup') {
            carry(dragging.head, dragging.to, this.bars);
            this.put(dragging.head);
        } else {
            this.plot();
        }
        this.shown.get(dragging.head)?.focus({ preventScroll: true });
    }

    /** A head is somewhere else: in its row, on the drawing and in what is kept on this device. */
    put(head) {
        const row = [...this.rowOf].find(([, other]) => other === head)[0];
        this.fill(row, head, PLACE);
        this.draw(row, head);
        this.settled();
        this.readoutTarget.textContent = this.says(head);
    }

    /** With the keyboard: the arrows move it, Delete takes it off the plot, Enter goes to its row. */
    nudge(event) {
        const head = this.headOf.get(event.target.closest('.plot-mark'));
        // Not "step": that is the function from plot.js that moves it.
        const far = (event.shiftKey ? 10 : 1) * NUDGE;
        const [right, back] = { ArrowLeft: [-far, 0], ArrowRight: [far, 0], ArrowUp: [0, far], ArrowDown: [0, -far] }[event.key] ?? [0, 0];
        if (!head || (right === 0 && back === 0 && !['Delete', 'Backspace', 'Enter'].includes(event.key))) {
            return;
        }
        event.preventDefault();
        if (event.key === 'Enter') {
            const row = [...this.rowOf].find(([, other]) => other === head)[0];
            row.hidden = false;
            row.querySelector('[data-field=name]').focus();
            return;
        }
        if (right !== 0 || back !== 0) {
            // Along its bar it stays on it, whichever way the bar runs.
            step(head, this.bars, right, back);
            Object.assign(head, { x: Math.max(-REACH.x, Math.min(REACH.x, head.x)), y: Math.max(-REACH.y, Math.min(REACH.y, head.y)) });
        } else {
            Object.assign(head, { x: null, y: null });
        }
        this.put(head);
        if (head.x === null) {
            this.readoutTarget.textContent = this.text('off_plot', { name: head.name });
        }
    }

    /** Chooses which of the heads without a place the next click on the drawing is for. */
    arm(event) {
        const head = this.chipOf.get(event.target.closest('button'));
        if (!head) {
            return;
        }
        this.armed = this.armed === head ? null : head;
        this.plot();
        this.readoutTarget.textContent = this.armed ? this.text('place_here', { name: head.name }) : this.text('plot_help');
    }

    place(event) {
        const head = this.armed;
        if (!head || this.dropped || event.target.closest('.plot-mark')) {
            return;
        }
        // Then it is the turn of the next one, so that a bar is filled with one click for each head.
        const waiting = this.heads.filter((other) => !other.gone && (other.x ?? null) === null && (other.y ?? null) === null);
        this.armed = waiting[waiting.indexOf(head) + 1] ?? null;
        carry(head, this.letGo(event), this.bars);
        this.put(head);
        if (this.armed) {
            this.readoutTarget.textContent = `${this.says(head)}. ${this.text('place_here', { name: this.armed.name })}`;
        }
    }

    remove(event) {
        const row = event.target.closest('.head-row');
        const head = this.rowOf.get(row);
        if (head.was) {
            head.gone = true;
            this.draw(row, head);
            row.querySelector('.head-note button').focus();
        } else {
            const next = row.nextElementSibling ?? row.previousElementSibling;
            this.heads.splice(this.heads.indexOf(head), 1);
            this.rowOf.delete(row);
            row.remove();
            next?.querySelector('.head-remove').focus();
        }
        this.settled();
    }

    undo(event) {
        const row = event.target.closest('.head-row');
        const head = this.rowOf.get(row);
        Object.assign(head, head.was, { gone: undefined });
        this.fill(row, head);
        this.draw(row, head);
        row.querySelector('[data-field=name]').focus();
        this.settled();
    }

    draw(row, head) {
        const isChanged = this.changes(head).length > 0;
        const note = row.querySelector('.head-note');
        row.classList.toggle('is-changed', isChanged || !head.was);
        row.classList.toggle('is-gone', Boolean(head.gone));
        row.querySelectorAll('input').forEach((input) => { input.disabled = Boolean(head.gone); });
        row.querySelector('.head-remove').hidden = Boolean(head.gone);
        note.hidden = !head.gone && !isChanged;
        note.querySelector('span').textContent = head.gone ? this.text('removed') : isChanged ? `${this.text('before')}: ${this.before(head)}.` : '';
        this.explain(row, head);
    }

    /** The first thing that is wrong with it, and the field. */
    fault(head) {
        if (head.gone) {
            return null;
        }
        if (!head.name) {
            return ['name', this.text('bad_name')];
        }
        // Without an address it is on the plot and not patched yet: as it came, or where this server writes such heads.
        const isUnpatched = (head.address ?? null) === null && (this.plotValue || (head.was && (head.was.address ?? null) === null));
        for (const field of isUnpatched ? ['number'] : ['number', 'universe', 'address']) {
            const value = head[field];
            const least = field === 'number' ? 0 : 1;
            if (!(field === 'number' && value === null) && !(Number.isInteger(value) && value >= least && value <= LIMITS[field])) {
                return [field, this.text(`bad_${field}`, { limit: LIMITS[field] })];
            }
        }
        if (this.plotValue) {
            if ((head.bar ?? '').length > BAR_NAME) {
                return ['bar', this.text('bad_bar', { limit: BAR_NAME })];
            }
            for (const field of ['x', 'y', 'z']) {
                const value = head[field] ?? null;
                if (value !== null && !(Number.isInteger(value) && Math.abs(value) <= REACH[field])) {
                    return [field, this.text('bad_length', { limit: REACH[field] / 1000 })];
                }
            }
            if (((head.x ?? null) === null) !== ((head.y ?? null) === null)) {
                return [(head.x ?? null) === null ? 'x' : 'y', this.text('bad_place')];
            }
        }
        if (isUnpatched) {
            return null;
        }
        // One that ran too far before is left alone, as long as nobody moves it.
        const last = this.last(head);

        return last > SLOTS && head.address !== head.was?.address ? ['address', this.text('bad_end', { last, limit: SLOTS })] : null;
    }

    explain(row, head) {
        const fault = this.fault(head);
        const problem = row.querySelector('.head-problem');
        problem.hidden = !fault;
        problem.textContent = fault?.[1] ?? '';
        row.classList.toggle('has-fault', Boolean(fault));
        for (const field of this.fields) {
            const input = row.querySelector(`[data-field=${field}]`);
            input.toggleAttribute('aria-invalid', fault?.[0] === field);
        }
    }

    last(head) {
        return head.address + (this.types.get(head.type)?.channels ?? 1) - 1;
    }

    /** The fields that aren't as in the file. A universe says nothing while there is no address. */
    changes(head) {
        return head.was ? this.fields.filter((field) => !Object.is(head[field] ?? null, head.was[field] ?? null) && !(field === 'universe' && (head.address ?? null) === null)) : [];
    }

    before(head) {
        return this.changes(head).map((field) => `${this.text(field).toLocaleLowerCase()} ${this.show(field, head.was[field])}`).join(', ');
    }

    /** A value as it is read: a length in metres, and a word for nothing. */
    show(field, value) {
        if ((value ?? null) === null) {
            return this.text('none');
        }

        return field in REACH ? `${new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 3 }).format(value / 1000)} m` : value;
    }

    /** Counts the changes, and shows whether anything can be published. */
    check() {
        const changed = this.heads.filter((head) => head.gone || !head.was || this.changes(head).length > 0);
        this.barTarget.hidden = changed.length === 0;
        this.countTarget.textContent = changed.length;

        return changed;
    }

    narrow() {
        const words = this.filterTarget.value.trim().toLocaleLowerCase();
        for (const [row, head] of this.rowOf) {
            const text = `${head.number ?? ''} ${head.name} ${this.types.get(head.type)?.label ?? ''} ${head.universe ?? ''}/${head.address ?? ''} ${head.bar ?? ''}`.toLocaleLowerCase();
            row.hidden = words !== '' && !text.includes(words);
        }
    }

    // New heads

    fillTypes() {
        const option = ([key, type]) => new Option(type.channels > 1 ? `${type.label} (${type.channels})` : type.label, key);
        const inFile = [...this.types].filter(([key]) => typeof key === 'number').filter(([, type], index, all) => all.findIndex(([, other]) => other.label === type.label && other.channels === type.channels) === index);
        // A simple one that is in the file already is offered once.
        const simple = [...this.types].filter(([key, type]) => typeof key === 'string' && !type.lib && !inFile.some(([, other]) => other.label === type.label && other.channels === type.channels));
        // Those out of GDTF files with their modes, the last one that was opened first.
        const groups = new Map();
        [...this.types].filter(([, type]) => type.lib).forEach(([key, type]) => {
            const name = `${type.lib.brand} ${type.lib.model}`;
            const options = [...groups.get(name) ?? [], new Option(`${type.lib.model}, ${type.lib.mode} (${type.channels})`, key)];
            groups.delete(name);
            groups.set(name, options);
        });
        const opened = [...groups].reverse().map(([name, options]) => {
            const group = document.createElement('optgroup');
            group.label = name;
            group.append(...options);

            return group;
        });
        this.newTypeTarget.replaceChildren(...opened, ...[...inFile, ...simple].map(option));
    }

    async openFile(event) {
        const [file] = event.target.files;
        event.target.value = '';
        if (!file) {
            return;
        }
        this.newProblemTarget.hidden = true;
        try {
            this.offer({ detail: await readGdtf(file) });
        } catch (error) {
            this.newProblemTarget.textContent = this.text(`file_${error instanceof GdtfProblem ? error.message : 'not_gdtf'}`);
            this.newProblemTarget.hidden = false;
        }
    }

    /** Puts a fixture with all its modes among the types, and chooses its first one. */
    offer({ detail: { brand, model, modes } }) {
        // Modes of another revision of the file, unless a head has one.
        [...this.types].filter(([key, type]) => type.lib?.brand === brand && type.lib.model === model && !this.heads.some((head) => head.type === key)).forEach(([key]) => this.types.delete(key));
        const keys = modes.map(({ name, channels }) => {
            const key = JSON.stringify([brand, model, name, channels]);
            this.types.delete(key);
            this.types.set(key, { label: `${brand} ${model}, ${name}`, channels, lib: { brand, model, mode: name } });

            return key;
        });
        this.newProblemTarget.hidden = true;
        this.fillTypes();
        this.newTypeTarget.value = keys[0];
        this.suggest();
        this.newTypeTarget.focus();
    }

    /** Heads without an address need neither of the two fields. */
    unpatched() {
        this.newUniverseTarget.disabled = this.newUnpatchedTarget.checked;
        this.newAddressTarget.disabled = this.newUnpatchedTarget.checked;
    }

    newType() {
        const key = this.newTypeTarget.value;

        return /^\d+$/.test(key) ? Number(key) : key;
    }

    /** The first address with enough room behind the last head. */
    suggest() {
        const universe = Number(this.newUniverseTarget.value);
        const channels = (this.types.get(this.newType())?.channels ?? 1) * (Number(this.newCountTarget.value) || 1);
        const next = 1 + Math.max(0, ...this.heads.filter((head) => !head.gone && head.universe === universe && Number.isInteger(head.address)).map((head) => this.last(head)));
        this.newAddressTarget.value = next + channels - 1 <= SLOTS ? next : '';
    }

    add() {
        const type = this.newType();
        const { label, channels } = this.types.get(type);
        const count = Number(this.newCountTarget.value);
        // On the plot first, and patched later.
        const isUnpatched = this.hasNewUnpatchedTarget && this.newUnpatchedTarget.checked;
        const universe = Number(this.newUniverseTarget.value);
        const address = Number(this.newAddressTarget.value);
        const last = address + count * channels - 1;
        this.newProblemTarget.hidden = isUnpatched || (last <= SLOTS && universe <= LIMITS.universe);
        if (!this.newProblemTarget.hidden) {
            this.newProblemTarget.textContent = universe > LIMITS.universe ? this.text('bad_universe', { limit: LIMITS.universe }) : this.text('no_room', { last, limit: SLOTS });
            return;
        }
        const start = 1 + this.heads.filter((head) => head.type === type || this.types.get(head.type)?.label === label).length;
        const name = [...label.split(',')[0]].slice(0, 70).join('');
        const rows = Array.from({ length: count }, (_, index) => {
            const head = { type, name: `${name} ${start + index}`, universe: isUnpatched ? null : universe, address: isUnpatched ? null : address + index * channels, number: null };
            this.heads.push(head);

            return this.build(head);
        });
        this.rowsTarget.append(...rows);
        this.filterTarget.value = '';
        this.narrow();
        this.filterFieldTarget.hidden = this.heads.length <= MANY;
        this.settled();
        this.suggest();
        const input = rows[0].querySelector('[data-field=name]');
        input.focus();
        input.select();
    }

    // Draft and publishing

    keep() {
        if (this.check().length === 0) {
            drafts.remove(this.patchValue);
            this.draft = null;
            return;
        }
        const types = Object.fromEntries([...this.types].filter(([key, type]) => typeof key === 'number' || (type.lib && this.heads.some((head) => head.type === key))));
        this.draft = { title: this.titleValue, base: this.base, types, heads: this.heads, note: this.noteTarget.value.trim() };
        if (!drafts.write(this.patchValue, this.draft)) {
            this.barTarget.querySelector('.publish-kept').textContent = this.text('full');
        }
    }

    review() {
        this.settled();
        const wrong = [...this.rowOf].find(([, head]) => this.fault(head));
        if (wrong) {
            const field = this.fault(wrong[1])[0];
            this.filterTarget.value = '';
            this.narrow();
            if (PLACE.includes(field) && !this.placesTarget.checked) {
                this.placesTarget.checked = true;
                this.showPlaces();
            }
            wrong[0].querySelector(`[data-field=${field}]`).focus();
            return;
        }
        this.listTarget.replaceChildren(...this.check().map((head) => this.line(head)));
        if (this.hasNewerTarget) {
            // Such a patch is of the newer form of the file, which an older app doesn't open.
            this.newerTarget.hidden = !this.heads.some((head) => !head.gone && ((head.address ?? null) === null || PLACE.some((field) => (head[field] ?? null) !== null)));
        }
        this.sayWhetherReachable();
        this.reviewTarget.showModal();
    }

    line(head) {
        const line = document.createElement('li');
        const name = document.createElement('strong');
        const what = document.createElement('span');
        name.textContent = head.gone ? head.was.name : head.name;
        what.textContent = head.gone ? this.text('removed') : head.was
            ? this.changes(head).map((field) => `${this.text(field)}: ${this.show(field, head[field])} (${this.text('was', { value: this.show(field, head.was[field]) })})`).join(', ')
            : `${this.text('added')}: ${this.types.get(head.type).label}, ${(head.address ?? null) === null ? this.text('unpatched') : `${this.text('universe').toLocaleLowerCase()} ${head.universe}, ${this.text('address').toLocaleLowerCase()} ${head.address}`}`;
        line.append(name, what);
        const others = head.gone ? [] : this.sharing(head);
        if (others.length > 0) {
            const hint = document.createElement('span');
            hint.className = 'hint';
            hint.textContent = this.text('same', { name: others.slice(0, 5).map((other) => other.name).join(', ') });
            line.append(hint);
        }

        return line;
    }

    /** Often on purpose, so it is only said. */
    sharing(head) {
        const isPatched = (one) => Number.isInteger(one.address);

        return isPatched(head) ? this.heads.filter((other) => other !== head && !other.gone && isPatched(other) && other.universe === head.universe && other.address <= this.last(head) && this.last(other) >= head.address) : [];
    }

    sayWhetherReachable() {
        this.problemTarget.hidden = isReachable();
        this.problemTarget.textContent = isReachable() ? '' : this.text('no_connection');
    }

    close() {
        this.reviewTarget.close();
    }

    publish() {
        return this.deliver(false);
    }

    separate() {
        return this.deliver(true);
    }

    async deliver(separate) {
        this.publishTarget.disabled = true;
        this.settled();
        try {
            const answer = await this.send(separate);
            if (answer.location) {
                this.leave(answer.location);
                return;
            }
            if (answer.newest) {
                this.close();
                this.showConflict(answer.message);
                return;
            }
            this.showProblem(answer.message ?? this.text('failed'));
        } catch {
            this.showProblem(this.text(isReachable() ? 'failed' : 'no_connection'));
        } finally {
            this.publishTarget.disabled = false;
        }
    }

    showProblem(message) {
        // From the notice about a newer revision the review may be closed.
        const place = this.reviewTarget.open ? this.problemTarget : this.conflictTextTarget;
        place.textContent = message;
        place.hidden = false;
    }

    /** @returns {Promise<{location?: string, newest?: number, message?: string}>} */
    async send(separate) {
        // The same key for the same changes, in case the answer gets lost and they are sent again.
        if (!this.draft.key || (this.draft.separate ?? false) !== separate) {
            this.draft.key = [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => byte.toString(16).padStart(2, '0')).join('');
            this.draft.separate = separate;
            drafts.write(this.patchValue, this.draft);
        }
        const body = new URLSearchParams({ base: this.base, changes: JSON.stringify(this.collect()), note: this.draft.note });
        if (separate) {
            body.set('separate', '1');
        }
        const ask = (token) => fetch(`/patches/${this.patchValue}/heads`, { method: 'POST', body, headers: { Accept: 'application/json', 'X-Token': token, 'Idempotency-Key': this.draft.key } });
        let response = await ask(this.tokenValue);
        if (response.redirected || [401, 403].includes(response.status)) {
            // The page is older than the session, or was kept on the device. A new one brings a new token.
            const page = await fetch(`/patches/${this.patchValue}/heads?fresh=1`, { headers: { Accept: 'text/html' } });
            const token = page.ok && !page.redirected ? new DOMParser().parseFromString(await page.text(), 'text/html').querySelector('[data-heads-token-value]')?.dataset.headsTokenValue : null;
            if (!token) {
                return { message: this.text(page.redirected ? 'signed_out' : 'failed') };
            }
            this.tokenValue = token;
            response = await ask(token);
        }

        return (response.headers.get('Content-Type') ?? '').startsWith('application/json') ? response.json() : {};
    }

    collect() {
        const pick = (head, fields) => Object.fromEntries(fields.map((field) => [field, head[field] ?? null]));
        // Where a head is, is two numbers that only mean something together.
        const whole = (fields) => (fields.some((field) => field === 'x' || field === 'y') ? [...new Set([...fields, 'x', 'y'])] : fields);

        return {
            changed: Object.fromEntries(this.heads.filter((head) => !head.gone && this.changes(head).length > 0).map((head) => [head.at, pick(head, whole(this.changes(head)))])),
            removed: this.heads.filter((head) => head.gone).map((head) => head.at),
            added: this.heads.filter((head) => !head.was).map((head) => {
                const { lib, channels } = this.types.get(head.type);

                return { ...pick(head, this.fields), type: lib ? { ...lib, channels } : head.type };
            }),
        };
    }

    leave(location) {
        drafts.remove(this.patchValue);
        this.draft = null;
        // The page as it was before mustn't come back out of Turbo's memory.
        Turbo.cache.clear();
        Turbo.visit(location, { action: 'replace' });
    }

    discard() {
        if (confirm(this.text('discard'))) {
            this.leave(`/patches/${this.patchValue}`);
        }
    }

    showConflict(message) {
        this.conflictTextTarget.textContent = message;
        this.conflictTarget.hidden = false;
        this.conflictTarget.scrollIntoView({ block: 'center' });
    }

    text(key, values = {}) {
        return Object.entries(values).reduce((text, [name, value]) => text.replaceAll(`#${name}`, value), this.textsValue[key]);
    }
}
