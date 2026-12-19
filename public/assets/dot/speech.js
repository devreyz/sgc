const wakePhrase = /^(?:ei|oi)[, ]+(?:lume|do(?:t|te|ti|dge))\b[, ]*/i;

export class SpeechAdapter {
    constructor({state,partial,final,error}) {
        Object.assign(this,{state,partial,final,error});
        this.run = 0;
        this.silentEnds = 0;
    }
    stop() {
        ++this.run;
        clearTimeout(this.timer);
        if(this.audio){this.audio.pause();this.audio=null}
        this.recognition?.abort();
        this.recognition = null;
        if (this.listener) Promise.resolve(this.listener).then(handle=>handle?.remove()).catch(()=>{});
        this.listener=null;
        if (this.native) Promise.resolve(this.native.stop?.()).catch(() => {});
        this.native = null;
        if (this.speaking) window.speechSynthesis?.cancel();
        this.speaking = this.live = false;
        this.state('Pronto');
    }
    async reportWebError(code,run) {
        if(run!==this.run)return;
        this.stop();
        const stopped=this.run;
        if(code==='not-allowed'||code==='NotAllowedError'){
            let permission;
            try {
                permission=(await window.navigator?.permissions?.query({name:'microphone'}))?.state;
            } catch {}
            if(stopped!==this.run||document.hidden)return;
            if(permission==='denied')return this.error('O acesso ao microfone foi negado. Confira as permissões do site e do dispositivo.');
            if(permission==='granted')return this.error('O microfone está permitido, mas o navegador recusou o reconhecimento de voz. Use o ditado do teclado ou digite.');
            return this.error('O navegador não iniciou o reconhecimento de voz. Tente o ditado do teclado.');
        }
        const reasons={
            'service-not-allowed':'O navegador bloqueou o serviço de reconhecimento de voz. Use o ditado do teclado ou digite.',
            'audio-capture':'Não consegui captar áudio. Confira o microfone selecionado e se outro app está usando o dispositivo.',
            'no-speech':'Não ouvi sua voz. Toque no microfone e fale novamente.',
            'network':'O serviço de voz não respondeu. Tente o modo “Apenas no aparelho” ou use o teclado.',
            'language-not-supported':'O reconhecimento em português não está disponível neste dispositivo.',
        };
        this.error(reasons[code] || 'Escuta interrompida. Toque para tentar de novo.');
    }
    async start(mode,local) {
        this.stop();
        const run = this.run;
        this.mode=mode; this.local=local;
        const bridge=window.Capacitor;
        const plugin=bridge?.Plugins?.LumeSpeech;
        if (typeof plugin?.listen==='function') {
            this.native=plugin;
            this.live=true;
            const session=String(run);
            const listening=mode==='wake'?'Ei, Lume':'Ouvindo';
            try {
                const reportsState=typeof plugin.listenWithStatus==='function' && typeof plugin.addListener==='function';
                if(reportsState){
                    this.state('Preparando',true);
                    this.listener=plugin.addListener('speechState',event=>{
                        if(run!==this.run || document.hidden || event.session!==session)return;
                        const label={permission:'Permissão',starting:'Preparando',retry:'Retomando',
                            ready:listening,speech:'Ouvindo',processing:'Transcrevendo'}[event.phase];
                        if(label)this.state(label,true);
                    });
                }else this.state(listening,true);
                const result=await (reportsState ? plugin.listenWithStatus({local,session}) : plugin.listen({local}));
                if(run!==this.run || document.hidden)return;
                this.native=null;
                this.stop();
                const raw=result?.text?.trim();
                if(!raw)return this.error('Não entendi a fala. Toque no microfone e repita.');
                if(mode==='wake'&&!wakePhrase.test(raw))return this.error('Comece com “Ei, Lume” e diga o comando.');
                const text=raw.replace(wakePhrase,'').trim();
                if(text)this.final(text,mode);
            } catch (failure) {
                if(run!==this.run)return;
                this.native=null;
                this.stop();
                const reasons={
                    DENIED:'Autorize o microfone em Configurações → Aplicativos → Sinorb → Permissões.',
                    LOCAL:'Reconhecimento local indisponível. Instale o idioma português no aparelho.',
                    SERVICE:'O serviço de reconhecimento de voz do Android não iniciou. Confira o serviço de voz padrão do aparelho.',
                    LANGUAGE:'O serviço de voz não tem português do Brasil disponível. Confira o idioma instalado.',
                    NETWORK:'Falha de conexão com o serviço de voz. Tente novamente ou use o modo local.',
                    AUDIO:'O Android não captou áudio. Confira o acesso ao microfone e feche outros apps de gravação.',
                    BUSY:'O reconhecimento de voz está ocupado. Aguarde um instante e toque no microfone.',
                    SILENCE:'Não ouvi sua voz. Toque no microfone e fale quando aparecer “Ouvindo”.',
                    EMPTY:'Não entendi a fala. Toque no microfone e repita.',
                    TIMEOUT:'O Android demorou para responder. Toque no microfone para tentar novamente.',
                    LIMIT:'O Android limitou as tentativas de voz. Aguarde um pouco antes de repetir.',
                    ORIGIN:'O microfone do app só está disponível no endereço oficial do Sinorb.',
                    STOPPED:'Escuta interrompida pelo Android. Toque no microfone para retomar.',
                };
                this.error(reasons[failure?.code] || 'O serviço de voz não respondeu. Verifique se o app Sinorb está atualizado.');
            }
            return;
        }
        if(bridge?.getPlatform?.()==='android' || /SGCAndroid\//.test(window.navigator?.userAgent||'')){
            return this.error('Este app não carregou o leitor de voz do Lume. Atualize o aplicativo Android e abra novamente.');
        }
        if(window.isSecureContext===false)return this.error('Abra o Sinorb por HTTPS para usar o microfone.');
        const policy=document.permissionsPolicy || document.featurePolicy;
        if(policy?.allowsFeature?.('microphone')===false)return this.error('A política desta página impede o uso do microfone. Use o ditado do teclado.');
        const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!Speech) return this.error('Voz indisponível neste navegador. Digite o comando.');
        try {
            const engine=new Speech();
            if(local) {
                if (!('processLocally' in engine)) {
                    if(run===this.run) this.error('Português local indisponível. Use o teclado ou desmarque a opção local para autorizar o navegador.');
                    return;
                }
                engine.processLocally=true;
            }
            if (run!==this.run || document.hidden) return;
            // SpeechRecognition owns the microphone. Start within the original tap.
            engine.lang='pt-BR'; engine.interimResults=true;
            engine.continuous=mode!=='tap';
            this.live=true; this.recognition=engine;
            this.state(mode==='wake'?'Ei, Lume':'Ouvindo',true);
            let last=-1;
            engine.onresult=event=>{
                if(run!==this.run)return;
                let words='';
                for(let i=event.resultIndex;i<event.results.length;i++){
                    if (i<=last)continue;
                    const result=event.results[i];
                    const raw=result[0].transcript.trim();
                    if(!result.isFinal){words+=raw;continue;}
                    last=i;
                    if(mode==='wake'&&!wakePhrase.test(raw))continue;
                    const text=raw.replace(wakePhrase,'').trim();
                    if(!text)continue;
                    this.stop();
                    this.final(text,mode);
                    return;
                }
                this.partial(words);
            };
            engine.onerror=event=>this.reportWebError(event.error,run);
            engine.onend=()=>{
                if(run!==this.run)return;
                this.stop();
                if(mode==='free' && !document.hidden && this.silentEnds++<2){
                    this.timer=setTimeout(()=>this.start(mode,local),550);
                }
            };
            engine.start();
        } catch (failure) {
            await this.reportWebError(failure.name,run);
        }
    }
    speak(message,resume=false,kind='result') {
        this.stop();
        const run=this.run;
        this.silentEnds=0;
        const done=()=>{
            if(run!==this.run)return;
            this.speaking=false;
            this.state('Pronto');
            if(resume&&!document.hidden)this.timer=setTimeout(()=>this.start(this.mode,this.local),450);
        };
        const synthesize=()=>this.synthesize(message,run,done);
        // Optional local recordings keyed by the exact response, never by user speech.
        const recordings=window.LumeAudio?.responses;
        const source=recordings && Object.hasOwn(recordings,message) ? recordings[message] : null;
        if(source && /^\/assets\/dot\/audio\/[\w.-]+\.(mp3|ogg|wav)$/.test(source)){
            const audio=this.audio=new Audio(source);
            this.speaking=true;this.state('Falando',true);
            audio.onended=done;
            const fallback=()=>{if(run===this.run && this.audio===audio){this.audio=null;synthesize()}};
            audio.onerror=fallback;
            audio.play().catch(fallback);
            return;
        }
        const cue=window.LumeAudio?.sounds?.[kind];
        if(cue && /^\/assets\/dot\/audio\/[\w.-]+\.(mp3|ogg|wav)$/.test(cue)){
            const audio=this.audio=new Audio(cue);
            const next=()=>{if(run===this.run && this.audio===audio){this.audio=null;synthesize()}};
            audio.onended=audio.onerror=next;
            audio.play().catch(next);
            return;
        }
        synthesize();
    }
    synthesize(message,run,done){
        if(!window.speechSynthesis||!window.SpeechSynthesisUtterance)return done();
        const utterance=new SpeechSynthesisUtterance(message);
        utterance.lang='pt-BR';
        if(this.local){
            const voice=speechSynthesis.getVoices().find(v=>v.localService&&/^pt[-_]BR/i.test(v.lang));
            if(!voice)return done();
            utterance.voice=voice;
        }
        this.speaking=true;
        this.state('Falando',true);
        utterance.onend=done;
        utterance.onerror=()=>{if(run===this.run)this.stop()};
        speechSynthesis.speak(utterance);
    }
}
