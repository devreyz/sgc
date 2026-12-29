const {readFileSync} = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const assert = require('node:assert/strict');
const {randomUUID} = require('node:crypto');
const vm = require('node:vm');

const script = readFileSync(path.join(__dirname, '../../public/assets/provider-offline.js'), 'utf8');
const saveFunction = script.slice(script.indexOf('async function save(action)'), script.indexOf('let redrawVersion'));

test('the order wizard keeps one panel visible and validates it before advancing', () => {
    const controls = new Map();
    const summary = {};
    const actions = {};
    let valid = false;
    const panels = ['Serviço', 'Agendamento', 'Revisão'].map(title => ({
        dataset: {orderStep: title},
        querySelector: () => ({focus() {}}),
        querySelectorAll: () => [{reportValidity: () => valid}],
    }));
    const functions = script.slice(script.indexOf('function showOrderStep('), script.indexOf('function collectOrderSteps('));
    const result = vm.runInNewContext(functions + '\n({showOrderStep, advanceOrderStep})', {
        orderStep: 0, orderSteps: panels, actions,
        get: id => controls.get(id) || controls.set(id, {scrollIntoView() {}}).get(id),
        currentOrder: () => ({service: 'Trator', beneficiary: 'Maria', scheduled: '2026-11-24T08:30'}),
        form: {querySelector: () => summary}, displayDate: () => '24/11/2026', preview() {},
    });
    result.showOrderStep(0);
    result.advanceOrderStep();
    assert.deepEqual(panels.map(panel => panel.hidden), [false, true, true]);
    assert.equal(actions.hidden, true);
    valid = true;
    result.advanceOrderStep();
    result.advanceOrderStep();
    assert.deepEqual(panels.map(panel => panel.hidden), [true, true, false]);
    assert.equal(actions.hidden, false);
    assert.match(summary.textContent, /24\/11\/2026 às 08:30/);
});

function setup(extra = []) {
    const rows = [];
    const message = {};
    const fields = new Map([
        ['service_version_id', '7'], ['beneficiary_name', 'Maria'],
        ['scheduled_at', '2026-11-24T08:30'], ['order:local', 'Comunidade'], ...extra,
    ]);
    const scope = '9:1:5';
    const active = {order: null, row: null, scope};
    const context = {
        active, bundle: {scope}, saving: false, message, crypto: {randomUUID},
        hasOfflineAccess: () => true, form: {reportValidity: () => true},
        currentOrder: () => ({service: 'Trator', beneficiary: 'Maria', catalog: {}}),
        values: () => Object.fromEntries([...fields].filter(([key]) => key.startsWith('value:')).map(([key, value]) => [key.slice(6),value])),
        FormData: class { get(key) { return fields.get(key); } has(key) { return fields.has(key); } [Symbol.iterator]() { return fields[Symbol.iterator](); } },
        File: class {}, navigator: {onLine: false},
        synchronize() { assert.fail('Must not sync while offline'); },
        async guardedUpdate(row) { rows.push(row); return true; },
        async redraw() {},
        history: {replaceState() {}},
    };
    const save = vm.runInNewContext('(' + saveFunction + ')',context);
    return {save, rows, message};
}

test('a new order is stored offline once even when the button is tapped twice', async () => {
    const {save, rows, message} = setup();
    await Promise.all([save('schedule'),save('schedule')]);
    assert.equal(rows.length,1);
    assert.equal(rows[0].scope,'9:1:5');
    assert.equal(rows[0].payload.action,'schedule');
    assert.equal(rows[0].payload.order_id,undefined);
    assert.equal(rows[0].payload.creation.service_version_id,'7');
    assert.equal(rows[0].payload.creation.beneficiary_name,'Maria');
    assert.equal(rows[0].payload.creation.order_data.local,'Comunidade');
    assert.match(message.textContent,/Ordem salva neste aparelho/);
});

test('creating an offline order keeps execution readings for synchronization', async () => {
    const {save, rows} = setup([['value:hours','3.5']]);
    await save('schedule');
    assert.equal(rows[0].payload.action,'draft');
    assert.equal(rows[0].payload.values.hours,'3.5');
});

test('an offline order created by an operator retains its assigned provider', async () => {
    const {save, rows} = setup([['service_provider_id','12']]);
    await save('schedule');
    assert.equal(rows[0].payload.creation.service_provider_id, '12');
    assert.equal(rows[0].scope, '9:1:5');
});

test('member selection autofills beneficiary and whatsapp without overwriting manual input', () => {
    const bindSource = script.slice(script.indexOf('function bindMemberSelection('), script.indexOf('function openOrder('));
    const bindMemberSelection = vm.runInNewContext('(' + bindSource.trim() + ')');
    const makeInput = (value = '') => ({value, listeners: {}, addEventListener(type, fn) { this.listeners[type] = fn; }});
    const member = makeInput('');
    const beneficiary = makeInput('');
    const whatsapp = makeInput('');
    let changes = 0;
    const members = [
        {id: 1, name: 'Zé · José Silva', beneficiary: 'José Silva', whatsapp: '38999990001'},
        {id: 2, name: 'Maria Souza', beneficiary: 'Maria Souza', whatsapp: null},
        {id: 3, name: 'Ana Lima', beneficiary: 'Ana Lima', whatsapp: '38999990003'},
    ];
    bindMemberSelection(member, beneficiary, whatsapp, members, () => { changes += 1; });

    member.value = '1';
    member.listeners.change();
    assert.equal(beneficiary.value, 'José Silva');
    assert.equal(whatsapp.value, '38999990001');
    assert.equal(changes, 1);

    // Switching to member without WhatsApp clears the previous auto-filled number
    member.value = '2';
    member.listeners.change();
    assert.equal(beneficiary.value, 'Maria Souza');
    assert.equal(whatsapp.value, '');
    assert.equal(changes, 2);

    // Manual WhatsApp must not be overwritten when switching members
    whatsapp.value = '38988887777';
    member.value = '3';
    member.listeners.change();
    assert.equal(beneficiary.value, 'Ana Lima');
    assert.equal(whatsapp.value, '38988887777');
    assert.equal(changes, 3);
});

