const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

function drag(points, interval=90, cancel=false) {
    const window = Object.assign(new EventTarget(), {innerWidth:390,innerHeight:800});
    const button = new EventTarget();
    const host = {
        style:{setProperty(){},removeProperty(){}},toggleAttribute(){},
        offsetWidth:68,offsetHeight:68,getBoundingClientRect:()=>({left:200,top:400}),
    };
    const source=fs.readFileSync('public/assets/dot/lume-position.js','utf8').replaceAll('export function','function');
    const mount=vm.runInNewContext(source+'\nmountLumePosition',{window,innerWidth:390,innerHeight:800,AbortController,clearTimeout});
    const actions=[];
    const position=mount({host,button,safeArea:{getBoundingClientRect:()=>({left:0,top:0,right:390,bottom:800})},
        onDock:()=>actions.push('dock'),onMove:()=>actions.push('move'),onActivate:()=>actions.push('click')});
    position.enable(true);
    function pointer(type,x,index){
        const event=Object.assign(new Event(type),{clientX:200+x,clientY:400,button:0,isPrimary:true,pointerId:1,detail:1});
        Object.defineProperty(event,'timeStamp',{value:index*interval});
        (type==='pointerdown'||type==='click'?button:window).dispatchEvent(event);
    }
    pointer('pointerdown',0,0);
    points.forEach((x,i)=>pointer('pointermove',x,i+1));
    pointer(cancel?'pointercancel':'pointerup',points.at(-1),points.length+1);
    pointer('click',0,0);
    position.destroy();
    return actions;
}

test('shaking docks on release without saving the drag position or opening chat',()=>{
    assert.deepEqual(drag([-35,12,-30,15]),['dock']);
    assert.deepEqual(drag([-35,12,-30,15],90,true),[]);
    assert.deepEqual(drag([-35,12,-30,15],420),['move']);
    assert.deepEqual(drag([-30,-28,-32,-27,-90]),['move']);
});
