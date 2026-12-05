importScripts('./campodot-core.js?v=2');
self.onmessage = e => {
    const t = performance.now();
    try {
        const {bitmap} = e.data;
        const c = new OffscreenCanvas(bitmap.width,bitmap.height);
        c.getContext('2d',{willReadFrequently:true}).drawImage(bitmap,0,0);
        bitmap.close();
        self.postMessage({result:CampoDotDecoder.decode(c),ms:performance.now()-t});
    } catch(err) { self.postMessage({error:String(err)}); }
};
