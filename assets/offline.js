// SPDX-License-Identifier: AGPL-3.0-or-later

/* On the page for "no connection": what can be read all the same. Stands alone, because nothing else is loaded there. */
const list = document.querySelector('[data-kept-list]');
if (list && (await caches.has('cug-pages'))) {
    // Photos, files and contacts are reached from the venue or show they belong to.
    const order = ['/', '/calendar', '/performances/', '/venues', '/shows', '/patches/', '/seating/', '/waiting'];
    const rank = (path) => order.findLastIndex((start) => (start.length > 1 ? path.startsWith(start) : path === start));
    const cache = await caches.open('cug-pages');
    const pages = await Promise.all((await cache.keys()).filter((request) => rank(new URL(request.url).pathname) >= 0).reverse().map(async (request) => {
        const kept = await cache.match(request, { ignoreVary: true });

        return { path: new URL(request.url).pathname, title: decodeURIComponent(kept.headers.get('X-Title') ?? '').replace(/, CUG$/, '') };
    }));
    const read = new DOMParser();
    for (const { path, title } of pages.sort((a, b) => rank(a.path) - rank(b.path))) {
        const item = document.createElement('li');
        const link = document.createElement('a');
        link.className = 'row-link';
        link.href = path;
        const text = document.createElement('span');
        text.className = 'row-title';
        // The title comes out of a page, where & is written as &amp;.
        text.textContent = read.parseFromString(title, 'text/html').documentElement.textContent;
        link.append(text);
        item.append(link);
        list.append(item);
    }
    list.closest('section').hidden = pages.length === 0;
}
