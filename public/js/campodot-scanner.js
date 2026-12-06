(()=>{

'use strict';
const $=id=>document.getElementById(id),video=$('video');let stream=null,session=0,worker=null,workerUrl=null,pending=null,frameId=null,frameKind=null,active=false,opening=false,torchOn=false,lastDevice=null,lastFrame=-1,lastRead=0,streak=0,previousCode=null,firstValid=0,attempts=0;const scanner=$('cdScanner'), qrMode=scanner.dataset.mode==='qr';let qrDetector=null, submitting=false;const frameCanvas=document.createElement('canvas');const ctx=frameCanvas.getContext('2d',{willReadFrequently:true});
let lastRegion='marker', nativeScanning=false, autoStart=scanner.dataset.autostart==='1';
function status(title,text,level=0,error=false){$('statusTitle').textContent=title;$('statusText').textContent=text;$('statusText').classList.toggle('error',error);[...$('progress').children].forEach((e,i)=>e.classList.toggle('on',i<level));}
function cancelFrame(){if(frameId!==null){if(frameKind==='video')video.cancelVideoFrameCallback?.(frameId);else clearTimeout(frameId);frameId=null;}}
function stopCamera(){session++;active=false;opening=false;cancelFrame();stream?.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;worker?.terminate();worker=null;if(workerUrl){URL.revokeObjectURL(workerUrl);workerUrl=null;}const oldPending=pending;pending=null;oldPending?.resolve(null);streak=0;previousCode=null;lastFrame=-1;lastRead=0;attempts=0;firstValid=0;$('standby').hidden=false;$('guide').hidden=true;$('cameraTools').hidden=true;$('cameraHint').hidden=true;$('settings').hidden=true;$('videoWrap').classList.remove('active');$('cameraText').textContent='Abrir câmera';$('camera').disabled=false;}
function makeWorker(){
try { worker=new Worker(document.getElementById('cdScanner').dataset.worker);worker.onmessage=e=>{const p=pending;pending=null;if(!p)return;if(e.data.error){worker?.terminate();worker=null;p.resolve(null);}else p.resolve(e.data);};worker.onerror=()=>{worker?.terminate();worker=null;const p=pending;pending=null;p?.resolve(null);}; } catch(e){worker=null;}
}
async function decodeFrame(c){const t=performance.now(),seq=session;if(worker&&typeof createImageBitmap==='function'){const target=worker;let bitmap;try{bitmap=await createImageBitmap(c);if(worker!==target){bitmap.close();return null;}const v=await new Promise((resolve)=>{pending={resolve};try{target.postMessage({bitmap},[bitmap]);}catch(e){pending=null;bitmap.close();resolve(null);}});if(seq!==session)return null;if(v)return v;}catch(e){bitmap?.close();}}if(seq!==session)return null;return {result:CampoDotDecoder.decode(c),ms:performance.now()-t};}
// Convert the visible guide from CSS pixels to native camera pixels, including object-fit: cover.
function cropFrame(region){
    const view=video.getBoundingClientRect(), guide=$('guide').getBoundingClientRect();
    const area=region==='marker'?$('markerGuide').getBoundingClientRect():guide;
    const margin=guide.width*(region==='marker'?.16:.10);
    const left=region==='full'?0:Math.max(0,area.left-view.left-margin);
    const top=region==='full'?0:Math.max(0,area.top-view.top-margin);
    const right=region==='full'?view.width:Math.min(view.width,area.right-view.left+margin);
    const bottom=region==='full'?view.height:Math.min(view.height,area.bottom-view.top+margin);
    const {videoWidth,videoHeight}=video;
    const ratio=Math.max(view.width/videoWidth,view.height/videoHeight);
    const offsetX=(view.width-videoWidth*ratio)/2,offsetY=(view.height-videoHeight*ratio)/2;
    const x=(left-offsetX)/ratio,y=(top-offsetY)/ratio;
    const width=(right-left)/ratio,height=(bottom-top)/ratio;
    const factor=Math.min(1,(region==='full'?1600:1280)/Math.max(width,height));
    frameCanvas.width=Math.max(1,Math.round(width*factor));
    frameCanvas.height=Math.max(1,Math.round(height*factor));
    ctx.drawImage(video,x,y,width,height,0,0,frameCanvas.width,frameCanvas.height);
    return frameCanvas;
}
function rankCamera(d){const s=d.label.toLowerCase();if(/front|frontal|selfie|user/.test(s))return -100;if(/ultra|wide.?angle|macro|telephoto|teleobjet|0[.,]5/.test(s))return -20;return /back|rear|traseir|environment/.test(s)?(/main|principal|1x|1×/.test(s)?30:10):0;}
async function listCameras(){const ds=(await navigator.mediaDevices.enumerateDevices()).filter(d=>d.kind==='videoinput');const select=$('cameraSelect');select.replaceChildren();for(const [i,d] of ds.entries()){const option=document.createElement('option');option.value=d.deviceId;option.textContent=d.label||`Câmera ${i+1}`;select.append(option);}const id=stream?.getVideoTracks()[0]?.getSettings().deviceId;if(id)select.value=id;return ds;}
async function applyOption(track,key,value){try{const {advanced=[],...base}=track.getConstraints?.()||{};const options=Object.assign({},...advanced,{[key]:value});await track.applyConstraints({...base,advanced:[options]});return true;}catch(e){return false;}}
async function openCamera(id=null,autoPick=true,retry=true){stopCamera();const seq=session;opening=true;$('cameraText').textContent='Abrindo câmera…';status('Preparando câmera','Autorize o acesso à câmera do dispositivo.');try{if(!navigator.mediaDevices?.getUserMedia)throw Error('Abra esta página em HTTPS ou localhost.');const opt={width:{ideal:1920},height:{ideal:1080},frameRate:{ideal:30}};if(id)opt.deviceId={exact:id};else opt.facingMode={ideal:'environment'};const candidate=await navigator.mediaDevices.getUserMedia({video:opt,audio:false});if(seq!==session){candidate.getTracks().forEach(t=>t.stop());return;}stream=candidate;const ds=await listCameras().catch(()=>[]);if(seq!==session)return;const track=stream.getVideoTracks()[0],set=track.getSettings();if(autoPick&&!id){const best=[...ds].sort((a,b)=>rankCamera(b)-rankCamera(a))[0],cur=ds.find(d=>d.deviceId===set.deviceId);if(best&&cur&&rankCamera(best)>rankCamera(cur)&&rankCamera(best)>0)return openCamera(best.deviceId,false);}lastDevice=set.deviceId||id;video.srcObject=stream;await video.play();if(seq!==session)return;if(document.hidden){stopCamera();return;}const cap=track.getCapabilities?.()||{};if(cap.focusMode?.includes('continuous'))await applyOption(track,'focusMode','continuous');if(seq!==session)return;torchOn=false;$('torch').disabled=false;$('torch').hidden=cap.torch!==true&&!cap.torch?.includes?.(true);$('torch').setAttribute('aria-pressed','false');$('zoomWrap').hidden=!cap.zoom;if(cap.zoom){const z=$('zoom');z.min=cap.zoom.min;z.max=cap.zoom.max;z.step=cap.zoom.step||.1;z.value=track.getSettings().zoom||cap.zoom.min;}$('camInfo').textContent=`${track.label||'Câmera ativa'} · ${video.videoWidth} × ${video.videoHeight}`;$('standby').hidden=true;$('guide').hidden=false;$('cameraTools').hidden=false;$('cameraHint').hidden=false;$('settings').hidden=false;$('videoWrap').classList.add('active');$('cameraText').textContent='Fechar câmera';opening=false;active=true;if(qrMode){qrDetector=new BarcodeDetector({formats:['qr_code']});status('Procurando QR Code','Mostre o verso da carteirinha.');}else{makeWorker();status('Procurando carteirinha','Enquadre a frente e mantenha-a estável.');}schedule(seq);}catch(e){if(seq!==session)return;if(!qrMode&&retry&&['NotReadableError','AbortError','OverconstrainedError'].includes(e.name)){status('Preparando a leitura da frente','Aguardando a câmera ficar disponível.');await new Promise(resolve=>setTimeout(resolve,450));if(seq===session&&!document.hidden)return openCamera(null,false,false);}if(seq!==session)return;stopCamera();cameraError(e);}}
function schedule(seq){if(!active||seq!==session)return;if(typeof video.requestVideoFrameCallback==='function'){frameKind='video';frameId=video.requestVideoFrameCallback((_,meta)=>tick(seq,meta.mediaTime));}else{frameKind='timer';frameId=setTimeout(()=>tick(seq,video.currentTime),65);}}
async function tick(seq,mediaTime){frameId=null;if(!active||seq!==session)return;if(video.readyState<2||!video.videoWidth||mediaTime===lastFrame){schedule(seq);return;}lastFrame=mediaTime;try{if(qrMode){const results=await qrDetector.detect(video);if(seq!==session||!active)return;for(const result of results){const target=qrTarget(result.rawValue);if(target){stopCamera();status('QR encontrado','Agora mostre a frente da carteirinha.');location.replace(target);return;}}schedule(seq);return;}attempts++;const region=streak?lastRegion:(attempts%6===0?'full':attempts%3===0?'card':'marker');const c=cropFrame(region);const data=await decodeFrame(c);if(seq!==session||!active)return;if(!data){schedule(seq);return;}const {result:r,ms}=data;lastRead=ms;if(r.ok){lastRegion=region;const now=performance.now();if(previousCode===r.code){streak++;}else{previousCode=r.code;streak=1;firstValid=now-ms;}status('Carteirinha localizada','Mantenha a posição para confirmar a leitura.',4);if(streak>=2){finish(r,Math.max(0,now-firstValid),ms);return;}}else{streak=0;previousCode=null;const count=r.points||0;if(r.lowLight){status('Pouca luz',$('torch').hidden||torchOn?'Ilumine a carteirinha de lado e evite reflexos.':'Toque em Lanterna para iluminar a carteirinha.');schedule(seq);return;}const level=count>=32?3:count>=22?2:count>=10?1:0;status(count>=32?'Ajuste o ângulo':count>=12?'Aguarde o foco':'Procurando carteirinha',count>=32?'Reduza os reflexos e mantenha o cartão firme.':count>=12?'Deixe todos os pontos visíveis.':'Aproxime o cartão até preencher a moldura.',level);}}catch(e){if(seq!==session)return;status('Ajustando leitura','Mantenha a carteirinha dentro da moldura.');}schedule(seq);}
function finish(r,elapsed,ms){
    if(submitting||qrMode||!r.ok||!/^[0-9A-HJKMNP-TV-Z]{4}$/.test(r.code))return;
    submitting=true;stopCamera();$('camera').disabled=true;
    status('Verificando acesso','Aguarde a validação segura do servidor.',4);
    window.SgcSounds?.effect('scan');
    if(navigator.vibrate)navigator.vibrate(35);
    $('cdCode').value=r.code;
    // A regular same-origin CSRF-protected POST creates the existing isolated cookie/session.
    $('cdLogin').requestSubmit();
}
function qrTarget(raw){
    try {
        const target=new URL(raw);if(target.origin!==location.origin||target.username||target.password||target.search||target.hash)return null;
        const compact=new URL(scanner.dataset.compact,location.href), access=new URL(scanner.dataset.access,location.href);
        const prefix=compact.pathname.slice(0,-43);
        const token=target.pathname.slice(prefix.length);
        if(target.pathname.startsWith(prefix)&&/^[A-Za-z0-9_-]{43}$/.test(token)){target.searchParams.set('scan','1');return target.href;}
        const accessPrefix=access.pathname.replace(/\/$/,'')+'/';
        const id=target.pathname.slice(accessPrefix.length);
        if(!target.pathname.startsWith(accessPrefix)||!/^[a-f0-9]{64}$/.test(id))return null;
        target.pathname+='/scan';target.searchParams.set('start','1');return target.href;
    } catch(e){return null;}
}
async function begin(){
    if(qrMode){
        const native=window.Capacitor?.isNativePlatform?.()&&window.Capacitor?.Plugins?.NativeQrScanner;
        if(native){
            if(nativeScanning)return;
            nativeScanning=true;
            $('camera').disabled=true;
            try {
                const result=await native.scan({batch:false});
                const target=qrTarget(result?.code||result?.codes?.[0]);
                if(target){
                    status('QR encontrado','Agora mostre a frente da carteirinha.');
                    window.SgcSounds?.effect('scan');
                    location.replace(target);
                    return;
                }
                status('QR não reconhecido','Use o QR Code de uma carteirinha do SGC.',0,true);
            } catch(e){
                if(e.code==='SCAN_CANCELLED')status('Leitura encerrada','Toque em Abrir câmera para tentar novamente.');
                else cameraError(e);
            } finally {
                nativeScanning=false;
                $('camera').disabled=false;
            }
            return;
        }
        if(!('BarcodeDetector' in window)){status('Use a câmera do aparelho','Abra o QR Code com o leitor nativo do celular e volte para escanear a frente.',0,true);return;}
        try { if(BarcodeDetector.getSupportedFormats && !(await BarcodeDetector.getSupportedFormats()).includes('qr_code')){status('Use a câmera do aparelho','Abra o QR Code com o leitor nativo do celular.',0,true);return;} }catch(e){}
    }
    openCamera(lastDevice,!lastDevice);
}
$('camera').onclick=()=>{if(active||opening||stream){stopCamera();status('Leitura encerrada','Abra a câmera para tentar novamente.');}else begin();};
$('cameraSelect').onchange=e=>openCamera(e.target.value,false);
$('torch').onclick=async()=>{
    const button=$('torch'),track=stream?.getVideoTracks()[0],seq=session;
    if(!track)return;
    const enable=!torchOn;
    button.disabled=true;
    const applied=await applyOption(track,'torch',enable);
    if(seq!==session)return;
    button.disabled=false;
    const reported=track.getSettings().torch;
    if(!applied||(typeof reported==='boolean'&&reported!==enable)){
        status('Lanterna indisponível','Ilumine a carteirinha de lado e evite reflexos.',0,true);
        return;
    }
    torchOn=enable;
    button.setAttribute('aria-pressed',String(torchOn));
};
$('zoom').onchange=e=>{const t=stream?.getVideoTracks()[0];if(t)applyOption(t,'zoom',Number(e.target.value));};
function cameraError(error){
    const message={
        NotAllowedError:'Permita que o SGC use a câmera e toque em Abrir câmera.',
        NotReadableError:'A câmera ainda está ocupada. Aguarde um instante e toque em Abrir câmera.',
        NotFoundError:'Nenhuma câmera foi encontrada neste dispositivo.',
        OverconstrainedError:'Troque a lente ou toque em Abrir câmera para tentar de novo.',
    }[error?.name] || 'Toque em Abrir câmera para tentar de novo. Verifique se o SGC tem acesso à câmera.';
    status('Câmera indisponível',message,0,true);
}
function startFrontWhenVisible(){
    if(qrMode||!autoStart||document.hidden)return;
    autoStart=false;
    begin();
}
startFrontWhenVisible();
window.addEventListener('pagehide',stopCamera);
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload();});
document.addEventListener('visibilitychange',()=>{if(!document.hidden)startFrontWhenVisible();else if(active){stopCamera();status('Leitura pausada','Abra a câmera para continuar.');}});

})();
