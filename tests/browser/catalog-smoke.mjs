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
        if (['Shop portal', 'Product detail', 'CSV preview'].includes(name) && [360, 1440].includes(width)) {
            const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
            await writeFile(`${root}/screenshots/${name.toLowerCase().replaceAll(' ', '-')}-${width}.png`, Buffer.from(screenshot.data, 'base64'));
        }
    }
    for (const locale of ['am', 'om', 'en']) {
        await evaluate(`(()=>{const select=document.querySelector('header select');select.value='${locale}';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
        await waitFor(`document.documentElement.lang==='${locale}'`);
        assert.equal(await evaluate('/catalogui\\.|adminui\\.|authui\\./.test(document.body.innerText)'), false, `${name}: untranslated keys in ${locale}`);
    }
    screens.push(name);
}
async function api(path) { return evaluate(`fetch(${JSON.stringify(path)},{headers:{Accept:'application/json'}}).then(r=>r.status)`); }
async function login(email, password) {
    await navigate('/login', '[name=password]'); await fill('[name=email]', email); await fill('[name=password]', password); await submit('form'); await waitFor('location.pathname==="/account"');
}
try {
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.clearBrowserCookies');
    await login('catalog-owner@example.test', 'Catalog-Owner-123');
    await navigate('/shop', 'main h1'); await screen('Shop portal');
    await send('Emulation.setDeviceMetricsOverride', { width: 360, height: 900, deviceScaleFactor: 1, mobile: false });
    await click('[aria-controls=portal-drawer]'); await waitFor('document.querySelector("#portal-drawer").open');
    assert.equal(await evaluate('document.querySelector("#portal-drawer").contains(document.activeElement)'), true);
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await waitFor('!document.querySelector("#portal-drawer").open');
    await navigate('/shop/categories', 'main h1'); await screen('Categories');
    await click('main section > button'); await waitFor('document.querySelector("dialog[open] [name=name]")');
    await fill('dialog[open] [name=name]', 'Browser Category'); await fill('dialog[open] [name=description]', 'Catalog category description'); await submit('dialog[open] form');
    await waitFor('!document.querySelector("dialog[open]") && document.body.innerText.includes("Browser Category")');
    await evaluate(`Array.from(document.querySelectorAll('article button')).find(b=>b.innerText==='Edit').click()`);
    await fill('dialog[open] [name=name]', 'Browser Category Updated'); await submit('dialog[open] form'); await waitFor('!document.querySelector("dialog[open]") && document.body.innerText.includes("Browser Category Updated")');
    await navigate('/shop/suppliers', 'main h1'); await screen('Suppliers');
    await click('main section > button'); await waitFor('document.querySelector("dialog[open] [name=name]")');
    await fill('dialog[open] [name=name]', 'Browser Supplier'); await fill('dialog[open] [name=email]', 'supplier-ui@example.test'); await submit('dialog[open] form'); await waitFor('!document.querySelector("dialog[open]") && document.body.innerText.includes("Browser Supplier")');
    await navigate('/shop/products/create', '[name=sku]'); await screen('Create product');
    await fill('[name=name]', 'Browser Catalog Product'); await fill('[name=sku]', 'BROWSER-SKU'); await fill('[name=barcode]', 'BROWSER-BARCODE'); await fill('[name=selling_price]', '-1'); await submit(); await waitFor('document.querySelector("[role=alert]")');
    await fill('[name=selling_price]', '89.25'); await evaluate(`(()=>{const input=document.querySelector('[name=is_published_publicly]');input.click();})()`); await submit();
    await waitFor('document.querySelector("[name=image]") && !document.querySelector("[name=sku]")');
    const productPath = await evaluate('location.pathname'); await screen('Product detail');
    await attach('[name=image]', `${root}/test-image.png`); await submit('form:has([name=image])'); await waitFor('document.querySelector("main img")?.complete && document.querySelector("main img").naturalWidth>0');
    assert.equal(await evaluate('document.querySelector("main img").naturalWidth'), 2);
    await navigate(`${productPath}/edit`, '[name=sku]'); await screen('Edit product'); await fill('[name=name]', 'Browser Catalog Product Updated'); await submit(); await waitFor('!document.querySelector("[name=sku]") && document.body.innerText.includes("Browser Catalog Product Updated")');
    await navigate('/shop/products', 'table'); await screen('Product list'); await fill('[name=search]', 'BROWSER-SKU'); await submit(); await waitFor('location.search.includes("search=BROWSER-SKU")'); assert.equal(await evaluate('document.querySelectorAll("tbody tr").length'), 1);
    await navigate('/shop/catalog-imports', '[name=file]'); await screen('CSV import');
    await writeFile(`${root}/catalog-ui.csv`, 'sku,barcode,category_slug,name,description,unit,selling_price\nBROWSER-CSV,,,Browser CSV Product,Metadata only,pcs,12.34\n');
    await attach('[name=file]', `${root}/catalog-ui.csv`); await submit(); await waitFor('document.querySelector("[name=confirm]")'); await screen('CSV preview'); await click('[name=confirm]'); await submit('main section section form'); await waitFor('document.body.innerText.includes("Import completed.")');
    assert.equal(await api(`/shop/products/${fixture.foreign_product_id}`), 404);
    await navigate(productPath, '[name=image]');
    await evaluate(`Array.from(document.querySelectorAll('main button')).find(b=>b.innerText==='Archive').click()`); await waitFor('document.querySelector("dialog[open]")'); await submit('dialog[open] form'); await waitFor('!document.querySelector("dialog[open]") && !document.querySelector("[name=image]")');
    await navigate('/', '#directory'); assert.equal(await evaluate('document.querySelector("#directory").innerText.includes("Browser Catalog Product Updated")'), false);
    await navigate(productPath, 'main h1'); await evaluate(`Array.from(document.querySelectorAll('main button')).find(b=>b.innerText==='Restore').click()`); await waitFor('document.querySelector("dialog[open]")'); await submit('dialog[open] form'); await waitFor('document.querySelector("[name=image]")');
    await click('header nav button'); await waitFor('location.pathname==="/"');
    await login('catalog-cashier@example.test', 'Catalog-Cashier-123'); await navigate('/shop/products', 'table'); await screen('Cashier catalog');
    assert.equal(await api('/shop/suppliers'), 403); assert.equal(await api('/shop/products/create'), 403); assert.equal(await api('/shop/catalog-imports'), 403);
    assert.equal(await evaluate('document.querySelectorAll("aside a[href$=\\\"/shop/suppliers\\\"]").length'), 0);
    assert.equal(await evaluate('document.body.innerText.includes("Create product")'), false);
    assert.deepEqual(exceptions, []);
    await mkdir(`${root}/screenshots`, { recursive: true });
    const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
    await writeFile(`${root}/screenshots/catalog-cashier.png`, Buffer.from(shot.data, 'base64'));
    console.log(JSON.stringify({ screens, widths: [360, 768, 1440], languages: ['en', 'am', 'om'], mobileDrawer: 'focus and Escape verified', catalog: 'created, edited, archived, restored', media: 'uploaded, decoded and rendered', csv: 'previewed and committed', tenantDenial: 404, cashierRestrictions: 403, javascriptExceptions: exceptions }, null, 2));
} catch (error) {
    console.error(JSON.stringify({ failed: error.message, exceptions, alerts: await evaluate('Array.from(document.querySelectorAll("[role=alert]")).map(e=>e.innerText)') }));
    throw error;
} finally {
    socket.close();
    await (await fetch(`${endpoint}/json/close/${target.id}`)).text();
}
