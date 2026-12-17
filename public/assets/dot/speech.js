const wakePhrase = /^(?:ei|oi)[, ]+(?:lume|do(?:t|te|ti|dge))\b[, ]*/i;

export class SpeechAdapter {
    constructor({state,partial,final,error}) {
        Object.assign(this,{state,partial,final,error});
        this.run = 0;
    }
    stop() {
        ++this.run;
        clearTimeout(this.timer);
        this.recognition?.abort();
        this.recognition = null;
        if (this.native) this.native.stop().catch(() => {});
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
        if (bridge?.isPluginAvailable?.('LumeSpeech')) {
            this.native=bridge.Plugins.LumeSpeech;
            this.live=true;
            this.state(mode==='wake'?'Ei, Lume':'Ouvindo',true);
            try {
                const result=await this.native.listen({local});
                if(run!==this.run || document.hidden)return;
                this.native=null;
                this.stop();
                const raw=result.text.trim();
                if(mode==='wake'&&!wakePhrase.test(raw))return this.error('Comece com “Ei, Lume” e diga o comando.');
                const text=raw.replace(wakePhrase,'').trim();
                if(text)this.final(text,mode);
            } catch (failure) {
                if(run!==this.run)return;
                this.native=null;
                this.stop();
                this.error(failure.code==='DENIED'?'Autorize o microfone em Configurações → Aplicativos → SGC → Permissões.':
                    failure.code==='LOCAL'?'Reconhecimento local indisponível. Instale o idioma português no aparelho.':
                    'Não consegui ouvir. Confira o serviço de voz do Android e tente novamente.');
            }
            return;
        }
        if(window.isSecureContext===false)return this.error('Abra o SGC por HTTPS para usar o microfone.');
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
            engine.onend=()=>{if(run===this.run)this.stop()};
            engine.start();
        } catch (failure) {
            await this.reportWebError(failure.name,run);
        }
    }
    speak(message,resume=false) {
        this.stop();
        const run=this.run;
        const done=()=>{
            if(run!==this.run)return;
            this.speaking=false;
            this.state('Pronto');
            if(resume&&!document.hidden)this.timer=setTimeout(()=>this.start(this.mode,this.local),450);
        };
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
