import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir } from 'node:fs/promises';

const endpoint = process.env.CDP_ENDPOINT || 'http://127.0.0.1:19224';
const url = process.env.ETHIONEXT_BROWSER_URL || 'http://127.0.0.1:18093';
const root = process.env.ETHIONEXT_BROWSER_RUNTIME;
assert.match(root || '', /^\/tmp\/ethionext-phase3-[a-zA-Z0-9_]+$/);
for (const address of [endpoint, url]) assert.equal(new URL(address).hostname, '127.0.0.1');
await mkdir(`${root}/screenshots`, { recursive: true });
const fixture = JSON.parse(await readFile(`${root}/browser-info.json`, 'utf8'));
const target = await (await fetch(`${endpoint}/json/new?about:blank`, { method: 'PUT' })).json();
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
const pending = new Map(), exceptions = [], screens = [];
let sequence = 0, loads = 0;
socket.onmessage = event => {
    const message = JSON.parse(event.data);
    if (message.method === 'Page.loadEventFired') loads++;
    if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails.exception?.description || message.params.exceptionDetails.text);
    if (message.method === 'Runtime.consoleAPICalled' && message.params.type === 'error') exceptions.push('console.error');
    if (pending.has(message.id)) {
        const task = pending.get(message.id); pending.delete(message.id);
        message.error ? task.reject(new Error(message.error.message)) : task.resolve(message.result);
    }
};
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)); }, 15000);
    pending.set(id, { resolve: result => { clearTimeout(timer); resolve(result); }, reject: error => { clearTimeout(timer); reject(error); } });
    socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    assert.ok(!result.exceptionDetails, result.exceptionDetails?.text);
    return result.result.value;
};
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
async function waitFor(expression) {
    for (let i = 0; i < 120; i++) { if (await evaluate(`!!(${expression})`)) return; await pause(100); }
    throw new Error(`Browser condition timed out: ${expression}`);
}
async function navigate(path, selector) {
    const before = loads;
    await send('Page.navigate', { url: path.startsWith('http') ? path : url + path });
    for (let i = 0; i < 100 && loads === before; i++) await pause(100);
    assert.ok(loads > before, `Navigation failed: ${path}`);
    await waitFor(`document.querySelector(${JSON.stringify(selector)})`);
}
const click = selector => evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`);
const fill = (selector, value) => evaluate(`(()=>{const input=document.querySelector(${JSON.stringify(selector)});Object.getOwnPropertyDescriptor(input.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:HTMLInputElement.prototype,'value').set.call(input,${JSON.stringify(value)});input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
const submit = selector => evaluate(`document.querySelector(${JSON.stringify(selector || 'main form')}).requestSubmit()`);
async function attach(selector, path) {
    const document = await send('DOM.getDocument');
    const node = await send('DOM.querySelector', { nodeId: document.root.nodeId, selector });
    await send('DOM.setFileInputFiles', { nodeId: node.nodeId, files: [path] });
}
async function screen(name) {
    for (const width of [360, 768, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: false }); await pause(80);
        assert.equal(await evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth'), true, `${name}: overflow at ${width}`);
        if (['Receipt preview', 'Posted receipt', 'Stock overview'].includes(name) && [360, 1440].includes(width)) {
            const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
            await writeFile(`${root}/screenshots/${name.toLowerCase().replaceAll(' ', '-')}-${width}.png`, Buffer.from(screenshot.data, 'base64'));
        }
    }
    for (const locale of ['am', 'om', 'en']) {
        await evaluate(`(()=>{const select=document.querySelector('header select');select.value='${locale}';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
        await waitFor(`document.documentElement.lang==='${locale}'`);
        assert.equal(await evaluate('/catalogui\\.|adminui\\.|authui\\.|inventory\\./.test(document.body.innerText)'), false, `${name}: untranslated keys in ${locale}`);
    }
    screens.push(name);
}
async function api(path) { return evaluate(`fetch(${JSON.stringify(path)},{headers:{Accept:'application/json'}}).then(r=>r.status)`); }
async function login(email, password) {
    await navigate('/login', '[name=password]'); await fill('[name=email]', email); await fill('[name=password]', password); await submit('form'); await waitFor('location.pathname==="/account"');
}
const inventory = JSON.parse(await readFile(`${root}/inventory-info.json`, 'utf8'));
const select = (selector, value) => evaluate(`(()=>{const input=document.querySelector(${JSON.stringify(selector)});input.value=${JSON.stringify(String(value))};input.dispatchEvent(new Event('change',{bubbles:true}));})()`);
try {
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.clearBrowserCookies');
    await login('catalog-owner@example.test', 'Catalog-Owner-123');
    await navigate('/shop/receipts/create', '[name=supplier_id]'); await screen('Receiving form');
    await select('[name=supplier_id]', inventory.supplier);
    await select('[name="lines.0.product_id"]', inventory.products[0]);
    await fill('[name="lines.0.quantity"]', '1.5'); await fill('[name="lines.0.unit_purchase_cost"]', '10.0000');
    await submit('main form'); await waitFor('document.querySelector("[role=alert]")');
    assert.equal(await evaluate('location.pathname'), '/shop/receipts/create');
    await fill('[name="lines.0.quantity"]', '2');
    await evaluate(`Array.from(document.querySelectorAll('main button')).find(button=>button.innerText==='Add product').click()`);
    await waitFor('document.querySelector("[name=\\\"lines.1.product_id\\\"]")');
    await select('[name="lines.1.product_id"]', inventory.products[1]);
    await fill('[name="lines.1.quantity"]', '0.125'); await fill('[name="lines.1.unit_purchase_cost"]', '80.0000');
    await select('[name="lines.1.stock_status"]', 'quarantined');
    await fill('[name=transport_total]', '0.01'); await fill('[name=labor_total]', '0.02');
    await fill('[name=reference_no]', 'BROWSER-RECEIPT');
    await submit('main form'); await waitFor('location.pathname.startsWith("/shop/receipts/") && Number.isInteger(Number(location.pathname.split("/").at(-1)))');
    const receiptPath = await evaluate('location.pathname');
    await screen('Receipt preview');
    assert.equal(await evaluate('document.querySelector("main").innerText.includes("30.0300")'), true);
    await evaluate(`Array.from(document.querySelectorAll('main button')).find(button=>button.innerText==='Post receipt').click()`);
    await waitFor('document.querySelector("dialog[open]")');
    await submit('dialog[open] form'); await waitFor('!document.querySelector("dialog[open]") && !Array.from(document.querySelectorAll("main button")).some(b=>b.innerText==="Post receipt")');
    await screen('Posted receipt');
    await navigate('/shop/inventory', 'table'); await screen('Stock overview');
    await navigate(`/shop/inventory/${inventory.products[1]}`, 'table'); await screen('Batch breakdown');
    assert.equal(await evaluate('document.querySelector("main").innerText.includes("0.125")'), true);
    await navigate('/shop/stock-movements', 'table'); await screen('Stock movements');
    await navigate('/shop/stock-counts', '[name=products]');
    await click(`[name=products][value="${inventory.products[0]}"]`); await submit('main form');
    await waitFor('location.pathname.startsWith("/shop/stock-counts/") && Number.isInteger(Number(location.pathname.split("/").at(-1)))'); await screen('Count draft');
    await fill('main input[name^="actual."]', '3'); await submit('main form');
    await waitFor('Array.from(document.querySelectorAll("main button")).some(b=>b.innerText.startsWith("Record review"))');
    await screen('Count submitted'); await submit('main form:last-of-type');
    await waitFor('document.querySelector("main").innerText.includes("Reviewed — not posted")'); await screen('Count reviewed');
    await navigate(`/shop/inventory/${inventory.products[0]}`, 'table');
    assert.equal(await evaluate('document.querySelector("tbody tr td:nth-child(3)").innerText'), '2');
    await click('header nav button'); await waitFor('location.pathname==="/"');
    await login('catalog-cashier@example.test', 'Catalog-Cashier-123');
    await navigate(`/shop/inventory/${inventory.products[0]}`, 'table'); await screen('Cashier stock');
    assert.equal(await api(receiptPath), 403);
    assert.equal(await api('/shop/receipts/create'), 403);
    assert.equal(await api('/shop/stock-counts'), 403);
    assert.equal(await evaluate('/Purchase value|Transport \(ETB\)|Labor \(ETB\)/.test(document.querySelector("main").innerText)'), false);
    assert.deepEqual(exceptions, []);
    console.log(JSON.stringify({ screens, widths: [360,768,1440], languages: ['en','am','om'], receipt: 'draft, exact preview, confirmed post', count: 'snapshot, submit, review without stock change', cashier: 'cost and receiving restrictions verified', javascriptExceptions: exceptions }, null, 2));
} catch (error) {
    console.error(JSON.stringify({ failed: error.message, exceptions, alerts: await evaluate('Array.from(document.querySelectorAll("[role=alert]")).map(e=>e.innerText)') }));
    throw error;
} finally {
    socket.close();
    await (await fetch(`${endpoint}/json/close/${target.id}`)).text();
}
