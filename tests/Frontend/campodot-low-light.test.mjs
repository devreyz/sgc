import assert from 'node:assert/strict';
import test from 'node:test';
import '../../public/js/campodot-core.js';

const { decode, encode } = globalThis.CampoDotDecoder;
const code = 'A7K4';
const size = 172;
const pixelsPerMillimeter = 6;
const printedCoordinate = value => size - value * pixelsPerMillimeter;

function renderedMarker(palette, lightMap, includeDots = true) {
    const pixels = new Uint8ClampedArray(size * size * 4);
    const dots = [];
    const bits = encode(code);
    let slot = 0;

    for (const [radius, count] of [[8, 4], [13, 6], [18, 8], [23, 10]]) {
        for (let index = 0; index < count; index++) {
            const angle = (index + .5) * Math.PI / (2 * count);
            dots.push([radius * Math.cos(angle), radius * Math.sin(angle), bits[slot++] ? .83 : .47, palette.dots]);
        }
    }
    for (const [x, y] of [[2.5, 2.5], [26, 2.5], [2.5, 26], [19, 19]]) {
        dots.push([x, y, 1.15, palette.anchors]);
    }

    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const dot = includeDots && dots.find(([u, v, radius]) =>
                Math.hypot(x - printedCoordinate(u), y - printedCoordinate(v)) <= radius * pixelsPerMillimeter);
            const rgb = lightMap(dot ? dot[3] : [255, 254, 250], x, y);
            pixels.set([...rgb, 255], (y * size + x) * 4);
        }
    }
    return { width: size, height: size, getContext: () => ({ getImageData: () => ({ data: pixels }) }) };
}

const existing = { dots: [124, 156, 34], anchors: [95, 128, 25] };
const current = { dots: [108, 139, 36], anchors: existing.anchors };

test('reads both printed palettes under dim monochrome light and uneven green light', () => {
    const grayscale = ([red, green, blue], x, y) =>
        Array(3).fill((red * .21 + green * .72 + blue * .07) * .29 + ((x * 19 + y * 13) % 5));
    const shadow = (rgb, x) => rgb.map(value => value * (x < 90 ? .24 : .55) + 3);

    for (const palette of [existing, current]) {
        for (const lightMap of [grayscale, shadow]) {
            assert.equal(decode(renderedMarker(palette, lightMap)).code, code);
        }
    }
});

test('rejects an empty marker in low light', () => {
    const result = decode(renderedMarker(current, rgb => rgb.map(value => value * .22), false));
    assert.equal(result.ok, false);
    assert.equal(result.lowLight, true);
});
