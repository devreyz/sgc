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
    async start(mode,local,fromTap=true) {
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
        const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!Speech) return this.error('Voz indisponível neste navegador. Digite o comando.');
        try {
            const engine=new Speech();
            if(local) {
                if (!('processLocally' in engine) || !Speech.available || await Speech.available({langs:['pt-BR'],processLocally:true})!=='available') {
                    if(run===this.run) this.error('Português local indisponível. Use o teclado ou desmarque a opção local para autorizar o navegador.');
                    return;
                }
                engine.processLocally=true;
            }
            if (run!==this.run || document.hidden) return;
            if (fromTap && window.navigator?.mediaDevices?.getUserMedia) {
                this.live=true;
                this.state('Permissão',true);
                try {
                    const stream=await window.navigator.mediaDevices.getUserMedia({audio:true});
                    stream.getTracks().forEach(track=>track.stop());
                } catch (failure) {
                    if(run!==this.run)return;
                    this.stop();
                    this.error(failure.name==='NotAllowedError'
                        ? 'Permita o microfone nas configurações deste site e toque de novo.'
                        : 'Microfone indisponível. Confira se outro aplicativo está usando o áudio.');
                    return;
                }
                if(run!==this.run || document.hidden)return;
            }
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
            engine.onerror=event=>{
                if(run!==this.run)return;
                this.stop();
                this.error(['not-allowed','service-not-allowed'].includes(event.error)?'Microfone bloqueado. Digite ou revise a permissão.':'Escuta interrompida. Toque para tentar de novo.');
            };
            engine.onend=()=>{if(run===this.run)this.stop()};
            engine.start();
        } catch {
            if(run===this.run){this.stop();this.error('Não foi possível iniciar a voz. Use o teclado.')}
        }
    }
    speak(message,resume=false) {
        this.stop();
        const run=this.run;
        const done=()=>{
            if(run!==this.run)return;
            this.speaking=false;
            this.state('Pronto');
            if(resume&&!document.hidden)this.timer=setTimeout(()=>this.start(this.mode,this.local,false),450);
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
