const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = name => fs.readFileSync(path.resolve(__dirname, '../../resources/views/delivery/'+name+'.blade.php'), 'utf8');
const script = read('partials/group-distribution-script');

function planner(priority, qty, balances = [10,20,30]) {
    const nodes = {};
    const get = id => nodes[id] ??= {value:'', style:{}};
    get('gd-product').value = '1';
    get('gd-customer').value = '2';
    get('gd-qty').value = qty;
    const source = script.slice(script.indexOf('const dialog'), script.indexOf('function showPreview'));
    const api = new Function('$','S','ALL_CUSTOMERS',source +
        'return {state,buildPlan,updateReadyState};')(get,{project:{id:3}},[{id:2,name:'Escola'}]);
    api.state.priority = priority;
    api.state.customerIds = [2];
    api.state.deliveries = balances.map((value,i) => ({
        associateId:i+1,id:i+10,productId:1,productUnit:'kg',date:'2026-12-0'+(3-i),
        balanceUnits:Math.round(value*10000)
    }));
    api.updateReadyState();
    return {plan:api.buildPlan(),disabled:get('gd-send').disabled,note:get('gd-note').textContent};
}

test('priorities consume available balances in click order and use the oldest remaining source', () => {
    const {plan,disabled,note} = planner([2,1],'35,1234');
    assert.equal(disabled,false);
    assert.match(note,/5,1234 kg/);
    assert.deepEqual(plan.allocations.map(row=>[row.associate_id,row.quantity]),[[2,'20'],[1,'10'],[3,'5.1234']]);
    assert.equal(planner([], '1').plan.allocations[0].associate_id,3);
});

test('a tiny remainder is rebalanced without exceeding either delivery', () => {
    const {plan} = planner([1],'10,0005');
    assert.deepEqual(plan.allocations.map(row=>row.quantity),['9.9995','0.001']);
    assert.equal(plan.quantity,'10.0005');
});

test('excess, ambiguous or sub-minimum quantities cannot be confirmed', () => {
    for (const value of ['61','0,0001','1.23,4','1e1','1,23456']) {
        const result = planner([],value);
        assert.equal(result.disabled,true);
        assert.equal(result.plan,null);
    }
});

test('Enter submits once in the quantity input, or adds to an active draft', () => {
    const source = read('register').match(/function bindQtyInput\(\) \{[^]+?\n\}/)[0];
    let handler, sent = 0, added = 0;
    const get = () => ({addEventListener(type,fn){if(type==='keydown') handler=fn;},click(){added++;}});
    const bind = new Function('$','S','checkFormReady','hasOpenModal','submitEntry','batch',source+';bindQtyInput()');
    const event = {key:'Enter',preventDefault(){},stopPropagation(){}};
    for (const batch of [null,{}]) {
        bind(get,{},()=>{},()=>false,()=>sent++,batch);
        handler(event);
        handler({...event,repeat:true});
        handler({...event,isComposing:true});
    }
    assert.deepEqual([sent,added],[1,1]);
});
