const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');
const {join} = require('node:path');

const script = fs.readFileSync(join(__dirname, '../../public/assets/sgc-route-navigation.js'), 'utf8');

function browser(initialPath, cardSession = false) {
    const origin = 'https://sgc.test';
    const pages = [{ url: new URL(initialPath, origin).href, state: null }];
    const storage = new Map();
    let index = 0;
    let api;
    let closeOverlay = () => false;
    let anchors = 0;
    const current = () => pages[index];

    function mount() {
        const href = current().url;
        const location = {
            href, origin,
            assign(url) {
                pages.splice(index + 1, pages.length, {url, state:null});
                index++;
                mount();
            },
            replace(url) {
                pages[index] = {url, state:null};
                mount();
            },
        };
        const history = {
            get state() { return current().state; },
            replaceState(state, _, url) {
                current().state = state;
                if (url) current().url = location.href = new URL(url, location.href).href;
            },
            go(offset) {
                index += offset;
                assert.ok(index >= 0 && index < pages.length);
                mount();
            },
            back() { this.go(-1); },
        };
        const window = {location, addEventListener() {}, dispatchEvent() {}, sgcOverlayBack: () => closeOverlay()};
        const document = {
            body: {hasAttribute: name => name === 'data-sgc-card-session' && cardSession},
            addEventListener() {}, querySelector() { return null; },
            getElementById(id) { return id === 'avisos' ? { scrollIntoView() { anchors++; } } : null; },
        };
        vm.runInNewContext(script, {
            window, document, location, history, URL, crypto,
            HashChangeEvent: class {},
            sessionStorage: {
                getItem: key => storage.get(key) ?? null,
                setItem: (key, value) => storage.set(key, value),
                removeItem: key => storage.delete(key),
            },
        });
        api = window.sgcRouteNavigation;
    }
    mount();
    return {
        go: (url, tab) => api.navigate(url, tab),
        back: () => api.back(),
        get path() { const url = new URL(current().url); return url.pathname + url.search + url.hash; },
        get depth() { return index + 1; },
        get anchors() { return anchors; },
        setOverlay: handler => { closeOverlay = handler; },
    };
}

test('tabs and filters replace the current entry and Back restores the filtered project list', () => {
    const app = browser('/');
    app.go('/tenant-a/delivery');
    app.go('/tenant-a/delivery/projects', true);
    app.go('/tenant-a/delivery/projects?status=active');
    assert.equal(app.depth, 2);
    app.go('/tenant-a/delivery/projects/10/producers');
    app.go('/tenant-a/delivery/projects/10/deliveries');
    assert.equal(app.depth, 3);
    app.back();
    assert.equal(app.path, '/tenant-a/delivery/projects?status=active');
    app.back();
    assert.equal(app.path, '/');
    assert.equal(app.back(), false);
});

test('returning to a previously visited tab removes the nested branch and preserves portal home', () => {
    const app = browser('/');
    app.go('/tenant-a/delivery/projects');
    app.go('/tenant-a/delivery/projects/10/associates');
    app.go('/tenant-a/delivery/projects/10/associates/20');
    app.go('/tenant-a/delivery/conference-sheets', true);
    assert.equal(app.path, '/tenant-a/delivery/conference-sheets');
    assert.equal(app.depth, 3);
    app.back();
    assert.equal(app.path, '/tenant-a/delivery/projects');
    app.back();
    assert.equal(app.path, '/');
});

test('portal tabs return to the portal home before reaching the global hub', () => {
    const accounting = browser('/');
    accounting.go('/tenant-a/accounting');
    accounting.go('/tenant-a/accounting/processes', true);
    accounting.go('/tenant-a/accounting/fiscal', true);
    assert.equal(accounting.path, '/tenant-a/accounting/fiscal');
    accounting.back();
    assert.equal(accounting.path, '/tenant-a/accounting');
    accounting.back();
    assert.equal(accounting.path, '/');

    const provider = browser('/');
    provider.go('/tenant-a/provider');
    provider.go('/tenant-a/provider/orders', true);
    provider.back();
    assert.equal(provider.path, '/tenant-a/provider');
    provider.back();
    assert.equal(provider.path, '/');

    const services = browser('/');
    services.go('/tenant-a/services-management');
    services.go('/tenant-a/services-management/expenses', true);
    services.back();
    assert.equal(services.path, '/tenant-a/services-management');
    services.back();
    assert.equal(services.path, '/');
});

test('deep links return to valid parents when there is no entry from this app', () => {
    const app = browser('/tenant-a/delivery/projects/10/producers');
    app.back();
    assert.equal(app.path, '/tenant-a/delivery/projects');
    assert.equal(app.depth, 1);
    app.back();
    assert.equal(app.path, '/');

    const editor = browser('/tenant-a/secretary/templates/7/edit');
    editor.back();
    assert.equal(editor.path, '/tenant-a/secretary?section=templates');

    const planning = browser('/tenant-a/delivery/projects/10/planning/menus/5');
    planning.back();
    assert.equal(planning.path, '/tenant-a/delivery/projects/10/planning');

    const viewer = browser('/tenant-a/delivery-viewer/projects/10/products/2');
    viewer.back();
    assert.equal(viewer.path, '/tenant-a/delivery-viewer/projects/10');
    viewer.back();
    assert.equal(viewer.path, '/tenant-a/delivery-viewer');

    const analytical = browser('/tenant-a/accounting/reports/analytical-deliveries');
    analytical.back();
    assert.equal(analytical.path, '/tenant-a/accounting');

    const billingCreate = browser('/tenant-a/accounting/billings/create');
    billingCreate.back();
    assert.equal(billingCreate.path, '/tenant-a/accounting/processes');

    const programReview = browser('/tenant-a/accounting/program-documents/5/review');
    programReview.back();
    assert.equal(programReview.path, '/tenant-a/accounting/program-documents');
    programReview.back();
    assert.equal(programReview.path, '/tenant-a/accounting');

    const serviceCreate = browser('/tenant-a/services-management/orders/create');
    serviceCreate.back();
    assert.equal(serviceCreate.path, '/tenant-a/services-management');

    const providerOrder = browser('/tenant-a/provider/orders/12');
    providerOrder.back();
    assert.equal(providerOrder.path, '/tenant-a/provider/orders');
    providerOrder.back();
    assert.equal(providerOrder.path, '/tenant-a/provider');
});

test('an overlay closes first and external links and files keep their normal behavior', () => {
    const app = browser('/tenant-a/associate/projects/10');
    app.setOverlay(() => true);
    assert.equal(app.back(), true);
    assert.equal(app.path, '/tenant-a/associate/projects/10');
    assert.equal(app.go('https://example.test/tenant-a/delivery'), false);
    assert.equal(app.go('/tenant-a/associate/projects/10/receipts/1/download'), false);
    assert.equal(app.go('/tenant-a/delivery/projects/10/associates/2/receipt'), false);
});

test('a card session returns to the member portal and exits at its root', () => {
    const app = browser('/tenant-a/associate/ledger', true);
    assert.equal(app.back(), true);
    assert.equal(app.path, '/tenant-a/associate');
    app.setOverlay(() => true);
    assert.equal(app.back(), true);
    app.setOverlay(() => false);
    assert.equal(app.back(), false);
    assert.equal(browser('/tenant-a/associate/dashboard', true).back(), false);
});

test('anchors scroll within the page without adding history entries', () => {
    const app = browser('/');
    assert.equal(app.go('/#avisos'), true);
    assert.equal(app.anchors, 1);
    assert.equal(app.depth, 1);
    assert.equal(app.path, '/#avisos');
});


test('Campo keeps the shared overlay stack and one DOT entry point', () => {
    const read = path => fs.readFileSync(join(__dirname,'../..',path),'utf8');
    const layout = read('resources/views/layouts/campo.blade.php');
    assert.doesNotMatch(layout, /@include\('dot.launcher'\)/);
    assert.match(read('resources/views/dot/panel.blade.php'), /@include\('dot.launcher'\)/);
    assert.match(read('resources/views/dot/launcher.blade.php'), /id="dotVoice"/);
    assert.equal(layout.split("@include('dot.panel')").length,2);
    assert.doesNotMatch(layout, /<button[^>]*data-sgc-route-back/);
    assert.ok(read('resources/views/dot/panel.blade.php').includes('<dialog id="dotPanel"'));
    const assistant = read('public/assets/dot/assistant.js');
    assert.ok(assistant.includes('panel.showModal()'));
    assert.ok(assistant.includes("on(panel,'cancel'"));
    assert.doesNotMatch(assistant,/history[.](push|replace)State/);
});

test('navigating across portals preserves back stack and does not jump to another portal ancestor', () => {
    const app = browser('/');
    app.go('/tenant-a/associate');
    assert.equal(app.path, '/tenant-a/associate');
    app.go('/tenant-a/delivery/projects');
    assert.equal(app.path, '/tenant-a/delivery/projects');
    app.back();
    assert.equal(app.path, '/tenant-a/associate');
    app.back();
    assert.equal(app.path, '/');
});
