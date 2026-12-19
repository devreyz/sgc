(()=>{

'use strict';
const $ = id => document.getElementById(id);
const video = $('video');
const scanner = $('cdScanner');
const qrMode = scanner.dataset.mode === 'qr';
const frameCanvas = document.createElement('canvas');
const ctx = frameCanvas.getContext('2d', { willReadFrequently: true });
const qrCanvas = document.createElement('canvas');
const qrContext = qrCanvas.getContext('2d', { willReadFrequently: true });

let stream = null, session = 0, worker = null, pending = null;
let frameId = null, frameKind = null, active = false, opening = false;
let torchOn = false, lastDevice = null, lastFrame = -1, lastRegion = 'marker';
let streak = 0, previousCode = null, attempts = 0, submitting = false;
let qrDetector = null, qrDecoderPromise = null, nextQrScan = 0, nextDotCheck = 0;
let oppositeReading = null, currentHint = null, hintSince = 0, statusShownAt = 0;
let nativeScanning = false, autoStart = scanner.dataset.autostart === '1';

function status(title, text, level = 0, tone = '') {
    const titleElement = $('statusTitle');
    const textElement = $('statusText');
    const region = $('scanStatus');
    if (titleElement.textContent !== title || textElement.textContent !== text || region.dataset.tone !== tone) {
        titleElement.textContent = title;
        textElement.textContent = text;
        region.dataset.tone = tone;
        statusShownAt = performance.now();
    }
    [...$('progress').children].forEach((element, index) => element.classList.toggle('on', index < level));
}

function readingHint(title, text, level = 0) {
    const now = performance.now();
    if (currentHint !== title) {
        currentHint = title;
        hintSince = now;
    }
    if (now - hintSince >= 950 && now - statusShownAt >= 5000) status(title, text, level);
}

function checkOppositeSide(value) {
    const now = performance.now();
    if (!value) {
        if (oppositeReading && now - oppositeReading.at > 1200) oppositeReading = null;
        return;
    }
    const previous = oppositeReading;
    oppositeReading = { value, at: now };
    if (previous?.value !== value || now - previous.at > 1800) return;
    if (qrMode) {
        status('Vire para o verso', 'Você mostrou a frente. Aponte a câmera para o QR Code.', 0, 'turn');
    } else {
        status('Vire para a frente', 'Você mostrou o QR Code. Aponte a câmera para o lado com os pontos.', 0, 'turn');
    }
}

function cancelFrame() {
    if (frameId === null) return;
    if (frameKind === 'video') video.cancelVideoFrameCallback?.(frameId);
    else clearTimeout(frameId);
    frameId = null;
}

function stopCamera() {
    session++;
    active = opening = false;
    cancelFrame();
    stream?.getTracks().forEach(track => track.stop());
    stream = null;
    video.srcObject = null;
    worker?.terminate();
    worker = null;
    const oldPending = pending;
    pending = null;
    oldPending?.resolve(null);
    streak = attempts = nextQrScan = nextDotCheck = 0;
    previousCode = oppositeReading = currentHint = null;
    lastFrame = -1;
    $('standby').hidden = false;
    $('guide').hidden = true;
    $('cameraTools').hidden = true;
    $('settings').hidden = true;
    $('settings').open = false;
    $('cameraText').textContent = 'Abrir câmera';
    $('camera').disabled = false;
}
function makeWorker(){
try { worker=new Worker(document.getElementById('cdScanner').dataset.worker);worker.onmessage=e=>{const p=pending;pending=null;if(!p)return;if(e.data.error){worker?.terminate();worker=null;p.resolve(null);}else p.resolve(e.data);};worker.onerror=()=>{worker?.terminate();worker=null;const p=pending;pending=null;p?.resolve(null);}; } catch(e){worker=null;}
}
async function decodeFrame(c){const t=performance.now(),seq=session;if(worker&&typeof createImageBitmap==='function'){const target=worker;let bitmap;try{bitmap=await createImageBitmap(c);if(worker!==target){bitmap.close();return null;}const v=await new Promise((resolve)=>{pending={resolve};try{target.postMessage({bitmap},[bitmap]);}catch(e){pending=null;bitmap.close();resolve(null);}});if(seq!==session)return null;if(v)return v;}catch(e){bitmap?.close();}}if(seq!==session)return null;return {result:CampoDotDecoder.decode(c),ms:performance.now()-t};}
// Convert the visible guide from CSS pixels to native camera pixels, including object-fit: cover.
function cropFrame(region, canvas = frameCanvas, context = ctx, maxDimension = region === 'full' ? 1600 : 1280){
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
    const factor=Math.min(1,maxDimension/Math.max(width,height));
    canvas.width=Math.max(1,Math.round(width*factor));
    canvas.height=Math.max(1,Math.round(height*factor));
    context.drawImage(video,x,y,width,height,0,0,canvas.width,canvas.height);
    return canvas;
}
function rankCamera(d){const s=d.label.toLowerCase();if(/front|frontal|selfie|user/.test(s))return -100;if(/ultra|wide.?angle|macro|telephoto|teleobjet|0[.,]5/.test(s))return -20;return /back|rear|traseir|environment/.test(s)?(/main|principal|1x|1×/.test(s)?30:10):0;}
async function listCameras(){const ds=(await navigator.mediaDevices.enumerateDevices()).filter(d=>d.kind==='videoinput');const select=$('cameraSelect');select.replaceChildren();for(const [i,d] of ds.entries()){const option=document.createElement('option');option.value=d.deviceId;option.textContent=d.label||`Câmera ${i+1}`;select.append(option);}const id=stream?.getVideoTracks()[0]?.getSettings().deviceId;if(id)select.value=id;return ds;}
async function applyOption(track,key,value){try{const {advanced=[],...base}=track.getConstraints?.()||{};const options=Object.assign({},...advanced,{[key]:value});await track.applyConstraints({...base,advanced:[options]});return true;}catch(e){return false;}}
async function openCamera(id = null, autoPick = true, retry = true) {
    stopCamera();
    const seq = session;
    opening = true;
    if ($('nativeQrFallback')) $('nativeQrFallback').hidden = true;
    $('cameraText').textContent = 'Abrindo câmera…';
    status('Preparando câmera', 'Autorize o acesso à câmera do dispositivo.');
    try {
        if (!navigator.mediaDevices?.getUserMedia) throw Error('camera_unavailable');
        const options = { width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30 } };
        if (id) options.deviceId = { exact: id };
        else options.facingMode = { ideal: 'environment' };
        const candidate = await navigator.mediaDevices.getUserMedia({ video: options, audio: false });
        if (seq !== session) {
            candidate.getTracks().forEach(track => track.stop());
            return;
        }
        stream = candidate;
        const devices = await listCameras().catch(() => []);
        if (seq !== session) return;
        const track = stream.getVideoTracks()[0];
        const settings = track.getSettings();
        if (autoPick && !id) {
            const best = [...devices].sort((left, right) => rankCamera(right) - rankCamera(left))[0];
            const current = devices.find(device => device.deviceId === settings.deviceId);
            if (best && current && rankCamera(best) > rankCamera(current) && rankCamera(best) > 0) {
                return openCamera(best.deviceId, false);
            }
        }
        lastDevice = settings.deviceId || id;
        video.srcObject = stream;
        await video.play();
        if (seq !== session) return;
        if (document.hidden) {
            stopCamera();
            return;
        }
        const capabilities = track.getCapabilities?.() || {};
        if (capabilities.focusMode?.includes('continuous')) await applyOption(track, 'focusMode', 'continuous');
        if (seq !== session) return;
        torchOn = false;
        $('torch').disabled = false;
        $('torch').hidden = capabilities.torch !== true && !capabilities.torch?.includes?.(true);
        $('torch').setAttribute('aria-pressed', 'false');
        $('zoomWrap').hidden = !capabilities.zoom;
        if (capabilities.zoom) {
            const zoom = $('zoom');
            zoom.min = capabilities.zoom.min;
            zoom.max = capabilities.zoom.max;
            zoom.step = capabilities.zoom.step || .1;
            zoom.value = track.getSettings().zoom || capabilities.zoom.min;
        }
        $('camInfo').textContent = track.label || 'Câmera ativa';
        $('standby').hidden = true;
        $('guide').hidden = false;
        $('cameraTools').hidden = false;
        $('settings').hidden = false;
        $('cameraText').textContent = 'Fechar câmera';
        opening = false;
        active = true;
        makeWorker();
        startQrDecoder();

        if (qrMode) status('Mostre o verso com o QR Code', 'Mantenha o código visível dentro da moldura.');
        else status('Mostre a frente com os pontos', 'Alinhe a foto e os pontos com o guia.');
        schedule(seq);
    } catch (error) {
        if (seq !== session) return;
        if (!qrMode && retry && ['NotReadableError', 'AbortError', 'OverconstrainedError'].includes(error.name)) {
            status('Preparando a leitura da frente', 'Aguardando a câmera ficar disponível.');
            await new Promise(resolve => setTimeout(resolve, 450));
            if (seq === session && !document.hidden) return openCamera(null, false, false);
        }
        if (seq !== session) return;
        stopCamera();
        cameraError(error);
        if ($('nativeQrFallback') && nativeQrScanner()) $('nativeQrFallback').hidden = false;
    }
}

function startQrDecoder() {
    try {
        if ('BarcodeDetector' in window) qrDetector = new BarcodeDetector({ formats: ['qr_code'] });
    } catch {
        qrDetector = null;
    }
    if (!qrDetector) loadQrDecoder();
}

function loadQrDecoder() {
    qrDecoderPromise ??= import(scanner.dataset.qrDecoder)
        .then(() => window.CampoDotQrDecoder)
        .catch(() => null);
    return qrDecoderPromise;
}

async function readQrTarget(seq) {
    const now = performance.now();
    if (now < nextQrScan) return undefined;
    nextQrScan = now + 300;
    cropFrame('full', qrCanvas, qrContext, 960);
    if (qrDetector) {
        try {
            const results = await qrDetector.detect(qrCanvas);
            return results.map(result => qrTarget(result.rawValue)).find(Boolean) || null;
        } catch {
            qrDetector = null;
        }
    }
    const decode = await loadQrDecoder();
    if (seq !== session || !active) return null;
    if (!decode) {
        if ($('nativeQrFallback') && nativeQrScanner()) $('nativeQrFallback').hidden = false;
        if (qrMode) readingHint('Leitura de QR indisponível', 'Use o leitor de QR Code do aparelho para abrir o verso.');
        return null;
    }
    const { data } = qrContext.getImageData(0, 0, qrCanvas.width, qrCanvas.height);
    const result = decode(data, qrCanvas.width, qrCanvas.height, { inversionAttempts: 'dontInvert' });
    return result ? qrTarget(result.data) : null;
}

function schedule(seq) {
    if (!active || seq !== session) return;
    if (typeof video.requestVideoFrameCallback === 'function') {
        frameKind = 'video';
        frameId = video.requestVideoFrameCallback((_, meta) => tick(seq, meta.mediaTime));
    } else {
        frameKind = 'timer';
        frameId = setTimeout(() => tick(seq, video.currentTime), 65);
    }
}

async function tick(seq, mediaTime) {
    frameId = null;
    if (!active || seq !== session) return;
    if (video.readyState < 2 || !video.videoWidth || mediaTime === lastFrame) {
        schedule(seq);
        return;
    }
    lastFrame = mediaTime;
    try {
        if (qrMode) await scanBack(seq);
        else await scanFront(seq);
    } catch {
        if (seq === session && active) readingHint('Ajuste a posição', 'Mantenha a carteirinha dentro da moldura.');
    }
    schedule(seq);
}

async function scanBack(seq) {
    const target = await readQrTarget(seq);
    if (!active || seq !== session) return;
    if (target) {
        moveToFront(target);
        return;
    }
    const now = performance.now();
    if (now < nextDotCheck) return;
    nextDotCheck = now + 400;
    const data = await decodeFrame(cropFrame(++attempts % 2 ? 'card' : 'full', frameCanvas, ctx, 1280));
    if (!active || seq !== session || !data) return;
    checkOppositeSide(data.result.ok ? data.result.code : null);
    if (!oppositeReading) {
        readingHint('Mostre o verso com o QR Code', 'Mantenha o código visível dentro da moldura.');
    }
}

async function scanFront(seq) {
    attempts++;
    const region = streak ? lastRegion : attempts % 6 === 0 ? 'full' : attempts % 3 === 0 ? 'card' : 'marker';
    const data = await decodeFrame(cropFrame(region));
    if (!active || seq !== session || !data) return;
    const result = data.result;
    if (result.ok) {
        oppositeReading = null;
        lastRegion = region;
        streak = previousCode === result.code ? streak + 1 : 1;
        previousCode = result.code;
        status('Frente localizada', 'Mantenha a carteirinha firme para confirmar.', 4);
        if (streak >= 2) finish(result);
        return;
    }

    streak = 0;
    previousCode = null;
    const target = await readQrTarget(seq);
    if (!active || seq !== session) return;
    if (target !== undefined) checkOppositeSide(target);
    if (oppositeReading) return;
    if (result.lowLight) {
        readingHint('Pouca luz', $('torch').hidden || torchOn
            ? 'Ilumine a carteirinha de lado e evite reflexos.'
            : 'Toque em Lanterna para iluminar a carteirinha.');
        return;
    }
    readingHint('Mostre a frente com os pontos', 'Alinhe a foto e os pontos com o guia.', result.points >= 22 ? 2 : 0);
}

function moveToFront(target) {
    stopCamera();
    status('QR encontrado', 'Agora mostre a frente com os pontos.', 4);
    window.SgcSounds?.effect('scan');
    location.replace(target);
}
function finish(r){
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
function nativeQrScanner() {
    return window.Capacitor?.isNativePlatform?.() && window.Capacitor?.Plugins?.NativeQrScanner;
}

async function beginNativeQr() {
    const native = nativeQrScanner();
    if (!native || nativeScanning) return;
    stopCamera();
    nativeScanning = true;
    $('camera').disabled = true;
    $('nativeQrFallback').disabled = true;
    try {
        const result = await native.scan({ batch: false });
        const target = qrTarget(result?.code || result?.codes?.[0]);
        if (target) moveToFront(target);
        else status('QR não reconhecido', 'Use o QR Code de uma carteirinha do Sinorb.');
    } catch (error) {
        if (error.code === 'SCAN_CANCELLED') status('Leitura encerrada', 'Abra a câmera para tentar novamente.');
        else cameraError(error);
    } finally {
        nativeScanning = false;
        $('camera').disabled = false;
        $('nativeQrFallback').disabled = false;
    }
}

function begin() {
    if (!nativeScanning && !submitting) openCamera(lastDevice, !lastDevice);
}

if ($('nativeQrFallback')) $('nativeQrFallback').onclick = beginNativeQr;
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
        status('Lanterna indisponível','Ilumine a carteirinha de lado e evite reflexos.',0,'error');
        return;
    }
    torchOn=enable;
    button.setAttribute('aria-pressed',String(torchOn));
};
$('zoom').onchange=e=>{const t=stream?.getVideoTracks()[0];if(t)applyOption(t,'zoom',Number(e.target.value));};
function cameraError(error){
    const message={
        NotAllowedError:'Permita que o Sinorb use a câmera e toque em Abrir câmera.',
        NotReadableError:'A câmera ainda está ocupada. Aguarde um instante e toque em Abrir câmera.',
        NotFoundError:'Nenhuma câmera foi encontrada neste dispositivo.',
        OverconstrainedError:'Troque a lente ou toque em Abrir câmera para tentar de novo.',
    }[error?.name] || 'Toque em Abrir câmera para tentar de novo. Verifique se o Sinorb tem acesso à câmera.';
    status('Câmera indisponível',message,0,'error');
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
