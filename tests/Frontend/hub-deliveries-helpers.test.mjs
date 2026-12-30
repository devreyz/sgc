import test from 'node:test';
import assert from 'node:assert/strict';

import {
    buildLineChartGeometry,
    isCacheStale,
    shiftMonthKey,
} from '../../resources/js/hub-deliveries-helpers.js';

test('shiftMonthKey steps across year boundaries cleanly without timezone drift', () => {
    assert.equal(shiftMonthKey('2026-12', 1), '2027-01');
    assert.equal(shiftMonthKey('2026-01', -1), '2025-12');
    assert.equal(shiftMonthKey('2026-06', 0), '2026-06');
    assert.equal(shiftMonthKey('invalid', 1), null);
});

test('isCacheStale respects TTL boundaries', () => {
    assert.equal(isCacheStale(0, 20_000, 50_000), true);
    assert.equal(isCacheStale(40_000, 20_000, 59_999), false);
    assert.equal(isCacheStale(40_000, 20_000, 60_000), true);
});

test('buildLineChartGeometry builds smooth SVG line, closed area, and y ticks', () => {
    const empty = buildLineChartGeometry([]);
    assert.equal(empty.points.length, 0);
    assert.equal(empty.linePath, '');
    assert.equal(empty.areaPath, '');

    const single = buildLineChartGeometry([{ label: 'Dez', count: 5, quantity: 12 }]);
    assert.equal(single.points.length, 1);
    assert.match(single.linePath, /^M /);
    assert.match(single.areaPath, /Z$/);

    const series = buildLineChartGeometry([
        { label: 'Out', count: 2, quantity: 10 },
        { label: 'Nov', count: 6, quantity: 35 },
        { label: 'Dez', count: 4, quantity: 20 },
    ]);
    assert.equal(series.points.length, 3);
    assert.equal(series.maxVal, 6);
    assert.equal(series.yTicks.length, 3);
    assert.ok(series.points[1].y < series.points[0].y);
    assert.ok(series.points[1].y < series.points[2].y);
    assert.match(series.linePath, / C /);
    assert.match(series.areaPath, /Z$/);
});
