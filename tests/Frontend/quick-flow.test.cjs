const test = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const context = {module:{exports:{}}};
runInNewContext(readFileSync('public/assets/quick-flow.js','utf8'), context);
const {period, priceUnits, matches} = context.module.exports;

test('an inclusive week crosses calendar boundaries', () => {
    assert.deepEqual([...period('2027-01-02','week')], ['2026-12-27','2027-01-02']);
    assert.deepEqual([...period('2028-03-03','week')], ['2028-02-26','2028-03-03']);
});
test('month to date and clearing both fields', () => {
    assert.deepEqual([...period('2026-12-21','month')], ['2026-12-01','2026-12-21']);
    assert.deepEqual([...period('2026-12-21','clear')], ['', '']);
});
test('search ignores accents and word order but requires every word', () => {
    assert.equal(matches('Feijão verde · kg','KG feijao'),true);
    assert.equal(matches('Feijão verde · kg','feijao saco'),false);
});
test('price comparison preserves four decimals without rounding invalid input', () => {
    assert.equal(priceUnits('10,0000') - priceUnits('9.9999'),1n);
    for (const input of ['', '4,00001', '1,2.3', '1e5']) assert.equal(priceUnits(input), null);
});
