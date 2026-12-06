import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/js/campodot-scanner.js', import.meta.url), 'utf8');
const origin = 'https://sgc.test';
const qr = origin + '/c/' + 's'.repeat(43);

async function scannerFor(mode) {
    let clock = 6000;
    let nextFrame;
    let side;
    let destination;
    let submitted;
    let trackStopped = false;
    const nodes = new Map();
    const rect = { left: 0, top: 0, right: 640, bottom: 480, width: 640, height: 480 };
    const canvas = () => ({ getContext: () => ({ drawImage() {} }) });
    const node = id => {
        if (!nodes.has(id)) nodes.set(id, {
            textContent: '', dataset: {}, setAttribute() {}, getBoundingClientRect: () => rect,
        });
        return nodes.get(id);
    };
    node('cdScanner').dataset = { mode, access: origin + '/member-access', compact: origin + '/c/' + 'A'.repeat(43) };
    node('progress').children = Array.from({ length: 4 }, () => ({ classList: { toggle() {} } }));
    node('cdLogin').requestSubmit = () => { submitted = node('cdCode').value; };
    Object.assign(node('video'), {
        readyState: 2, videoWidth: 640, videoHeight: 480, play: async () => {},
        requestVideoFrameCallback(callback) { nextFrame = callback; return 1; },
        cancelVideoFrameCallback() { nextFrame = null; },
    });
    const track = {
        getSettings: () => ({}),
        stop() { trackStopped = true; },
    };
    const document = { getElementById: node, createElement: canvas, addEventListener() {}, hidden: false };
    const navigator = { mediaDevices: {
        getUserMedia: async () => ({ getTracks: () => [track], getVideoTracks: () => [track] }),
        enumerateDevices: async () => [],
    } };
    class BarcodeDetector {
        async detect() { return side === 'qr' ? [{ rawValue: qr }] : []; }
    }
    const location = { origin, href: origin + '/member-access', replace: url => { destination = url; } };
    vm.runInNewContext(source, {
        document, window: { BarcodeDetector, addEventListener() {} }, location, navigator, BarcodeDetector, URL,
        performance: { now: () => clock },
        CampoDotDecoder: { decode: () => side === 'dots' ? { ok: true, code: 'A7K4' } : { ok: false, points: 0 } },
    });
    node('camera').onclick();
    await new Promise(setImmediate);

    return {
        async frame(value, elapsed = 450) {
            clock += elapsed;
            side = value;
            await nextFrame(clock, { mediaTime: clock / 1000 });
        },
        get title() { return node('statusTitle').textContent; },
        get destination() { return destination; },
        get submitted() { return submitted; },
        get trackStopped() { return trackStopped; },
    };
}

test('QR step asks for the back when the front is shown, then opens the front step after a QR', async () => {
    const scanner = await scannerFor('qr');
    await scanner.frame('dots');
    assert.equal(scanner.title, 'Mostre o verso com o QR Code');
    await scanner.frame('dots');
    assert.equal(scanner.title, 'Vire para o verso');
    assert.equal(scanner.destination, undefined);
    await scanner.frame(null, 2100);
    assert.equal(scanner.title, 'Vire para o verso');
    await scanner.frame('qr');
    assert.equal(scanner.destination, qr + '?scan=1');
    assert.equal(scanner.trackStopped, true);
});

test('front step asks for the dots when a QR is shown and requires two optical reads to submit', async () => {
    const scanner = await scannerFor('optical');
    await scanner.frame('qr');
    await scanner.frame('qr');
    assert.equal(scanner.title, 'Vire para a frente');
    assert.equal(scanner.destination, undefined);
    await scanner.frame(null, 2100);
    assert.equal(scanner.title, 'Vire para a frente');
    await scanner.frame('dots');
    assert.equal(scanner.submitted, undefined);
    await scanner.frame('dots');
    assert.equal(scanner.submitted, 'A7K4');
    assert.equal(scanner.trackStopped, true);
});
