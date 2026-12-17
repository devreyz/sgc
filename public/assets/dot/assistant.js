const el = id => document.getElementById(id);
const button = (label, run) => {
    const node = document.createElement('button');
    node.type='button'; node.textContent=label; node.onclick=run;
    return node;
};
function localDate(date) {
    return [date.getFullYear(),String(date.getMonth()+1).padStart(2,'0'),String(date.getDate()).padStart(2,'0')].join('-');
}
function start(panel) {
    if(!panel || panel.dataset.mounted)return;
    panel.dataset.mounted='1';
    const context=JSON.parse(panel.dataset.context);
    const stage=el('dotStage'), field=el('dotCommand'), message=el('dotMessage');
    const control=name=>panel.querySelector('[data-dot="'+name+'"]');
    let speech, turn={}, busy=false, generation=0, pending, uncertain, opener;
    const events=new AbortController();
    const on=(node,event,fn)=>node?.addEventListener(event,fn,{signal:events.signal});
    const state=(text,live=false)=>{
        el('dotStatus').textContent=text;
        stage.toggleAttribute('data-live',live);
        control('mic').setAttribute('aria-pressed',String(live));
    };
    const resize=()=>{
        if(!panel.open)return;
        const viewport=window.visualViewport;
        const height=viewport?.height || innerHeight;
        const top=height<400?0:stage.closest('header').getBoundingClientRect().bottom;
        panel.style.setProperty('--dot-top',top+'px');
        panel.style.setProperty('--dot-height',height+'px');
        panel.style.transform='translateY('+(viewport?.offsetTop||0)+'px)';
    };
    const observe=new ResizeObserver(resize);
    observe.observe(stage.closest('header'));
    on(window.visualViewport,'resize',resize);
    on(window.visualViewport,'scroll',resize);
    const stop=()=>{speech?.stop();field.placeholder='Pergunte ao DOT'};
    const visible=()=>panel.open&&!document.hidden&&panel.isConnected;
    const hideReview=()=>{el('dotReview').hidden=true;turn.token=null};
    const error=text=>{hideReview();panel.removeAttribute('data-review');message.textContent=text;state('Atenção');panel.querySelector('.dot-scroll').scrollTop=0};
    async function adapter(){
        if(speech)return speech;
        const {SpeechAdapter}=await import('./speech.js');
        return speech??=new SpeechAdapter({state,error,partial:text=>field.placeholder=text||'Ouvindo…',final:(text,mode)=>dispatch(text,mode)});
    }
    async function mic(){
        if(busy)return;
        let voice;
        try{voice=await adapter()}catch{return error('Voz indisponível. Digite a mensagem para continuar.')}
        if(!visible())return;
        if(voice.live)return stop();
        voice.start(el('dotMode').value,el('dotLocal').checked);
    }
    function item(row) {
        const node=document.createElement(row.url?'a':'div');
        if(row.url)node.href=row.url;
        if(row.icon){
            const img=new Image(40,40);
            img.src=row.icon;img.alt='';img.loading='lazy';node.append(img);
        }
        const copy=document.createElement('span');
        copy.textContent=row.text||row.label;
        node.append(copy);
        return node;
    }
    function examples(){
        el('dotHints').replaceChildren(...(turn.examples||[]).map(t=>button(t,()=>dispatch(t))));
    }
    function show(data){
        turn=data;
        const review=data.type==='preview';
        state(review?'Revisão':data.type==='question'?'Pergunta':'Pronto');
        panel.toggleAttribute('data-review',review);
        el('dotReview').hidden=!review;
        el('dotCalendar').hidden=true;
        message.textContent=data.message;
        el('dotContext').textContent=[data.organization||context.organization,data.projectTitle,data.inherited?'Contexto recente':''].filter(Boolean).join(' · ');
        control('calendar').hidden=!data.operational;
        el('dotDay').textContent=(data.date||context.today).split('-').reverse().join('/');
        el('dotResults').replaceChildren(...(data.items||[]).map(item));
        el('dotChoices').replaceChildren(...(data.choices||[]).map(row=>{
            const option=button(row.label,()=>send('choose',{value:row.value,token:data.token}));
            if(row.icon)option.replaceChildren(...item(row).childNodes);
            return option;
        }));
        if(data.url)el('dotChoices').append(item({url:data.url,label:'Abrir registros'}));
        el('dotStats').replaceChildren(...(data.stats||[]).map(row=>{
            const stat=button(row.label,()=>el('dotResults').scrollIntoView({block:'nearest'}));
            const value=document.createElement('b');value.textContent=row.value;stat.append(value);
            return stat;
        }));
        el('dotHints').replaceChildren(...(data.links||[]).map(item),...(data.examples||[]).slice(0,3).map(t=>button(t,()=>dispatch(t))));
        panel.querySelector('.dot-scroll').scrollTop=0;
        if(data.saved){
            document.dispatchEvent(new CustomEvent('dot:saved',{detail:{...data.saved,manual:!!data.saved.manual}}));
        }
        if(data.dateChanged)document.dispatchEvent(new CustomEvent('dot:date',{detail:data.date}));
    }
    async function send(mode,extra={},voice=null){
        if(busy||!visible())return;
        if(!context.endpoint)return error('Selecione uma organização para acessar as ações.');
        if(uncertain && mode!=='status')return send('status',{token:uncertain});
        const serial=++generation;
        stop();
        busy=true;
        pending=new AbortController();
        const active={};
        document.dispatchEvent(new CustomEvent("dot:context",{detail:active}));
        const request={mode,scope:context.scope,page:context.page,table:context.table,project:context.project,...active,...extra};
        if(mode==='confirm')uncertain=extra.token;
        el('dotCalendar').hidden=true;
        hideReview();
        el('dotChoices').replaceChildren();
        el('dotResults').replaceChildren();
        el('dotStats').replaceChildren();
        state('Consultando');
        message.textContent=mode==='confirm'?'Conferindo e salvando…':'Consultando a organização…';
        const timeout=setTimeout(()=>pending?.abort(),25000);
        try{
            const response=await fetch(context.endpoint,{
                method:'POST',redirect:'error',cache:'no-store',signal:pending.signal,
                headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
                body:JSON.stringify(request)
            });
            const data=await response.json();
            if(serial!==generation || !visible())return;
            if(!response.ok){
                if(response.status===422){uncertain=null;return error('Confira os dados informados antes de continuar.')}
                if([401,403,409,419].includes(response.status))return reset('Sessão ou acesso alterado. Reabra o portal.');
                throw Error();
            }
            if(mode==='confirm'||mode==='status')uncertain=null;
            if(data.type==='error')return error(data.message);
            show(data);
            if(voice && visible())speech.speak([data.organization,data.message,...(data.stats||[]) .map(x=>x.label+' '+x.value)].filter(Boolean).join('. '),voice!=='tap');
        }catch{
            if(serial===generation)error(uncertain?'Retorno incerto. Reabra o DOT para conferir antes de repetir.':'Sem resposta. Confira a conexão e tente novamente.');
        }finally{
            clearTimeout(timeout);
            if(serial===generation)busy=false;
        }
    }
    function dispatch(raw,voice){
        const text=raw.trim();
        if(!text||busy||!visible())return;
        field.value='';
        const command=text.toLowerCase().replace(/[.!?]$/,'');
        if(command==='voltar'&&!el('dotCalendar').hidden){el('dotCalendar').hidden=true;return control('calendar').focus()}
        if(/^(fechar|recolher|voltar)$/.test(command))return panel.close();
        if(/^(parar|pare|silêncio)$/.test(command))return stop();
        if(/^(cancelar|cancelar operação)$/.test(command))return send('cancel');
        if(/^(confirmar|confirmo|pode confirmar)$/.test(command)){
            if(!el('dotReview').getClientRects().length||!turn.token||el('dotReview').hidden||!el('dotCalendar').hidden)return error('Revise uma proposta antes de confirmar.');
            return send('confirm',{token:turn.token},voice);
        }
        if(uncertain)return send('status',{token:uncertain});
        send('ask',{command:text},voice);
    }
    function open(mode='open',data={}){
        if(panel.open)return;
        opener=document.activeElement;
        panel.showModal();
        resize();
        el('dotVoice').setAttribute('aria-expanded','true');
        if(uncertain)return send('status',{token:uncertain});
        if(mode==='voice'){show({message:'Diga o que você precisa.'});return mic()}
        send(mode,data);
    }
    function calendar(cursor=turn.date||context.today){
        const box=el('dotCalendar');
        const date=new Date(cursor+'T12:00:00');
        date.setDate(1);
        const month=date.getMonth();
        const bar=document.createElement('div');bar.className='dot-row';
        const shift=n=>calendar(localDate(new Date(date.getFullYear(),month+n,1)));
        bar.append(button('Anterior',()=>shift(-1)),date.toLocaleDateString('pt-BR',{month:'long',year:'numeric'}),button('Próximo',()=>shift(1)));
        box.replaceChildren(bar);
        for(const day of ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb']){
            const label=document.createElement('strong');label.textContent=day;box.append(label);
        }
        const first=1-date.getDay();
        for(let i=0;i<42;i++){
            const day=new Date(date.getFullYear(),month,first+i,12);
            const value=localDate(day);
            const pick=button(day.getDate(),()=>send('date',{date:value}));
            pick.setAttribute('aria-label',day.toLocaleDateString('pt-BR'));
            pick.setAttribute('aria-pressed',String(value===turn.date));
            pick.toggleAttribute('data-other',day.getMonth()!==month);
            pick.toggleAttribute('data-sunday',!day.getDay());
            box.append(pick);
        }
        const row=document.createElement('div');row.className='dot-row';
        const input=document.createElement('input');input.type='date';input.value=turn.date||context.today;input.setAttribute('aria-label','Dia de registro');
        row.append(input,button('Usar',()=>input.value&&send('date',{date:input.value})),button('Hoje',()=>send('date',{date:context.today})));
        box.append(row);box.hidden=false;bar.firstChild.focus();
    }
    const interrupt=()=>{stop();pending?.abort();busy=false;generation++};
    function reset(text){
        interrupt();field.value='';show({message:text});uncertain=null;
    }
    document.querySelectorAll('.dot-shortcuts').forEach(group=>{
        group.hidden=!context.endpoint;
        on(group,'click',event=>{
            const button=event.target.closest('[data-dot-start]');
            if(button)open('ask',{command:button.dataset.dotStart});
        });
    });
    on(el('dotVoice'),'click',()=>open());
    on(el('dotSpeak'),'click',()=>open('voice'));
    on(el('dotComposer'),'submit',event=>{event.preventDefault();dispatch(field.value)});
    on(field,'input',()=>{if(field.value && turn.type==='preview' && !'confirmar'.startsWith(field.value.trim().toLowerCase()))hideReview()});
    on(control('calendar'),'click',()=>{if(el('dotCalendar').hidden)calendar();else el('dotCalendar').hidden=true});
    on(control('close'),'click',()=>panel.close());
    on(panel,'click',event=>{if(event.target===panel)panel.close()});
    on(control('stop'),'click',()=>{interrupt();if(uncertain)error('Reabra o DOT para conferir o resultado.')});
    on(control('mic'),'click',mic);
    on(control('clear'),'click',()=>{field.value='';send('clear')});
    on(control('examples'),'click',examples);
    on(control('repeat'),'click',async()=>{const v=await adapter().catch(()=>null);if(!v||!visible())return;v.local=el('dotLocal').checked;v.speak(turn.message||message.textContent)});
    on(control('confirm'),'click',()=>dispatch('confirmar'));
    on(control('correct'),'click',()=>{send('correct');field.focus()});
    on(control('cancel'),'click',()=>{send('cancel')});
    on(el('dotMode'),'change',stop);
    on(el('dotLocal'),'change',stop);
    on(panel,'cancel',event=>{
        if(!el('dotCalendar').hidden){event.preventDefault();el('dotCalendar').hidden=true;control('calendar').focus()}
    });
    on(panel,'close',()=>{
        interrupt();state('Pronto');el('dotVoice').setAttribute('aria-expanded','false');
        opener?.focus?.({preventScroll:true});
    });
    on(document,'dot:review',event=>{
        if(!context.endpoint||busy||panel.open||uncertain)return;
        event.preventDefault();open('manual',{manual:event.detail});
    });
    if ('BroadcastChannel' in window) {
        const channel=new BroadcastChannel('sgc-dot-context');
        channel.onmessage=event=>{
            if(event.data===context.scope)return;
            reset('A sessão ou organização mudou. Reabra o portal.');
            if(panel.open)panel.close();
        };
        channel.postMessage(context.scope);
        events.signal.addEventListener('abort',()=>channel.close(),{once:true});
        on(window,'pagehide',()=>channel.close());
    }
    on(document,'visibilitychange',()=>{if(document.hidden){interrupt();if(panel.open)panel.close()}});
    on(window,'pagehide',()=>{interrupt();if(panel.open)panel.close();hideReview()});
    on(document,'livewire:navigating',()=>{interrupt();events.abort();observe.disconnect();delete panel.dataset.mounted});
}
const mount=()=>start(el('dotPanel'));
mount();
document.addEventListener('livewire:navigated',mount);
