import assert from 'node:assert/strict';
import { mkdir, writeFile, readFile } from 'node:fs/promises';

const endpoint = process.env.CDP_ENDPOINT || 'http://127.0.0.1:19224';
const url = process.env.ETHIONEXT_BROWSER_URL || 'http://127.0.0.1:18093';
for (const address of [endpoint, url]) {
    assert.equal(new URL(address).hostname, '127.0.0.1', 'Use a dedicated loopback test browser/server.');
}

const targets = await (await fetch(`${endpoint}/json/list`)).json();
const page = targets.find((target) => target.type === 'page');
assert.ok(page, 'Start a dedicated headless Chromium instance first.');
const socket = new WebSocket(page.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
const pending = new Map();
const exceptions = [];
let sequence = 0;
socket.onmessage = (event) => {
    const message = JSON.parse(event.data);
    if (message.id && pending.has(message.id)) {
        const { resolve, reject } = pending.get(message.id);
        pending.delete(message.id);
        message.error ? reject(new Error(message.error.message)) : resolve(message.result);
    } else if (message.method === 'Runtime.consoleAPICalled' && message.params.type === 'error') {
        exceptions.push('Browser console error');
    } else if (message.method === 'Runtime.exceptionThrown') {
        exceptions.push(message.params.exceptionDetails.text);
    }
};
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    pending.set(id, { resolve, reject });
    socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async (expression) => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    assert.ok(!result.exceptionDetails, result.exceptionDetails?.text);
    return result.result.value;
};
const pause = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));
const waitFor = async (expression) => {
    for (let i = 0; i < 100; i++) {
        if (await evaluate(`!!(${expression})`)) return;
        await pause(100);
    }
    throw new Error(`Browser condition timed out: ${expression}`);
};


const mailbox=process.env.ETHIONEXT_BROWSER_MAILBOX;
assert.ok(/^\/tmp\/ethionext-phase(?:2b|3)-[a-zA-Z0-9_]+\/smtp-messages\.json$/.test(mailbox || ''));
const fixture=JSON.parse(await readFile(process.env.ETHIONEXT_BROWSER_INFO,'utf8'));
const fill=async(selector,value)=>evaluate(`(()=>{const element=document.querySelector(${JSON.stringify(selector)});Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(element,${JSON.stringify(value)});element.dispatchEvent(new Event('input',{bubbles:true}));})()`);
const navigate=async(path,selector)=>{await send('Page.navigate',{url:path.startsWith('http')?path:url+path});await waitFor(`document.querySelector(${JSON.stringify(selector)})`);};
const submit=async(selector='form')=>evaluate(`document.querySelector(${JSON.stringify(selector)}).requestSubmit()`);
const message=async(email,key)=>{for(let i=0;i<60;i++){const messages=JSON.parse(await readFile(mailbox,'utf8'));const found=messages.findLast(m=>m.to===email && m[key]);if(found)return found[key];await pause(100);}throw new Error('Isolated mail not received.');};
const screens=[];
async function screen(name){
 for(const width of [320,360,390,768,1440]){await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});await pause(50);assert.equal(await evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth'),true,`${name} overflow ${width}`);}
 for(const locale of ['am','om','en']){await evaluate(`(()=>{const select=document.querySelector('select');select.value='${locale}';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);await waitFor(`document.documentElement.lang==='${locale}'`);assert.equal(await evaluate('document.body.innerText.includes("adminui.")'),false,`${name} untranslated key`);}
 const first=await evaluate('(()=>{const input=document.querySelector("form input:not([type=hidden])");if(!input)return false;input.focus();return true;})()');
 if(first){await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});assert.equal(await evaluate('document.activeElement!==document.body'),true,`${name} keyboard focus`);}
 screens.push(name);
}
async function login(email,password){await navigate('/login','[name=password]');await fill('[name=email]',email);await fill('[name=password]',password);await submit();await waitFor('["/account","/account/verify-email","/shop","/platform"].includes(location.pathname) && !document.querySelector("[name=password]")');}
async function logout(){
 const visible = "[...document.querySelectorAll('[data-logout]')].find(button=>button.getClientRects().length)";
 if (!await evaluate(visible+" !== undefined")) await evaluate("document.querySelector('[aria-controls=portal-drawer]').click()");
 await evaluate(visible+".click()");await waitFor('location.pathname==="/" && document.querySelector("#directory")');}
async function accept(email,password){const invitation=await message(email,'resetUrl');assert.equal(new URL(invitation).pathname,'/invitation');await navigate(invitation,'[name=password_confirmation]');await waitFor(`document.querySelector('[name=email]').value===${JSON.stringify(email)} && location.hash===''`);if(!screens.includes('Invitation'))await screen('Invitation');await fill('[name=password]',password);await fill('[name=password_confirmation]',password);await submit();await waitFor('location.pathname==="/login" && document.querySelector("[role=status]")');}
async function verify(email){await waitFor('document.querySelector("[name=code]")');await submit('form');await waitFor('document.querySelector("[role=status]")');const code=await message(email,'code');await fill('[name=code]',code);await evaluate('document.querySelectorAll("form")[1].requestSubmit()');await waitFor('["/account","/shop"].includes(location.pathname) && !document.querySelector("[name=code]")');}
async function api(path,method='GET',body=null){return evaluate(`(async()=>{const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');const response=await fetch(${JSON.stringify(path)},{method:${JSON.stringify(method)},headers:{Accept:'application/json','Content-Type':'application/json','X-XSRF-TOKEN':decodeURIComponent(token??'')},${body?'body:JSON.stringify('+JSON.stringify(body)+'),':''}credentials:'same-origin'});return response.status;})()`);}
try{
 await send('Page.enable');await send('Runtime.enable');await send('Network.clearBrowserCookies');
 await login('platform-browser@example.test','Platform-Browser-123');
 assert.equal(await evaluate('location.pathname'), '/platform');
 await screen('Platform overview');
 await evaluate(`[...document.querySelectorAll('a[href$="/account"]')].find(a=>a.getClientRects().length).click()`);
 await waitFor('location.pathname==="/account" && document.querySelector("main").innerText.includes("Site administrator")');
 await evaluate(`[...document.querySelectorAll('header a[href$="/platform"]')].find(a=>a.getClientRects().length).click()`);
 await waitFor('location.pathname==="/platform" && document.querySelector("main h1")');
 await evaluate(`document.querySelector('main a[href$="/create"]').click()`);
 await waitFor('document.querySelector("[name=address]")');await screen('Create shop');
 await fill('[name=name]','Browser provisioned shop');await fill('[name=address]','Bole, Addis Ababa');await submit();
 await waitFor('document.querySelector("[name=owner_email]")');await fill('[name=owner_name]','Browser Owner');await fill('[name=owner_email]','owner-browser@example.test');await submit();
 await waitFor('document.querySelector("[name=plan_id]")');
 assert.equal(await evaluate('document.querySelector("[name=plan_id]").options.length'),4);
 await evaluate(`(()=>{const select=document.querySelector('[name=plan_id]');select.value='${fixture.plan_id}';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
 await submit();await waitFor('document.querySelector("[name=current_password]")');await fill('[name=current_password]','Platform-Browser-123');
 await submit();await waitFor('/^\\/platform\\/shops\\/\\d+$/.test(location.pathname) && document.body.innerText.includes("Browser provisioned shop")');
 const detailPath=await evaluate('location.pathname');await screen('Shop detail');assert.equal(await evaluate('document.body.innerText.includes("By account #") && document.body.innerText.includes("Plan:")'),true);await message('owner-browser@example.test','resetUrl');await logout();
 await accept('owner-browser@example.test','Owner-Browser-123');await login('owner-browser@example.test','Owner-Browser-123');await verify('owner-browser@example.test');
 assert.equal(await api('/shop'),403);assert.equal(await evaluate('document.body.innerText.includes("awaiting platform activation")'),true);await logout();
 await login('platform-browser@example.test','Platform-Browser-123');await navigate(detailPath,'button[value=active]');

 await evaluate(`(()=>{const button=document.querySelector('button[value=active]');button.closest('details').open=true;const input=button.form.querySelector('[name=current_password]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(input,'Platform-Browser-123');input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
 await evaluate('(()=>{const button=document.querySelector("button[value=active]");button.form.requestSubmit(button);})()');await waitFor('!document.querySelector("button[value=active]") && document.querySelector("button[value=suspended]")');await logout();
 await login('owner-browser@example.test','Owner-Browser-123');await navigate('/shop','h1');await screen('Shop portal');
 await navigate('/shop/settings','[name=description]');await screen('Shop settings');await fill('[name=name]','Browser published shop');await fill('[name=description]','A public browser test shop');
 await evaluate('(()=>{const checkbox=document.querySelector("[name=is_public_in_directory]");if(!checkbox.checked)checkbox.click();})()');await submit();await waitFor('document.querySelector("[role=status]")');
 await navigate('/shop/staff','[name=role]');await screen('Shop staff');
 for(const role of ['cashier','storekeeper']){for(const [field,value] of Object.entries({name:`Browser ${role}`,email:`${role}-browser@example.test`,current_password:'Owner-Browser-123'})){await fill(`form [name=${field}]`,value);}await evaluate(`(()=>{const select=document.querySelector('[name=role]');select.value='${role}';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);await submit();await waitFor(`document.body.innerText.includes('${role}-browser@example.test')`);await message(`${role}-browser@example.test`,'resetUrl');await waitFor('document.querySelector("form [name=current_password]").value===""');}
 assert.equal(await api(`/shop/staff/${fixture.foreign_staff_id}`,'PATCH',{name:'Forbidden',role:'cashier',is_active:true,current_password:'Owner-Browser-123'}),404);
 assert.equal(await api('/shop/staff','POST',{name:'Escalation',email:'escalation@example.test',role:'super_admin',current_password:'Owner-Browser-123'}),422);
 assert.equal(await api('/shop/staff','POST',{name:'Over quota',email:'quota@example.test',role:'cashier',current_password:'Owner-Browser-123'}),409);
 if(process.env.ETHIONEXT_BROWSER_ARTIFACTS){await mkdir(process.env.ETHIONEXT_BROWSER_ARTIFACTS,{recursive:true});const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});await writeFile(`${process.env.ETHIONEXT_BROWSER_ARTIFACTS}/staff.png`,Buffer.from(shot.data,'base64'));}
 await logout();
 for(const role of ['cashier','storekeeper']){const email=`${role}-browser@example.test`;await accept(email,'Staff-Browser-123');await login(email,'Staff-Browser-123');await verify(email);await navigate('/shop','h1');assert.equal(await api('/shop/settings'),403);assert.equal(await api('/shop/staff'),403);assert.equal(await evaluate('!!document.querySelector("header nav a[href$=\\\"/shop/staff\\\"]")'),false);await logout();}
 await login('platform-browser@example.test','Platform-Browser-123');await navigate(detailPath,'button[value=suspended]');
 await evaluate(`(()=>{const button=document.querySelector('button[value=suspended]');button.closest('details').open=true;const input=button.form.querySelector('[name=current_password]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(input,'Platform-Browser-123');input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
 await evaluate('(()=>{const button=document.querySelector("button[value=suspended]");button.form.requestSubmit(button);})()');await waitFor('!document.querySelector("button[value=suspended]")');await logout();
 await login('owner-browser@example.test','Owner-Browser-123');assert.equal(await api('/shop'),403);assert.equal(await evaluate('document.body.innerText.includes("Shop access is suspended")'),true);
 await logout();await login('platform-browser@example.test','Platform-Browser-123');
 await navigate('/platform/shops','[name=q]');await fill('[name=q]','Browser published shop');
 await evaluate("document.querySelector('[name=status]').value='suspended';document.querySelector('[name=q]').form.requestSubmit()");
 await waitFor('location.search.includes("status=suspended") && document.querySelectorAll("main li a").length===1');
 await evaluate('document.querySelector("main li a").click()');await waitFor('document.querySelector("button[value=active]")');
 assert.ok(await evaluate('document.body.innerText.includes("Owner verified and enabled") && !document.body.innerText.includes("Accepted · Pending")'));
 await evaluate("document.querySelector('button[value=active]').closest('details').open=true");
 await fill('form:has(button[value=active]) [name=current_password]','Platform-Browser-123');
 await evaluate('document.querySelector("button[value=active]").click()');await waitFor('!document.querySelector("button[value=active]") && document.querySelector("button[value=suspended]")');
 const historyLength=await evaluate('document.querySelectorAll("main ol li").length');
 await evaluate("const plans=document.querySelector('[name=plan_id]');plans.closest('details').open=true;const other=[...plans.options].find(o=>o.value && o.value!==plans.value);if(!other)throw Error('Missing alternate plan fixture');plans.value=other.value;plans.dispatchEvent(new Event('change',{bubbles:true}));");
 await fill('form:has([name=plan_id]) [name=current_password]','Platform-Browser-123');await submit('form:has([name=plan_id])');
 await waitFor(`document.querySelector("main [role=status]") && document.querySelectorAll("main ol li").length > ${historyLength}`);
 assert.deepEqual(exceptions,[]);
 if(process.env.ETHIONEXT_BROWSER_ARTIFACTS){await mkdir(process.env.ETHIONEXT_BROWSER_ARTIFACTS,{recursive:true});const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});await writeFile(`${process.env.ETHIONEXT_BROWSER_ARTIFACTS}/onboarding-final.png`,Buffer.from(shot.data,'base64'));}
 console.log(JSON.stringify({screens,widths:[320,360,390,768,1440],languages:['en','am','om'],ownerInvitation:'accepted and verified',activation:'passed',settings:'saved',staff:['cashier','storekeeper'],crossTenant:404,roleEscalation:422,overQuota:409,suspension:403,reactivation:'passed',javascriptExceptions:exceptions},null,2));
}finally{socket.close();}
