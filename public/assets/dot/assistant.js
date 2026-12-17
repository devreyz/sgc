import { createLumeAvatar, setLumePhase, pauseLume } from './lume-avatar.js?v=lume5';
import { mountLumePosition } from './lume-position.js?v=lume9';
import { SpeechAdapter } from './speech.js?v=lume6';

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
    let bubbleTimer, reply='', switching=0;
    const events=new AbortController();
    const on=(node,event,fn)=>node?.addEventListener(event,fn,{signal:events.signal});
    const launcher = el('dotVoice');
    const launcherAvatar = el('lumeLauncherAvatar');
    const panelAvatar = el('lumePanelAvatar');
    const avatar = createLumeAvatar(el('lumeArtwork'), 'campo-lume');
    launcherAvatar.replaceChildren(avatar);
    const phases = {
        'Ouvindo': 'listen', 'Ei, Lume': 'listen', 'Consultando': 'think',
        'Falando': 'voice', 'Atenção': 'error', 'Sem conexão': 'offline',
        'Resposta': 'answer', 'Pergunta': 'think', 'Revisão': 'think', 'Concluído': 'success',
        'Movendo': 'drag', 'Permissão': 'think',
    };
    const state=(text,live=false)=>{
        if (!navigator.onLine && text === 'Pronto') text = 'Sem conexão';
        const phase = phases[text] || 'rest';
        setLumePhase(avatar, phase);
        stage.dataset.phase = panel.dataset.phase = phase;
        el('lumePanelStatus').textContent = text;

        if(!stage.hasAttribute('data-reply'))el('dotStatus').textContent=text==='Pronto'?'Como posso ajudar?':text;
        el('lumeSpeaking').hidden=text!=='Falando';
        stage.toggleAttribute('data-live',live);
        control('mic').setAttribute('aria-pressed',String(live));
    };
    function clearBubble(){
        clearTimeout(bubbleTimer);
        stage.removeAttribute('data-reply');
        el('dotStatus').textContent='Como posso ajudar?';
    }
    function showBubble(text, duration=Math.min(12000,Math.max(4500,text?.length*75 || 0))){
        clearBubble();
        if(!text || document.hidden){stage.setAttribute('data-quiet','');return}
        stage.removeAttribute('data-quiet');
        stage.setAttribute('data-reply','');
        el('dotStatus').textContent=text;
        bubbleTimer=setTimeout(()=>{
            clearBubble();
            if(!speech?.speaking)state('Pronto');
            stage.setAttribute('data-quiet','');
        },duration);
    }
    const resize=()=>{
        if(!panel.open || panel.hasAttribute('data-floating'))return;
        const viewport=window.visualViewport;
        const height=viewport?.height || innerHeight;
        const headerBottom = document.querySelector('.app-header')?.getBoundingClientRect().bottom ?? 0;
        const top = Math.max(0, headerBottom - (viewport?.offsetTop || 0));
        panel.style.setProperty('--dot-top',top+'px');
        panel.style.setProperty('--dot-height',height+'px');
        panel.style.transform='translateY('+(viewport?.offsetTop||0)+'px)';
    };
    function placeConversation({x,y,area,width,height}){
        const left=x-area.left, right=area.width-left;
        const above=y-area.top, below=area.height-above;
        const beside=Math.max(left,right)>=278;
        const up=above>below;
        const room=beside ? Math.max(left,right)-10 : area.width+width;
        const size=Math.min(348,room);
        const start=beside ? (right>left?x+width+10:x-size-10)
            : Math.max(area.left,Math.min(x+(width-size)/2,area.left+area.width+width-size));
        const available=(up?above:below)+(beside?height:-8);
        panel.style.setProperty('--chat-x',start+'px');
        panel.style.setProperty('--chat-y',(up?y+(beside?height:-8):y+(beside?0:height+8))+'px');
        panel.style.setProperty('--chat-width',size+'px');
        panel.style.setProperty('--chat-height',Math.min(420,Math.max(130,available))+'px');
        panel.style.setProperty('--chat-shift',up?'-100%':'0%');
    }
    const observe=window.ResizeObserver ? new ResizeObserver(resize) : null;
    const header = document.querySelector('.app-header');
    if (header) observe?.observe(header);
    on(window,'resize',resize);
    on(window.visualViewport,'resize',resize);
    on(window.visualViewport,'scroll',resize);
    const stop=()=>{speech?.stop();field.placeholder='Pergunte ao Lume'};
    const visible=()=>panel.open&&!document.hidden&&panel.isConnected;
    const hideReview=()=>{el('dotReview').hidden=true;turn.token=null};
    const error=(text, status = 'Atenção')=>{hideReview();panel.removeAttribute('data-review');reply=text;message.textContent=text;state(status);panel.querySelector('.dot-scroll').scrollTop=0};
    function voiceError(text){
        if(!visible())return;
        if(turn.token){
            el('dotContext').textContent=text;
            state('Atenção');
        }else error(text);
        field.focus({preventScroll:true});
    }
    function adapter(){
        return speech??=new SpeechAdapter({state,error:voiceError,partial:text=>field.placeholder=text||'Ouvindo…',final:(text,mode)=>dispatch(text,mode)});
    }
    function mic(){
        if(busy==='open' && visible()){
            interrupt();
            message.textContent='Diga o que você precisa.';
        }
        if(busy||!visible())return;
        const voice=adapter();
        if(voice.live && !voice.speaking)return stop();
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
        panel.setAttribute('data-examples','');
        el('dotHints').replaceChildren(...(turn.examples||[]).map(t=>button(t,()=>dispatch(t))));
    }
    function show(data){
        turn=data;
        reply=[data.message,...(data.stats||[]).map(row=>row.label+' '+row.value)].filter(Boolean).join(' · ');
        const review=data.type==='preview';
        state(data.saved ? 'Concluído' : review ? 'Revisão' : data.type === 'question' ? 'Pergunta' : data.type === 'result' && data.message ? 'Resposta' : 'Pronto');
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
        const icons={'Início':'house','Produtos e preços':'basket','Ordens de serviço':'wrench','Minhas entregas':'package','Entregas':'truck'};
        el('lumeLinks').replaceChildren(...(data.links||[]).map(link=>{
            const node=item(link);
            const icon=document.createElement('i');
            icon.className='ph ph-'+(icons[link.label]||'arrow-up-right');
            icon.setAttribute('aria-hidden','true');
            node.append(icon);
            return node;
        }));
        el('dotHints').replaceChildren(...(data.examples||[]).slice(0,3).map(t=>button(t,()=>dispatch(t))));
        panel.querySelector('.dot-scroll').scrollTop=0;
        if(data.saved){
            document.dispatchEvent(new CustomEvent('dot:saved',{detail:{...data.saved,manual:!!data.saved.manual}}));
        }
        if(data.dateChanged)document.dispatchEvent(new CustomEvent('dot:date',{detail:data.date}));
    }
    async function send(mode,extra={},voice=null){
        if(busy||!visible())return;
        if(!navigator.onLine)return error('Lume está sem conexão. Tente de novo quando a rede voltar.', 'Sem conexão');
        if(!context.endpoint)return error(context.organization
            ? 'Lume indisponível nesta organização. Atualize a página.'
            : 'Selecione uma organização no menu da conta.');
        if(uncertain && mode!=='status')return send('status',{token:uncertain});
        const serial=++generation;
        panel.removeAttribute('data-examples');
        if(mode==='ask'||mode==='open'||mode==='clear')el('lumeQuestion').textContent=extra.command || '';
        reply='';
        stop();
        busy=mode;
        const requestController=new AbortController();
        pending=requestController;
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
        const timeout=setTimeout(()=>requestController.abort(),25000);
        try{
            const response=await fetch(context.endpoint,{
                method:'POST',redirect:'error',cache:'no-store',signal:pending.signal,
                headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
                body:JSON.stringify(request)
            });
            if(serial!==generation || !visible())return;
            if(!response.ok){
                if([404,405].includes(response.status)){
                    if(uncertain)return error('Não consegui verificar o registro. Confira o histórico antes de repetir.');
                    if(mode==='open'){
                        show({type:'result',message:'Posso informar a hora e a data neste aparelho.',
                            examples:['Que horas são?', 'Que dia é hoje?']});
                        el('dotContext').textContent='Consultas à organização indisponíveis (HTTP '+response.status+').';
                        return;
                    }
                    return error(response.status===404
                        ? 'Consulta não encontrada (HTTP 404). Reabra o portal e confira a organização.'
                        : 'O servidor recusou o envio da consulta (HTTP 405).');
                }
                if(response.status===422){uncertain=null;return error('Confira os dados informados antes de continuar.')}
                if([401,403,409,419].includes(response.status))return reset('Sessão ou acesso alterado. Reabra o portal.');
                throw Error();
            }
            const data=await response.json();
            if(serial!==generation || !visible())return;
            if(mode==='confirm'||mode==='status')uncertain=null;
            if(data.type==='error')return error(data.message);
            show(data);
            if(voice && visible())speech.speak([data.organization,data.message,...(data.stats||[]) .map(x=>x.label+' '+x.value)].filter(Boolean).join('. '),voice!=='tap');
        }catch{
            if(serial===generation)error(uncertain?'Retorno incerto. Reabra o Lume para conferir antes de repetir.':'Sem resposta. Confira a conexão e tente novamente.');
        }finally{
            clearTimeout(timeout);
            if(serial===generation)busy=false;
        }
    }
    function dispatch(raw,voice){
        const text=raw.trim();
        if(!text||!visible())return;
        if(busy==='open')interrupt();
        if(busy)return;
        field.value='';
        el('lumeQuestion').textContent=text;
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
        if(!turn.token && !panel.hasAttribute('data-review')){
            const normalize=value=>value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
            const plain=normalize(command);
            const destination=plain.match(/^(?:abrir|abra|ir para|mostrar) (?:o |a |as |os )?(.+)$/)?.[1];
            if(destination){
                const aliases={'produtos':'produtos e precos','precos':'produtos e precos','ordens':'ordens de servico'};
                const label=aliases[destination] || destination;
                const link=turn.links?.find(item=>normalize(item.label)===label);
                if(link){
                    const target=new URL(link.url,window.location.href);
                    if(target.origin===window.location.origin){
                        stop();
                        window.location.assign(target.href);
                        return;
                    }
                }
            }
            if(/^(ajuda|exemplos|o que voce faz)$/.test(plain)){
                examples();
                reply=message.textContent='Escolha um exemplo ou pergunte “Que horas são?” ou “Que dia é hoje?”.';
                state('Resposta');
                return;
            }
            const time=/^(que horas sao|que horas|hora atual|qual a hora)$/.test(plain);
            if(time || /^(que dia e hoje|qual (?:e )?a data de hoje|data de hoje)$/.test(plain)){
                const now=new Date();
                const answer=time ? now.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})
                    : now.toLocaleDateString('pt-BR',{dateStyle:'full'});
                show({type:'result',message:answer,examples:turn.examples,links:turn.links});
                if(voice)speech.speak(answer,voice!=='tap');
                return;
            }
        }
        send('ask',{command:text},voice);
    }
    function present(floating){
        // Changing a dialog's modality queues a close event. Keep the same conversation.
        if(panel.open){switching++;panel.close()}
        panel.toggleAttribute('data-floating',floating);
        stage.toggleAttribute('data-expanded',!floating);
        stage.setAttribute('data-chat','');
        document.documentElement.toggleAttribute('data-lume-open',!floating);
        if(floating){
            panel.style.transform='';
            launcherAvatar.append(avatar);
            panel.show();
            return;
        }
        panelAvatar.append(avatar);
        panel.showModal();
        resize();
        if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches){
            panelAvatar.animate?.([
                {transform:'translate(22px,12px) scale(.84) rotate(9deg)',opacity:0},
                {transform:'translateY(-3px) scale(1.04)',opacity:1,offset:.7},
                {transform:'none'}
            ],{duration:340,easing:'cubic-bezier(.16,1,.3,1)'});
        }
    }
    function open(mode='open',data={}){
        if(panel.open){
            if(mode==='ask' && !busy && !uncertain)send(mode,data);
            return;
        }
        const resume=mode==='open' && reply && stage.hasAttribute('data-reply') && !uncertain;
        clearBubble();
        stage.removeAttribute('data-quiet');
        if(speech?.speaking)stop();
        opener=document.activeElement;
        present(mode!=='manual');
        launcher.setAttribute('aria-expanded','true');
        launcher.setAttribute('aria-label','Recolher conversa do Lume');
        if(uncertain)return send('status',{token:uncertain});
        if(resume){state(turn.saved?'Concluído':turn.type==='question'?'Pergunta':turn.type==='preview'?'Revisão':'Resposta');return}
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
        el('lumeQuestion').textContent='';
        clearBubble();interrupt();field.value='';show({message:text});uncertain=null;
    }
    document.querySelectorAll('.dot-shortcuts').forEach(group=>{
        group.hidden=!context.endpoint;
        on(group,'click',event=>{
            const button=event.target.closest('[data-dot-start]');
            if(button)open('ask',{command:button.dataset.dotStart});
        });
    });
    let beforeDrag = 'Pronto';
    const positioning = mountLumePosition({
        host: stage, button: launcher, safeArea: el('lumeSafe'), key: context.positionKey,
        onPaint: placeConversation,
        onActivate: () => panel.open ? panel.close() : open(),
        onDrag: active => {
            if (active) beforeDrag = el('lumePanelStatus').textContent;
            state(active ? 'Movendo' : beforeDrag);
        },
    });
    positioning.enable(true);
    stage.dataset.ready = 'true';
    state('Pronto');
    showBubble(navigator.onLine?'Como posso ajudar?':'Sem conexão',5000);
    on(window, 'offline', () => {
        interrupt();
        reply='';
        state('Sem conexão');
        if(!panel.open)showBubble('Sem conexão');
    });
    on(window, 'online', () => {clearBubble();state('Pronto');stage.setAttribute('data-quiet','')});
    on(control('position-reset'), 'click', () => {
        positioning.reset();
        panel.close();
        opener = launcher;
    });
    on(el('dotComposer'),'submit',event=>{event.preventDefault();dispatch(field.value)});
    on(field,'input',()=>{if(field.value && turn.type==='preview' && !'confirmar'.startsWith(field.value.trim().toLowerCase()))hideReview()});
    on(control('calendar'),'click',()=>{if(el('dotCalendar').hidden)calendar();else el('dotCalendar').hidden=true});
    on(control('close'),'click',()=>panel.close());
    on(control('expand'),'click',()=>present(false));
    on(control('float'),'click',()=>present(true));
    on(panel,'keydown',event=>{
        if(event.key==='Escape' && panel.hasAttribute('data-floating') && !event.defaultPrevented){
            event.preventDefault();
            if(!el('dotCalendar').hidden)el('dotCalendar').hidden=true;
            else panel.close();
        }
    });
    const preferences=el('dotPreferences');
    function settings(open){
        preferences.hidden=!open;
        control('settings').setAttribute('aria-expanded',String(open));
        if(open)preferences.scrollIntoView({block:'nearest'});
    }
    on(control('settings'),'click',()=>settings(preferences.hidden));
    on(el('lumeSpeaking'),'click',stop);
    on(panel,'click',event=>{if(event.target===panel)panel.close()});
    on(control('stop'),'click',()=>{interrupt();if(uncertain)error('Reabra o Lume para conferir o resultado.')});
    on(control('mic'),'click',mic);
    on(control('clear'),'click',()=>{field.value='';send('clear')});
    on(control('examples'),'click',examples);
    on(control('repeat'),'click',()=>{if(!visible())return;const v=adapter();v.local=el('dotLocal').checked;v.speak(message.textContent)});
    on(control('confirm'),'click',()=>dispatch('confirmar'));
    on(control('correct'),'click',()=>{send('correct');field.focus()});
    on(control('cancel'),'click',()=>{send('cancel')});
    on(el('dotMode'),'change',stop);
    on(el('dotLocal'),'change',stop);
    on(panel,'cancel',event=>{
        if(!el('dotCalendar').hidden){event.preventDefault();el('dotCalendar').hidden=true;control('calendar').focus()}
    });
    on(panel,'close',()=>{
        if(switching){switching--;return}
        const status = el('lumePanelStatus').textContent;
        settings(false);
        document.documentElement.removeAttribute('data-lume-open');
        stage.removeAttribute('data-expanded');
        stage.removeAttribute('data-chat');
        interrupt();
        launcherAvatar.append(avatar);
        const text=uncertain?'Reabra o Lume para conferir o resultado.':reply;
        state(['Concluído', 'Atenção', 'Sem conexão','Pergunta','Revisão'].includes(status) ? status : uncertain ? 'Atenção' : text?'Resposta':'Pronto');
        showBubble(text);
        launcher.setAttribute('aria-expanded','false');
        launcher.setAttribute('aria-label','Abrir Lume');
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
    const syncVisibility = () => {
        pauseLume(avatar, document.hidden);
        document.documentElement.toggleAttribute('data-lume-paused', document.hidden);
        if (document.hidden) {
            clearBubble();
            stage.setAttribute('data-quiet','');
            reply='';
            el('lumeQuestion').textContent='';
            if (panel.open) panel.close();
            else interrupt();
        }
    };
    syncVisibility();
    on(document,'visibilitychange',syncVisibility);
    on(window,'pagehide',()=>{clearBubble();reply='';interrupt();if(panel.open)panel.close();hideReview()});
    events.signal.addEventListener('abort',clearBubble,{once:true});
    on(document,'livewire:navigating',()=>{interrupt();positioning.destroy();events.abort();observe?.disconnect();delete panel.dataset.mounted});
}
const mount=()=>start(el('dotPanel'));
mount();
document.addEventListener('livewire:navigated',mount);
