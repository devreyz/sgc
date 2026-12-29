const {readFileSync} = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');

const script = readFileSync(path.join(__dirname, '../../public/sw.js'), 'utf8');

test('losing the network opens the cached order without relaunching the app', async () => {
    const source = readFileSync(path.join(__dirname, '../../public/assets/sgc-loading-overlay.js'), 'utf8');
    const start = source.indexOf('let offlineCheck');
    const end = source.indexOf('    /*', start);
    const redirects = [];
    const listeners = {};
    const control = {};
    const overlay = {querySelector: () => control};
    const classList = {toggle() {}};
    const update = vm.runInNewContext(source.slice(start, end).replace('import(script.src)', 'loadModule()') + '\nupdateConnectionState', {
        URL, navigator: {onLine: false, serviceWorker: {controller: true}},
        window: {caches: {match: async () => ({})}},
        location: {origin: 'https://sgc.test', pathname: '/coop/provider/orders/19', replace: url => redirects.push(url)},
        document: {
            addEventListener: (event, listener) => {listeners[event] = listener;},
            querySelector: () => ({src: '/assets/provider-offline-store.js'}),
            documentElement: {classList}, body: {classList},
        },
        ensureOfflineOverlay: () => overlay, resetLoading() {},
        loadModule: async () => ({getBundle: async () => ({tenant: 'coop'})}),
    });
    await update();
    assert.deepEqual(redirects, ['https://sgc.test/provider-offline.html?tenant=coop#os/19']);
    listeners.input({isTrusted: true, target: {form: {}, name: 'measure', type: 'text'}});
    await update();
    assert.equal(redirects.length, 1);
    assert.equal(control.hidden, false);
});

function setup() {
    const events = {};
    const cacheContents = new Map();
    const source = new Map();
    let now = 1;
    let fail = false;
    function cache(name) {
        if (!cacheContents.has(name)) cacheContents.set(name, new Map());
        const contents = cacheContents.get(name);
        return {
            match: async request => contents.get(request.url || request),
            add: async request => contents.set(request.url, source.get(request.url)),
            addAll: async requests => {
                if (fail) throw Error('Offline');
                const values = requests.map(request => {
                    if (!source.has(request.url)) throw Error('Incomplete release');
                    return [request.url, source.get(request.url)];
                });
                for (const [url, response] of values) contents.set(url, response);
            },
            put: async (request, response) => contents.set(request.url || request, response),
            keys: async () => [...contents.keys()],
            delete: async key => contents.delete(key),
        };
    }
    vm.runInNewContext(script, {
        URL, URLSearchParams, Request: class { constructor(url, options) { this.url = url; this.options = options; } },
        Date: {now: () => now}, Response: class {
            constructor(value) { this.text = async () => value; }
            static error() { return {status: 0}; }
            static redirect(location) { return {status: 302, location}; }
        },
        self: {
            location: {origin: 'https://sgc.test'},
            addEventListener: (event, handler) => events[event] = handler,
            skipWaiting() {}, clients: {claim() {}},
        },
        caches: {
            open: async name => cache(name), keys: async () => [...cacheContents.keys()],
            delete: async name => cacheContents.delete(name),
        },
        fetch: async (request, options) => {
            assert.equal(options.cache, 'no-cache');
            if (fail) throw Error('Offline');
            const url = new URL(request.url);
            return source.get(url.href) || source.get(url.pathname) || {status: 404};
        },
    });
    function run(event, data = {}) {
        let response;
        const pending = [];
        events[event]({...data, waitUntil: promise => pending.push(promise), respondWith: promise => response = promise});
        return {response, pending: Promise.all(pending)};
    }
    function fetchPath(url, mode = 'cors', method = 'GET') {
        return run('fetch', {request: {url: new URL(url, 'https://sgc.test').href, mode, method}});
    }
    function onlineFile(url, release) {
        const response = {release, status: 200, ok: true, type: url.startsWith('https://') ? 'cors' : 'basic', headers: {get: () => ''}};
        response.clone = () => response;
        source.set(url, response);
    }
    function release(version) {
        for (const url of ['/provider-offline.html', '/assets/provider-offline.css', '/assets/provider-offline.js',
            '/assets/provider-offline-store.js', '/assets/provider-offline-document.js', '/assets/icons/campo-dark-192.png', '/offline']) onlineFile(url, version);
    }
    return {run, fetchPath, onlineFile, release, source, cacheContents,
        network: online => { fail = !online; }, advanceTime: (elapsed = 600001) => { now += elapsed; }};
}

test('public files are revalidated online and cached as a fallback only', async () => {
    const sw = setup();
    const url = '/assets/logo.png';
    sw.onlineFile(url, 'old');
    assert.equal((await sw.fetchPath(url).response).release, 'old');
    sw.onlineFile(url, 'new');
    assert.equal((await sw.fetchPath(url).response).release, 'new');
    sw.network(false);
    assert.equal((await sw.fetchPath(url).response).release, 'new');
    assert.equal(sw.fetchPath('/organization/private/logo.png').response, undefined);
    assert.equal(sw.fetchPath('/organization/provider/offline/data').response, undefined);
    assert.equal(sw.fetchPath('/organization/provider/offline/sync', 'cors', 'POST').response, undefined);
});

test('a partial update leaves the previous offline package usable', async () => {
    const sw = setup();
    sw.release('old');
    await sw.run('install').pending;
    sw.advanceTime();
    sw.release('new');
    sw.source.delete('/assets/provider-offline-document.js');
    await sw.run('message', {data: {type: 'SGC_REFRESH_OFFLINE_SHELL'}}).pending;
    sw.network(false);
    assert.equal((await sw.fetchPath('/sgc/provider/orders/1', 'navigate').response).location, 'https://sgc.test/provider-offline.html?tenant=sgc&os=1');
    assert.equal((await sw.fetchPath('/assets/provider-offline-store.js').response).release, 'old');
    sw.network(true);
    sw.release('new');
    await sw.run('message', {data: {type: 'SGC_REFRESH_OFFLINE_SHELL'}}).pending;
    sw.network(false);
    assert.equal((await sw.fetchPath('/provider-offline.html').response).release, 'new');
    assert.equal((await sw.fetchPath('/assets/provider-offline-store.js').response).release, 'new');
});

test('activation replaces legacy caches and preserves unrelated caches', async () => {
    const sw = setup();
    sw.cacheContents.set('sgc-provider-shell-1-old', new Map());
    sw.cacheContents.set('sgc-outbox', new Map());
    await sw.run('activate').pending;
    assert.ok(!sw.cacheContents.has('sgc-provider-shell-1-old'));
    assert.ok(sw.cacheContents.has('sgc-outbox'));
});

test('a permission denial from the server takes precedence over the offline page', async () => {
    const sw = setup();
    sw.release('previous');
    await sw.run('install').pending;
    const url = '/sgc/provider/dashboard';
    sw.source.set(url, {status: 403});
    assert.equal((await sw.fetchPath(url, 'navigate').response).status, 403);
});

test('the provider create route opens the offline order form for the same organization', async () => {
    const sw = setup();
    sw.release('current');
    await sw.run('install').pending;
    const url = '/minha-coop/provider/orders/create';
    sw.onlineFile(url, 'online-form');
    assert.equal((await sw.fetchPath(url, 'navigate').response).release, 'online-form');
    sw.network(false);
    const offline = await sw.fetchPath(url, 'navigate').response;
    assert.equal(offline.location, 'https://sgc.test/provider-offline.html?tenant=minha-coop&new=1');
});

test('the provider offline link stays in the requested organization', async () => {
    const sw = setup();
    sw.release('current');
    await sw.run('install').pending;
    sw.network(false);
    assert.equal((await sw.fetchPath('/coop/provider/dashboard', 'navigate').response).location, 'https://sgc.test/provider-offline.html?tenant=coop');
    assert.equal(sw.fetchPath('/coop/provider/financial', 'navigate').response, undefined);
});

test('third-party icons are refreshed daily and unrelated CDN assets are ignored', async () => {
    const sw = setup();
    const icons = 'https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css';
    sw.onlineFile(icons, 'first day');
    assert.equal((await sw.fetchPath(icons).response).release, 'first day');
    sw.onlineFile(icons, 'second day');
    assert.equal((await sw.fetchPath(icons).response).release, 'first day');
    sw.advanceTime(86400000);
    assert.equal((await sw.fetchPath(icons).response).release, 'second day');
    assert.equal(sw.cacheContents.has('sgc-static-day-0'), false);
    assert.equal(sw.fetchPath('https://cdn.jsdelivr.net/npm/other/style.css').response, undefined);
});

test('an expired offline shell is removed when the app is opened', async () => {
    const sw = setup();
    sw.release('previous');
    await sw.run('install').pending;
    sw.advanceTime(8 * 86400000);
    sw.network(false);
    assert.equal((await sw.fetchPath('/provider-offline.html').response).status, 0);
    assert.ok(!sw.cacheContents.get('sgc-provider-shell-7')?.has('/provider-offline.html'));
});

test('offline identity requires the same account, sign-in epoch and expiry', () => {
    const source = readFileSync(path.join(__dirname, '../../public/assets/provider-offline-store.js'), 'utf8');
    const values = new Map();
    const hasAccess = vm.runInNewContext(source.slice(source.indexOf('function account()'), source.indexOf('function notify()'))
        .replace('export function', 'function') + '\nhasOfflineAccess', {
        localStorage: {getItem: key => values.get(key)}, accountKey: 'account', signedOutKey: 'signed-out',
    });
    const bundle = {user: '12', accountEpoch: 'initial', expiresAt: new Date(Date.now() + 60000).toISOString()};
    values.set('account', JSON.stringify({user: '12', epoch: 'initial'}));
    assert.equal(hasAccess(bundle), true);
    assert.equal(hasAccess({...bundle, expiresAt: new Date(0).toISOString()}), false);
    values.set('signed-out', '1');
    assert.equal(hasAccess(bundle), false);
    values.delete('signed-out');
    values.set('account', JSON.stringify({user: '12', epoch: 'new-login'}));
    assert.equal(hasAccess(bundle), false);
    values.set('account', JSON.stringify({user: '13', epoch: 'initial'}));
    assert.equal(hasAccess(bundle), false);
});

test('the cached fieldwork window excludes older, distant and completed orders', () => {
    const source = readFileSync(path.join(__dirname, '../../public/assets/provider-offline-store.js'), 'utf8');
    const start = source.indexOf('function fieldworkBundle(');
    const end = source.indexOf('function account()', start);
    const filter = vm.runInNewContext('(' + source.slice(start, end).trim() + ')');
    const order = (id, scheduled, state = 'scheduled', execution = 'draft') => ({id, scheduled, state, execution});
    const bundle = {orders: [
        order(1, '2026-10-23'), order(2, '2026-10-24'),
        {...order(3, '2026-10-01', 'in_progress', 'in_progress'), executionDate: '2026-10-25'},
        order(4, '2026-11-30'), order(5, '2026-12-01'), order(6, '2026-11-02', 'validated', 'validated'),
        order(7, null), order(8, '2026-11-01', 'scheduled', 'submitted'),
    ]};
    const filtered = filter(bundle, new Date('2026-11-01T00:30:00Z'));
    assert.equal(filtered.window.from, '2026-10-24');
    assert.equal(filtered.window.to, '2026-11-30');
    assert.equal(filtered.orders.map(item => item.id).join(','), '2,3,4');
});

test('fieldworkBundle preserves members and defaults missing members to an empty array', () => {
    const source = readFileSync(path.join(__dirname, '../../public/assets/provider-offline-store.js'), 'utf8');
    const start = source.indexOf('function fieldworkBundle(');
    const end = source.indexOf('function account()', start);
    const filter = vm.runInNewContext('(' + source.slice(start, end).trim() + ')');

    const withMembers = filter({
        members: [{id: 1, name: 'Zé · José Silva', beneficiary: 'José Silva', whatsapp: '38999990001'}],
        orders: [],
    }, new Date('2026-11-01T00:30:00Z'));
    assert.deepEqual(withMembers.members, [{id: 1, name: 'Zé · José Silva', beneficiary: 'José Silva', whatsapp: '38999990001'}]);

    const withoutMembers = filter({orders: []}, new Date('2026-11-01T00:30:00Z'));
    assert.deepEqual([...withoutMembers.members], []);
});

test('refreshBundle requires membersVersion 2 before serving a cached bundle', () => {
    const source = readFileSync(path.join(__dirname, '../../public/assets/provider-offline-store.js'), 'utf8');
    assert.match(source, /const MEMBERS_VERSION = 2;/);
    assert.match(source, /cached\.membersVersion === MEMBERS_VERSION && Array\.isArray\(cached\.members\)/);
});

