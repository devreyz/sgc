const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');
const {join} = require('node:path');

const script = fs.readFileSync(join(__dirname, '../../public/assets/sgc-route-navigation.js'), 'utf8');

function browser(initialPath, {cardSession = false, seedIntent = null} = {}) {
    const origin = 'https://sgc.test';
    const pages = [{url: new URL(initialPath, origin).href, state: null}];
    const storage = new Map();
    if (seedIntent !== null) {
        storage.set('sgc.route.navigation.intent', seedIntent);
    }
    let index = 0;
    let closeOverlay = () => false;
    let anchors = 0;
    let replaced = 0;
    let assigned = 0;
    let historyBacks = 0;
    let hashEvents = 0;
    const docListeners = new Map();
    const current = () => pages[index];

    const location = {
        get href() { return current().url; },
        set href(val) { current().url = new URL(val, origin).href; },
        origin,
        assign(url) {
            assigned++;
            pages.splice(index + 1, pages.length, {url: new URL(url, origin).href, state: null});
            index++;
        },
        replace(url) {
            replaced++;
            pages[index] = {url: new URL(url, origin).href, state: null};
        },
    };
    const history = {
        get state() { return current().state; },
        replaceState(state, _, url) {
            current().state = state;
            if (url) current().url = new URL(url, location.href).href;
        },
        back() {
            historyBacks++;
            if (index > 0) index--;
        },
    };
    const window = {
        location,
        addEventListener() {},
        dispatchEvent(event) {
            if (event && event.isHashChange) hashEvents++;
        },
        sgcOverlayBack: () => closeOverlay(),
    };
    const document = {
        body: {hasAttribute: name => name === 'data-sgc-card-session' && cardSession},
        addEventListener(type, fn) { docListeners.set(type, fn); },
        querySelector() { return null; },
        getElementById(id) { return id === 'avisos' ? {scrollIntoView() { anchors++; }} : null; },
    };

    vm.runInNewContext(script, {
        window,
        document,
        location,
        history,
        URL,
        URLSearchParams,
        FormData,
        HashChangeEvent: class { constructor() { this.isHashChange = true; } },
        sessionStorage: {
            getItem: key => storage.get(key) ?? null,
            setItem: (key, value) => storage.set(key, value),
            removeItem: key => storage.delete(key),
        },
    });

    return {
        api: window.sgcRouteNavigation,
        storage,
        window,
        get path() {
            const url = new URL(current().url);
            return url.pathname + url.search + url.hash;
        },
        get depth() { return index + 1; },
        get replaced() { return replaced; },
        get assigned() { return assigned; },
        get anchors() { return anchors; },
        get hashEvents() { return hashEvents; },
        get historyBacks() { return historyBacks; },
        setOverlay: handler => { closeOverlay = handler; },
    };
}

test('clears legacy redirect intent from sessionStorage on startup', () => {
    const app = browser('/tenant-a/delivery/projects', {
        seedIntent: JSON.stringify({target: '/broken/404', past: []}),
    });
    assert.equal(app.storage.has('sgc.route.navigation.intent'), false);
    assert.equal(app.assigned, 0);
    assert.equal(app.replaced, 0);
});

test('cross-page navigation is delegated to standard browser navigation without rewriting history', () => {
    const app = browser('/tenant-a/delivery/projects/10/register');
    assert.equal(app.api.navigate('/tenant-a/delivery/projects/10/associates'), false);
    assert.equal(app.api.navigate('/tenant-a/accounting'), false);
    assert.equal(app.api.navigate('https://external.example.com/page'), false);
    assert.equal(app.assigned, 0);
    assert.equal(app.replaced, 0);
    assert.equal(app.depth, 1);
});

test('exact same URL is ignored to prevent reload loops and duplicate entries', () => {
    const app = browser('/tenant-a/delivery/projects?status=active');
    assert.equal(app.api.navigate('/tenant-a/delivery/projects?status=active'), true);
    assert.equal(app.assigned, 0);
    assert.equal(app.replaced, 0);
});

test('same pathname query filter replaces current entry instead of stacking history', () => {
    const app = browser('/tenant-a/delivery/projects?status=active');
    assert.equal(app.api.navigate('/tenant-a/delivery/projects?status=all'), true);
    assert.equal(app.path, '/tenant-a/delivery/projects?status=all');
    assert.equal(app.replaced, 1);
    assert.equal(app.assigned, 0);
    assert.equal(app.depth, 1);
});

test('same-page anchor scrolls cleanly without duplicating history', () => {
    const app = browser('/tenant-a/delivery/projects');
    assert.equal(app.api.navigate('/tenant-a/delivery/projects#avisos'), true);
    assert.equal(app.path, '/tenant-a/delivery/projects#avisos');
    assert.equal(app.anchors, 1);
    assert.equal(app.hashEvents, 1);
    assert.equal(app.depth, 1);
});

test('back prioritizes keyboard and overlays, locks card session home, and delegates to native history otherwise', () => {
    const app = browser('/tenant-a/delivery/projects/10/producers');
    let kbClosed = false;
    let overlayClosed = false;

    app.window.SgcKeyboard = {
        handleBack: () => {
            if (kbClosed) return false;
            kbClosed = true;
            return true;
        },
    };
    app.setOverlay(() => {
        if (overlayClosed) return false;
        overlayClosed = true;
        return true;
    });

    assert.equal(app.api.back(), true);
    assert.equal(kbClosed, true);
    assert.equal(overlayClosed, false);

    assert.equal(app.api.back(), true);
    assert.equal(overlayClosed, true);

    // No synthetic parent invented: returns null so browser/WebView handles Back natively
    assert.equal(app.api.back(), null);
    assert.equal(app.replaced, 0);
    assert.equal(app.assigned, 0);

    const card = browser('/tenant-a/associate/dashboard', {cardSession: true});
    assert.equal(card.api.back(), false);
});
