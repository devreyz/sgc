const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const blade = fs.readFileSync(path.resolve(__dirname,'../../resources/views/auth/login.blade.php'),'utf8').replaceAll('\r','');
const functions = ['isNativeAndroid','initializePasskeys','loginWithPasskey','loginWithNativePasskey','readPasskeyOptions','resetTransientLoginState']
    .map(name => blade.match(new RegExp('(?:async )?function '+name+'\\([^]+?\\n        }'))[0])
    .join('\n').replace(/@if\(isset\(\$cardDetails\)\)[^]+?@else|@endif/g,'');

function login(native, userAgent = 'Android; wv) Chrome/134', supported = true) {
    const requests = [];
    const button = {
        classList:{add(){},remove(){}},setAttribute(){},removeAttribute(){},
        addEventListener(event,handler){this[event]=handler;}
    };
    const page = {
        navigator:{userAgent}, document:{getElementById:()=>null},
        window:{
            isSecureContext:true,
            Capacitor:native && {isNativePlatform:()=>true,getPlatform:()=>'android',Plugins:{NativeAuth:native}},
            SgcPasskeys:{isSupported:()=>supported,verify:async()=>({redirect:'/browser'})},
        },
        passkeysInitialized:false,passkeyLoginPending:false,googleLoginPending:false,
        passkeyButton:button, setStatus(){},csrfToken:()=> 'mock',jsonResponse:r=>r,
        PASSKEY_OPTIONS_URL:'/options',PASSKEY_VERIFY_URL:'/verify',
        showSuccessAndRedirect(url){page.redirect=url;},
        setTimeout:fn=>fn(),
        fetch:async(url,options)=>{
            requests.push({url,options});
            return url==='/options' ? {options:{publicKey:{challenge:'mock'}}} : {redirect:'/portal'};
        }
    };
    vm.runInNewContext(functions+'\ninitializePasskeys();',page);
    return {page,button,requests};
}

test('Capacitor WebView uses native passkeys even without browser WebAuthn and ignores repeat taps',async()=>{
    let calls=0;
    const {page,button,requests}=login({passkeySignIn:async()=>{
        calls++;
        return {credentialJson:'{"id":"mock"}'};
    }},undefined,false);
    assert.equal(button.disabled,false);
    const first=button.click();
    page.resetTransientLoginState();
    await button.click();
    await first;
    assert.equal(calls,1);
    assert.deepEqual(requests.map(r=>r.url),['/options','/verify']);
    assert.equal(requests[1].options.headers['X-SGC-Platform'],'android');
    assert.equal(page.redirect,'/portal');
});

test('stale request retries once and cancellation lets the user start again',async()=>{
    let calls=0,cleared=0;
    const {button,page}=login({
        async passkeySignIn(){
            calls++;
            if(calls===1) throw {code:'SIGN_IN_IN_PROGRESS'};
            if(calls===2) throw {code:'SIGN_IN_CANCELLED'};
            return {credentialJson:'{"id":"mock"}'};
        },
        async cancelPending(){cleared++;}
    });
    await button.click();
    assert.equal(cleared,1);
    assert.equal(button.disabled,false);
    assert.equal(page.redirect,undefined);
    await button.click();
    assert.equal(page.redirect,'/portal');
    assert.equal(cleared,1);
});

test('untrusted embedded browsers remain disabled while regular Chrome uses WebAuthn',async()=>{
    assert.equal(login(null).button.disabled,true);
    assert.equal(login({}).button.disabled,true);
    const {page,button}=login(null,'Android Chrome/134');
    await button.click();
    assert.equal(page.redirect,'/browser');
});
