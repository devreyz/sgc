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
