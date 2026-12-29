// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * As much of a browser's DOMParser as assets/gdtf.js uses, for the checks, where there is no browser:
 * elements with their attributes and children, found by the name of the tag. Text is left out.
 */
const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };

class Element {
    constructor(nodeName) {
        this.nodeName = nodeName;
        this.children = [];
        this.attributes = new Map();
    }

    getAttribute(name) {
        return this.attributes.get(name) ?? null;
    }

    querySelectorAll(name) {
        const found = [];
        for (const one of this.children) {
            if (name === '*' || one.nodeName === name) {
                found.push(one);
            }
            found.push(...one.querySelectorAll(name));
        }

        return found;
    }

    querySelector(name) {
        return this.querySelectorAll(name)[0] ?? null;
    }
}

/** A browser doesn't throw either: what can't be read becomes a document with a "parsererror" in it. */
function failed() {
    const root = new Element('parsererror');

    return { documentElement: root, querySelector: (name) => (name === 'parsererror' ? root : null) };
}

export class DOMParser {
    parseFromString(text) {
        const open = [];
        let root = null;
        const tags = /<!--[\s\S]*?-->|<\?[\s\S]*?\?>|<!\[CDATA\[[\s\S]*?\]\]>|<(\/?)([A-Za-z_][\w.:-]*)((?:\s+[\w.:-]+\s*=\s*(?:"[^"<]*"|'[^'<]*'))*)\s*(\/?)>|<|[^<]+/g;
        for (const [all, closes, name, attributes, empty] of text.matchAll(tags)) {
            if (name === undefined) {
                // Comments, the declaration and text. A "<" by itself is no XML, and neither is text around the root.
                if (all === '<' || (open.length === 0 && !/^(<!--|<\?|\s*$)/.test(all))) {
                    return failed();
                }
                continue;
            }
            if (closes) {
                if (open.pop()?.nodeName !== name || attributes || empty) {
                    return failed();
                }
                continue;
            }
            const element = new Element(name);
            for (const [, key, , double, single] of attributes.matchAll(/([\w.:-]+)\s*=\s*("([^"]*)"|'([^']*)')/g)) {
                element.attributes.set(key, (double ?? single).replace(/&(#x[0-9a-fA-F]+|#\d+|\w+);/g, (whole, code) => (
                    code[0] === '#' ? String.fromCodePoint(Number(code[1] === 'x' ? `0${code.slice(1)}` : code.slice(1))) : ENTITIES[code] ?? whole
                )));
            }
            if (open.length > 0) {
                open.at(-1).children.push(element);
            } else if (root === null) {
                root = element;
            } else {
                return failed();
            }
            if (!empty) {
                open.push(element);
            }
        }
        if (root === null || open.length > 0) {
            return failed();
        }

        return { documentElement: root, querySelector: (name) => (root.nodeName === name ? root : root.querySelector(name)) };
    }
}
