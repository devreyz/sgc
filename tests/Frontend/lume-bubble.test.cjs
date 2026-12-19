const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function fixture(status=200, storage=new Map()) {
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
        contains() { return false; }
        replaceChildren() {}
        querySelector(selector) { return get(selector); }
        show() { this.open = true; this.modal = false; }
        showModal() { this.open = true; this.modal = true; }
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
        querySelectorAll:selector=>selector.startsWith('body >')?[get('main')]:[], querySelector:selector=>selector.startsWith('meta')?{content:'csrf'}:null,
    });
    const window = Object.assign(new Element(), {matchMedia:()=>({matches:true}),
        location:{href:'https://example.test/',origin:'https://example.test',assign:url=>requests.push(url)},
        SpeechRecognition:class {
            start(){window.engine=this}
            abort(){}
        }});
    const timers=[];
    const source = fs.readFileSync('public/assets/dot/assistant.js','utf8').replace(/^import .*$/gm,'');
    const speech=fs.readFileSync('public/assets/dot/speech.js','utf8').replace('export class','class');
    vm.runInNewContext(speech+'\n'+source, {
        document, window, navigator:{onLine:true}, innerHeight:780, AbortController, URL,
        localStorage:{getItem:key=>storage.get(key),setItem:(key,value)=>storage.set(key,value)},
        CustomEvent:class extends Event {}, clearTimeout, setTimeout:(fn,ms)=>{
            timers.push({fn,ms});
            return setTimeout(fn,ms).unref();
        },
        createLumeAvatar:()=>new Element(), setLumePhase(){}, pauseLume(){},
        mountLumePosition({onActivate}) { activate=onActivate; return {enable(){}}; },
        async fetch(url, options) {
            const {mode,command} = JSON.parse(options.body);
            requests.push(mode);
            if(status!==200)return {ok:false,status};
            const data = mode==='open' ? {message:'Como posso ajudar?',links:[{label:'Produtos e preços',url:'/demo/products'}]} :
                command==='lista' ? {type:'result',message:'Entregas',items:[{text:'Lote A'},{text:'Lote B'}]} :
                command==='excluir' ? {type:'preview',message:'Excluir?',token:'test',challengeUrl:'/confirmation'} :
                command==='registrar' ? {type:'preview',token:'test',message:'Confirme a entrega.'} :
                {type:'result',message:'Entregas de hoje',stats:[{label:'Total',value:'25 kg'}]};
            return {ok:true,json:async()=>data};
        },
    });
    return {get, requests, panel, activate, document, timers, dictate(text){
        window.engine.onresult({resultIndex:0,results:[{isFinal:true,0:{transcript:text}}]});
    }, say(text){
        get('[data-dot="mic"]').dispatchEvent(new Event('click'));
        window.engine.onresult({resultIndex:0,results:[{isFinal:true,0:{transcript:text}}]});
    }, submit(text) {
        get('dotCommand').value=text;
        get('dotComposer').dispatchEvent(new Event('submit'));
    }};
}

test('navigation is quiet and shade closes without repeating the greeting',async()=>{
    const f=fixture();
    assert.equal(f.get('dotStatus').textContent,'');
    assert.deepEqual(f.requests,[]);
    f.activate();await tick();
    assert.equal(f.get('main').inert,true);
    assert.ok(f.document.documentElement.hasAttribute('data-lume-open'));
    f.get('lumeShade').dispatchEvent(new Event('click'));await tick();
    assert.equal(f.panel.open,false);
    assert.equal(f.get('main').inert,false);
    assert.equal(f.get('dotStatus').textContent,'');
    assert.ok(!f.document.documentElement.hasAttribute('data-lume-open'));
});

test('dock survives navigation and restores without opening the panel',async()=>{
    const storage=new Map();
    const f=fixture(200,storage);
    f.activate();await tick();
    f.get('[data-dot="dock"]').dispatchEvent(new Event('click'));await tick();
    assert.equal(f.panel.open,false);
    assert.equal(f.get('dotStage').hidden,true);
    const next=fixture(200,storage);
    assert.equal(next.get('lumeDock').hidden,false);
    next.get('lumeDock').dispatchEvent(new Event('click'));
    assert.equal(next.get('dotStage').hidden,false);
    assert.deepEqual(next.requests,[]);
    assert.equal(fixture(200,storage).get('lumeDock').hidden,true);
});

test('double tap listens and replies outside the dialog; stop ends listening',async()=>{
    const f=fixture();
    f.activate({detail:1}); f.activate({detail:2});
    assert.equal(f.get('lumeFree').hidden,false);
    assert.ok(!f.panel.open);
    f.dictate('Liste as entregas');await tick();
    assert.match(f.get('lumeTranscript').textContent,/25 kg/);
    assert.deepEqual(f.requests,['ask']);
    f.get('lumeRetry').dispatchEvent(new Event('click'));
    f.dictate('Parar');
    assert.equal(f.get('lumeFree').hidden,true);
    assert.ok(!f.panel.open);
});
test('detail opens automatically, a simple answer returns to floating',async()=>{
    const f=fixture();
    f.activate();await tick();
    f.submit('lista');await tick();
    assert.equal(f.panel.modal,true);
    f.submit('entregas');await tick();
    assert.equal(f.panel.modal,false);
    assert.deepEqual(f.requests,['open','ask','ask']);
});
test('hands-free never opens the modal or confirms deletion by voice',async()=>{
    const f=fixture();
    f.activate({detail:1});f.activate({detail:1});
    f.dictate('excluir');await tick();
    f.get('lumeRetry').dispatchEvent(new Event('click'));
    f.dictate('Confirmar');await tick();
    assert.deepEqual(f.requests,['ask']);
    assert.ok(!f.panel.open);
    f.document.hidden=true;
    f.document.dispatchEvent(new Event('visibilitychange'));
    assert.equal(f.get('lumeFree').hidden,true);
});
const tick = () => new Promise(resolve=>setImmediate(resolve));
test('an unavailable endpoint still allows local commands without retrying a POST', async()=>{
    for(const status of [404,405]){
        const f=fixture(status);
        f.activate(); await tick();
        assert.match(f.get('dotContext').textContent,new RegExp('HTTP '+status));
        f.submit('Que horas são?'); await tick();
        assert.match(f.get('dotMessage').textContent,/\d\d:\d\d/);
        assert.deepEqual(f.requests,['open']);
    }
});
test('voice works during the initial request and ignores the stale greeting',async()=>{
    const f=fixture();
    f.activate();
    f.say('Que dia é hoje?');
    await tick();
    assert.equal(f.panel.open,true);
    assert.match(f.get('dotMessage').textContent,/\d{4}/);
    assert.deepEqual(f.requests,['open']);
});
test('polite and inverted requests still use the local clock and available links',async()=>{
    const f=fixture();
    f.activate();await tick();
    f.say('Lume, agora são que horas, por favor?');
    assert.match(f.get('dotMessage').textContent,/\d\d:\d\d/);
    f.say('Hoje é que dia?');
    assert.match(f.get('dotMessage').textContent,/\d{4}/);
    assert.deepEqual(f.requests,['open']);
});
test('spoken shortcuts use available links and a time answer disappears automatically', async()=>{
    const f=fixture();
    f.activate(); await tick();
    f.say('Abrir produtos.');
    assert.deepEqual(f.requests,['open']);
    f.say('Abrir agora');
    assert.deepEqual(f.requests,['open','https://example.test/demo/products']);
    f.say('Que horas são?'); await tick();
    f.activate(); await tick();
    assert.match(f.get('dotStatus').textContent,/\d\d:\d\d/);
    const timer=f.timers.at(-1);
    assert.ok(timer.ms<=12000);
    timer.fn();
    assert.equal(f.get('dotStage').hasAttribute('data-quiet'),true);
});
test('simple answers show totals in the bubble and reopen without another request', async()=>{
    const f=fixture();
    f.activate(); await tick();
    f.submit('entregas'); await tick(); await tick();
    assert.equal(f.panel.modal,false);
    assert.equal(f.panel.open,true);
    f.activate(); await tick();
    assert.equal(f.panel.open,false);
    assert.equal(f.get('dotStatus').textContent,'Entregas de hoje · Total 25 kg');
    f.activate(); await tick();
    assert.equal(f.panel.open,true);
    assert.equal(f.get('dotMessage').textContent,'Entregas de hoje');
    assert.deepEqual(f.requests,['open','ask']);
});

test('floating chat can expand and return without another POST or losing the draft',async()=>{
    const f=fixture();
    f.activate(); await tick();
    assert.equal(f.panel.modal,false);
    f.submit('entregas'); await tick();
    f.get('dotCommand').value='e ontem?';
    f.get('[data-dot="expand"]').dispatchEvent(new Event('click')); await tick();
    assert.equal(f.panel.modal,true);
    f.get('[data-dot="float"]').dispatchEvent(new Event('click')); await tick();
    assert.equal(f.panel.modal,false);
    assert.equal(f.get('dotCommand').value,'e ontem?');
    assert.equal(f.get('dotMessage').textContent,'Entregas de hoje');
    assert.deepEqual(f.requests,['open','ask']);
    f.submit('e ontem?'); await tick();
    assert.deepEqual(f.requests,['open','ask','ask']);
});
test('preview stays open until minimized and hiding the page clears the bubble',async()=>{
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
