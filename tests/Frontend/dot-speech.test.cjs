const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
function fixture(){
    let engine;
    const output=[];
    const env={document:{hidden:false},window:{SpeechRecognition:class{
        constructor(){engine=this}
        start(){output.push('started')}
        abort(){output.push('aborted')}
    }},setTimeout,clearTimeout};
    vm.runInNewContext(fs.readFileSync('public/assets/dot/speech.js','utf8').replace('export class','this.Adapter=class'),env);
    const adapter=new env.Adapter({state:()=>{},partial:t=>output.push('partial:'+t),final:t=>output.push('final:'+t),error:()=>output.push('error')});
    return {env,adapter,output,get engine(){return engine}};
}
test('custom audio plays local files and cancellation stops playback',()=>{
    const f=fixture();
    f.env.window.LumeAudio={responses:{Olá:'/assets/dot/audio/ola.ogg'}};
    f.env.Audio=class {
        constructor(url){f.output.push(url)}
        play(){return Promise.resolve()}
        pause(){f.output.push('paused')}
    };
    f.adapter.speak('Olá');
    assert.equal(f.adapter.speaking,true);
    f.adapter.stop();
    assert.deepEqual(f.output,['/assets/dot/audio/ola.ogg','paused']);
});
test('a tap starts recognition immediately without a competing microphone stream',()=>{
    const f=fixture();
    f.env.window.navigator={mediaDevices:{getUserMedia:()=>f.output.push('duplicate')}};
    f.adapter.start('tap',false);
    assert.deepEqual(f.output,['started']);
});
test('recognition service errors are distinct from denied microphone access',async()=>{
    for(const [code,state,reason] of [
        ['not-allowed','granted',/microfone está permitido/],
        ['not-allowed','denied',/microfone foi negado/],
        ['service-not-allowed','granted',/serviço de reconhecimento/],
        ['network','granted',/serviço de voz/],
    ]){
        const f=fixture();
        f.adapter.error=message=>f.output.push(message);
        f.env.window.navigator={permissions:{query:async()=>({state})}};
        await f.adapter.start('tap',false);
        await f.engine.onerror({error:code});
        assert.match(f.output.at(-1),reason);
        assert.equal(f.adapter.live,false);
    }
});
test('Android uses the native service and discards results after closing',async()=>{
    const f=fixture();
    let finish;
    f.env.window.Capacitor={isPluginAvailable:name=>name==='LumeSpeech',Plugins:{LumeSpeech:{
        listen:({local})=>{assert.equal(local,true);return new Promise(resolve=>finish=resolve)},
        stop:async()=>f.output.push('stopped')
    }}};
    const first=f.adapter.start('wake',true);
    finish({text:'Ei Lume, entregas'});
    await first;
    const second=f.adapter.start('tap',true);
    f.adapter.stop();
    finish({text:'ignorar'});
    await second;
    assert.deepEqual(f.output,['final:entregas','stopped']);
});
test('Android waits for readiness, ignores stale events and releases listeners',async()=>{
    const f=fixture();
    let notify,resolve,session;
    f.adapter.state=label=>f.output.push(label);
    f.env.window.Capacitor={Plugins:{LumeSpeech:{
        listen(){assert.fail('legacy method used')},
        addListener(name,fn){
            assert.equal(name,'speechState');notify=fn;
            return {remove(){f.output.push('removed')}};
        },
        listenWithStatus(options){
            session=options.session;
            return new Promise(done=>resolve=done);
        }
    }}};
    const pending=f.adapter.start('free',false);
    notify({phase:'ready',session:'previous'});
    assert.equal(f.output.at(-1),'Preparando');
    notify({phase:'ready',session});
    assert.equal(f.output.at(-1),'Ouvindo');
    notify({phase:'processing',session});
    assert.equal(f.output.at(-1),'Transcrevendo');
    resolve({text:'Ver as entregas'});
    await pending;
    notify({phase:'ready',session});
    assert.deepEqual(f.output.slice(-2),['final:Ver as entregas','removed']);
});
test('Android reports microphone, service and language failures without using WebView recognition',async()=>{
    for(const [code,pattern] of [['AUDIO',/captou áudio/],['SERVICE',/serviço de voz padrão/],['LANGUAGE',/português/],['SILENCE',/Não ouvi/],['DENIED',/Autorize/]]){
        const f=fixture();
        f.adapter.error=message=>f.output.push(message);
        f.env.window.Capacitor={Plugins:{LumeSpeech:{listen:async()=>{throw {code}}}}};
        await f.adapter.start('tap',false);
        assert.match(f.output.at(-1),pattern);
        assert.equal(f.engine,undefined);
    }
});
test('missing native plugin requires an Android app update',async()=>{
    const f=fixture();
    f.env.window.Capacitor={getPlatform:()=>'android'};
    f.adapter.error=message=>f.output.push(message);
    await f.adapter.start('tap',false);
    assert.match(f.output.at(-1),/Atualize o aplicativo Android/);
    assert.equal(f.engine,undefined);
});
test('no initial capture, partial text is never dispatched, wake phrase dispatches only once',async()=>{
    const f=fixture();
    assert.deepEqual(f.output,[]);
    await f.adapter.start('wake',false);
    const send=(text,isFinal,index)=>f.engine.onresult({resultIndex:index,results:{length:index+1,[index]:{isFinal,0:{transcript:text}}}});
    send('Saldo',false,0);send('Saldo',true,0);send('Ei, Lume saldo',true,1);send('Ei, Lume saldo',true,2);
    assert.deepEqual(f.output.filter(x=>x.startsWith('final:')),['final:saldo']);
    assert.ok(f.output.includes('partial:Saldo'));
});
test('local only never falls back to remote and permission denial never restarts',async()=>{
    const f=fixture();
    await f.adapter.start('tap',true);
    assert.deepEqual(f.output,['error']);
    await f.adapter.start('free',false);
    f.engine.onerror({error:'not-allowed'});
    f.engine.onend();
    assert.equal(f.output.filter(x=>x==='started').length,1);
    assert.equal(f.adapter.live,false);
});


test('stopping a spoken answer cancels delayed hands-free listening',async()=>{
    const f=fixture();
    let utterance;
    const synth={speak:value=>{utterance=value},cancel:()=>f.output.push('cancel')};
    const Voice=class{};
    Object.assign(f.env,{speechSynthesis:synth,SpeechSynthesisUtterance:Voice});
    Object.assign(f.env.window,{speechSynthesis:synth,SpeechSynthesisUtterance:Voice});
    f.adapter.speak('Revisar',true);
    f.adapter.stop();
    utterance.onend();
    assert.ok(f.output.includes('cancel'));
    assert.equal(f.adapter.timer,undefined);
    assert.equal(f.adapter.live,false);
});
