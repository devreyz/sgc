const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function fixture() {
    const nodes = new Map();
    const requests = [];
    let activate;
    class Element extends EventTarget {
        dataset = {};
        style = {setProperty() {}};
        value = '';
        isConnected = true;
        attributes = new Set();
        setAttribute(name) { this.attributes.add(name); }
        hasAttribute(name) { return this.attributes.has(name); }
        removeAttribute(name) { this.attributes.delete(name); }
        toggleAttribute(name, value) { value ? this.setAttribute(name) : this.removeAttribute(name); }
        append() {}
        replaceChildren() {}
        querySelector(selector) { return get(selector); }
        showModal() { this.open = true; }
        close() { this.open = false; setImmediate(() => this.dispatchEvent(new Event('close'))); }
    }
    function get(id) {
        if (!nodes.has(id)) nodes.set(id, new Element());
        return nodes.get(id);
    }
    const panel = get('dotPanel');
    panel.dataset.context = JSON.stringify({endpoint:'/demo/dot',today:'2026-12-17'});
    const document = Object.assign(new Element(), {
        documentElement:new Element(), getElementById:get, createElement:()=>new Element(),
        querySelectorAll:()=>[], querySelector:selector=>selector.startsWith('meta')?{content:'csrf'}:null,
    });
    const window = Object.assign(new Element(), {matchMedia:()=>({matches:true})});
    const source = fs.readFileSync('public/assets/dot/assistant.js','utf8').replace(/^import .*$/gm,'');
    vm.runInNewContext(source, {
        document, window, navigator:{onLine:true}, innerHeight:780, AbortController,
        CustomEvent:class extends Event {}, clearTimeout, setTimeout:(fn,ms)=>setTimeout(fn,ms).unref(),
        createLumeAvatar:()=>new Element(), setLumePhase(){}, pauseLume(){},
        mountLumePosition({onActivate}) { activate=onActivate; return {enable(){}}; },
        async fetch(url, options) {
            const {mode,command} = JSON.parse(options.body);
            requests.push(mode);
            const data = mode==='open' ? {message:'Como posso ajudar?'} :
                command==='registrar' ? {type:'preview',token:'test',message:'Confirme a entrega.'} :
                {type:'result',message:'Entregas de hoje',stats:[{label:'Total',value:'25 kg'}]};
            return {ok:true,json:async()=>data};
        },
    });
    return {get, requests, panel, activate, document, submit(text) {
        get('dotCommand').value=text;
        get('dotComposer').dispatchEvent(new Event('submit'));
    }};
}

const tick = () => new Promise(resolve=>setImmediate(resolve));
test('simple answers show totals in the bubble and reopen without another request', async()=>{
    const f=fixture();
    f.activate(); await tick();
    f.submit('entregas'); await tick(); await tick();
    assert.equal(f.panel.open,false);
    assert.equal(f.get('dotStatus').textContent,'Entregas de hoje · Total 25 kg');
    f.activate(); await tick();
    assert.equal(f.panel.open,true);
    assert.equal(f.get('dotMessage').textContent,'Entregas de hoje');
    assert.deepEqual(f.requests,['open','ask']);
});

test('preview stays expanded until minimized and hiding the page clears the bubble',async()=>{
    const f=fixture();
    f.activate(); await tick();
    f.submit('registrar'); await tick();
    assert.equal(f.panel.open,true);
    f.panel.close(); await tick();
    assert.equal(f.get('dotStatus').textContent,'Confirme a entrega.');
    f.document.hidden=true;
    f.document.dispatchEvent(new Event('visibilitychange'));
    assert.equal(f.get('dotStage').hasAttribute('data-reply'),false);
});
