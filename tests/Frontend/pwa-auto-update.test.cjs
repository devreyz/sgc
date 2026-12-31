const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

async function loadUpdater() {
    const fileUrl = pathToFileURL(path.join(__dirname, '../../resources/js/pwa-auto-update.js')).href;
    return import(fileUrl);
}

test('hasNewBuild detects real build changes and ignores empty values', async () => {
    const { hasNewBuild } = await loadUpdater();
    assert.equal(hasNewBuild('2026.09.19.aaa.bbb', '2026.09.19.ccc.bbb'), true);
    assert.equal(hasNewBuild('2026.09.19.aaa.bbb', '2026.09.19.aaa.bbb'), false);
    assert.equal(hasNewBuild('', '2026.09.19.ccc.bbb'), false);
    assert.equal(hasNewBuild('2026.09.19.aaa.bbb', ''), false);
});

test('shouldCheckNow respects online state, visibility, and throttling interval', async () => {
    const { shouldCheckNow } = await loadUpdater();
    assert.equal(shouldCheckNow({ online: false, hidden: false, lastCheckedAt: 0, now: 100000 }), false);
    assert.equal(shouldCheckNow({ online: true, hidden: true, lastCheckedAt: 0, now: 100000 }), false);
    assert.equal(shouldCheckNow({ online: true, hidden: false, lastCheckedAt: 0, now: 100000 }), true);
    assert.equal(shouldCheckNow({ online: true, hidden: false, lastCheckedAt: 90000, now: 100000, minIntervalMs: 45000 }), false);
    assert.equal(shouldCheckNow({ online: true, hidden: false, lastCheckedAt: 40000, now: 100000, minIntervalMs: 45000 }), true);
});

test('isLoopGuarded prevents repeated auto reloads for the same build inside cooldown', async () => {
    const { isLoopGuarded } = await loadUpdater();
    const record = { build: '2026.09.19.new.sw1', at: 100000 };
    assert.equal(isLoopGuarded(record, '2026.09.19.new.sw1', 120000, 60000), true);
    assert.equal(isLoopGuarded(record, '2026.09.19.new.sw1', 170000, 60000), false);
    assert.equal(isLoopGuarded(record, '2026.09.19.other.sw2', 120000, 60000), false);
    assert.equal(isLoopGuarded(null, '2026.09.19.new.sw1', 120000, 60000), false);
});

test('buildCacheBustUrl sets sanitized _app_v param while preserving existing query and hash', async () => {
    const { buildCacheBustUrl } = await loadUpdater();
    const result = buildCacheBustUrl('https://sgc.test/coop/services?page=2#top', '2026.09.19.abc/123');
    const url = new URL(result);
    assert.equal(url.searchParams.get('page'), '2');
    assert.equal(url.searchParams.get('_app_v'), '2026.09.19.abc123');
    assert.equal(url.hash, '#top');
});

test('isAuthFlowPath identifies authentication and identity confirmation paths', async () => {
    const { isAuthFlowPath } = await loadUpdater();
    assert.equal(isAuthFlowPath('/identity/confirm'), true);
    assert.equal(isAuthFlowPath('/identity/status'), true);
    assert.equal(isAuthFlowPath('/login'), true);
    assert.equal(isAuthFlowPath('/auth/google'), true);
    assert.equal(isAuthFlowPath('/acesso/verificar'), true);
    assert.equal(isAuthFlowPath('/app'), false);
    assert.equal(isAuthFlowPath('/coop/dashboard'), false);
});
