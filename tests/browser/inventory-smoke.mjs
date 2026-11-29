import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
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
    for (let i = 0; i < 120; i++) { if (await evaluate(`!!(document.body && (${expression}))`)) return; await pause(100); }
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
    for (const width of [320, 360, 390, 768, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: false }); await pause(80);
        assert.equal(await evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth'), true, `${name}: overflow at ${width}`);
        if (['Receipt preview', 'Posted receipt', 'Stock overview', 'Cash checkout','Sales receipt','Return approval','Owner reports'].includes(name) && [360, 1440].includes(width)) {
            const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
            await writeFile(`${root}/screenshots/${name.toLowerCase().replaceAll(' ', '-')}-${width}.png`, Buffer.from(screenshot.data, 'base64'));
        }
    }
    await send('Emulation.setDeviceMetricsOverride', { width: 360, height: 800, deviceScaleFactor: 1, mobile: true });
    for (const locale of ['am', 'om', 'en']) {
        await evaluate(`(()=>{const select=document.querySelector('header select');select.value='${locale}';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
        await waitFor(`document.documentElement.lang==='${locale}'`);
        assert.equal(await evaluate('/catalogui\\.|adminui\\.|retail\\.|authui\\.|inventory\\./.test(document.body.innerText)'), false, `${name}: untranslated keys in ${locale}`);
    }
    screens.push(name);
}
async function api(path) { return evaluate(`fetch(${JSON.stringify(path)},{headers:{Accept:'application/json'}}).then(r=>r.status)`); }
async function jsonPost(path, payload) {
    return evaluate(`fetch(${JSON.stringify(path)}, {method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-XSRF-TOKEN':decodeURIComponent(document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN=')).slice(11))},body:JSON.stringify(${JSON.stringify(payload)})}).then(r=>r.status)`);
}
async function login(email, password) {
    await navigate('/login', '[name=password]'); await fill('[name=email]', email); await fill('[name=password]', password); await submit('form'); await waitFor('location.pathname==="/shop"');
}
const inventory = JSON.parse(await readFile(`${root}/inventory-info.json`, 'utf8'));
const select = async (selector, value) => {
    await waitFor(`document.querySelector(${JSON.stringify(selector)})?.querySelector('option[value="${value}"]')`);
    return evaluate(`(()=>{const input=document.querySelector(${JSON.stringify(selector)});input.value=${JSON.stringify(String(value))};input.dispatchEvent(new Event('change',{bubbles:true}));})()`);
};
try {
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.clearBrowserCookies');
    await login('catalog-owner@example.test', 'Catalog-Owner-123');
    await navigate('/shop/inventory', 'main nav a[href$="/receipts/create"]');
    await click('main nav a[href$="/receipts/create"]'); await waitFor('document.querySelector("[name=supplier_id]")'); await screen('Receiving form');
    await select('[name=supplier_id]', inventory.supplier);
    await select('[name="lines.0.product_id"]', inventory.products[0]);
    await fill('[name="lines.0.quantity"]', '1.5'); await fill('[name="lines.0.unit_purchase_cost"]', '10.0000');
    await submit('main form'); await waitFor('document.querySelector("[role=alert]")');
    assert.equal(await evaluate('location.pathname'), '/shop/receipts/create');
    await fill('[name="lines.0.quantity"]', '2');
    await evaluate(`Array.from(document.querySelectorAll('main button')).find(button=>button.innerText==='Add product').click()`);
    await waitFor('document.querySelector("[name=\\\"lines.1.product_id\\\"]")');
    await fill('[name="lines.1.product_id_query"]', 'CODE-KG');
    await select('[name="lines.1.product_id"]', inventory.products[1]);
    await fill('[name="lines.1.quantity"]', '0.125'); await fill('[name="lines.1.unit_purchase_cost"]', '80.0000');
    await select('[name="lines.1.stock_status"]', 'quarantined');
    await fill('[name=transport_total]', '0.01'); await fill('[name=labor_total]', '0.02');
    await fill('[name=reference_no]', 'BROWSER-RECEIPT');
    await submit('main form'); await waitFor('location.pathname.startsWith("/shop/receipts/") && Number.isInteger(Number(location.pathname.split("/").at(-1)))');
    const receiptPath = await evaluate('location.pathname');
    await click('main a[href$="/edit"]'); await waitFor('document.querySelector("[name=received_date]")');
    await fill('[name="lines.0.quantity"]','3');
    await submit('main form'); await waitFor('location.pathname === ' + JSON.stringify(receiptPath));
    await screen('Receipt preview');
    assert.equal(await evaluate('document.querySelector("main").innerText.includes("40.0300")'), true);
    await evaluate(`Array.from(document.querySelectorAll('main button')).find(button=>button.innerText==='Post receipt').click()`);
    await waitFor('document.querySelector("dialog[open]")');
    await submit('dialog[open] form'); await waitFor('!document.querySelector("dialog[open]") && !Array.from(document.querySelectorAll("main button")).some(b=>b.innerText==="Post receipt")');
    await screen('Posted receipt');
    await navigate('/shop/receipts/create','[name=supplier_id]');
    await select('[name=supplier_id]',inventory.supplier);
    await select('[name="lines.0.product_id"]',inventory.products[0]);
    await fill('[name="lines.0.quantity"]','5'); await fill('[name="lines.0.unit_purchase_cost"]','1');
    await submit("main form"); await waitFor("document.querySelector('main a[href$=edit]')");
    await evaluate(`[...document.querySelectorAll('main button')].find(b=>b.innerText==='Cancel draft').click()`);
    await submit('dialog[open] form'); await waitFor('document.body.innerText.includes("Cancelled · Stock unchanged")');

    await navigate('/shop/inventory', 'table'); await screen('Stock overview');
    await navigate(`/shop/inventory/${inventory.products[1]}`, 'table'); await screen('Batch breakdown');
    assert.equal(await evaluate('document.querySelector("main").innerText.includes("0.125")'), true);
    await navigate('/shop/stock-movements', 'table'); await screen('Stock movements');
    await navigate('/shop/stock-counts', '[name=products]');
    await click(`[name=products][value="${inventory.products[0]}"]`); await submit('main form');
    await waitFor('location.pathname.startsWith("/shop/stock-counts/") && Number.isInteger(Number(location.pathname.split("/").at(-1)))'); await screen('Count draft');
    await fill('main input[name^="actual."]', '4'); await submit('main form');
    await waitFor('Array.from(document.querySelectorAll("main button")).some(b=>b.innerText.startsWith("Record review"))');
    await screen('Count submitted');
    const ownerCount = await evaluate('location.pathname');
    assert.equal(await jsonPost(ownerCount + '/review', { lock_version: 2 }), 200);
    await submit('main form:last-of-type');
    await waitFor('document.querySelector("[role=alert]")');
    assert.equal(await evaluate('location.pathname'), ownerCount);
    assert.match(await evaluate('document.querySelector("[role=alert]").innerText'), /changed|Reload/i);
    await screen('Stale count review');
    await waitFor('document.querySelector("main").innerText.includes("Reviewed — not posted")'); await screen('Count reviewed');
    await navigate(`/shop/inventory/${inventory.products[0]}`, 'table');
    assert.equal(await evaluate('document.querySelector("tbody tr td:nth-child(3)").innerText'), '3');
    await click('header nav button'); await waitFor('location.pathname==="/"');
    await login('inventory-storekeeper@example.test', 'Inventory-Storekeeper-123');
    assert.equal(await api('/shop/staff'), 403);
    const conflictReceipt = `/shop/receipts/${inventory.conflict_receipt}`;
    await navigate(conflictReceipt, 'main table');
    // A second tab posts successfully; this tab still holds the previous draft version.
    assert.equal(await jsonPost(conflictReceipt + '/post', { operation_key: crypto.randomUUID(), lock_version: 1, confirmed: true }), 200);
    await evaluate(`Array.from(document.querySelectorAll('main button')).find(b=>b.innerText==='Post receipt').click()`);
    await waitFor('document.querySelector("dialog[open]")'); await submit('dialog[open] form');
    await waitFor('document.querySelector("[role=alert]") && !document.querySelector("dialog[open]")');
    assert.equal(await evaluate('location.pathname'), conflictReceipt);
    assert.match(await evaluate('document.querySelector("[role=alert]").innerText'), /changed|Reload/i);
    assert.equal(await evaluate('!!document.querySelector("main [role=status]")'), false);
    await waitFor('document.activeElement?.getAttribute("role")==="alert"');
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
    assert.equal(await evaluate('document.activeElement?.getAttribute("role")==="alert"'), false);
    await screen('Storekeeper receipt conflict');
    await navigate('/shop/stock-counts', '[name=products]');
    await click(`[name=products][value="${inventory.products[0]}"]`); await submit('main form');
    await waitFor(`document.querySelector(${JSON.stringify('main input[name^="actual."]')})`);
    const keeperCount = await evaluate('location.pathname');
    const countLine = await evaluate(`Number(document.querySelector(${JSON.stringify('main input[name^="actual."]')}).name.split('.')[1])`);
    assert.equal(await jsonPost(keeperCount + '/submit', { lock_version: 1, lines: [{ id: countLine, actual: '3' }] }), 200);
    await fill('main input[name^="actual."]', '4'); await submit('main form');
    await waitFor('document.querySelector("[role=alert]")');
    assert.equal(await evaluate('location.pathname'), keeperCount);
    assert.match(await evaluate('document.querySelector("[role=alert]").innerText'), /changed|Reload/i);
    await screen('Storekeeper stale count');
    await navigate('/shop/receipts/create', '[name=supplier_id]');
    await select('[name=supplier_id]', inventory.supplier);
    await select('[name="lines.0.product_id"]', inventory.products[0]);
    await fill('[name="lines.0.quantity"]', '1'); await fill('[name="lines.0.unit_purchase_cost"]', '10');
    // Exhaust the real per-account limiter with invalid requests which cannot mutate stock.
    let limited = false;
    for (let i = 0; i < 21; i++) {
        const status = await jsonPost('/shop/receipts', {});
        assert.ok([422, 429].includes(status));
        if (status === 429) { limited = true; break; }
    }
    assert.equal(limited, true);
    await submit('main form'); await waitFor('document.querySelector("[role=alert]")');
    assert.equal(await evaluate('location.pathname'), '/shop/receipts/create');
    assert.match(await evaluate('document.querySelector("[role=alert]").innerText'), /seconds/);
    await waitFor('document.activeElement?.getAttribute("role")==="alert"');
    await screen('Storekeeper receiving throttle');
    await click('header nav button'); await waitFor('location.pathname==="/"');
    await login('catalog-cashier@example.test', 'Catalog-Cashier-123');
    await navigate(`/shop/inventory/${inventory.products[0]}`, 'table'); await screen('Cashier stock');
    assert.equal(await api(receiptPath), 403);
    assert.equal(await api('/shop/receipts/create'), 403);
    assert.equal(await api('/shop/stock-counts'), 403);
    assert.equal(await evaluate('/Purchase value|Transport \(ETB\)|Labor \(ETB\)/.test(document.querySelector("main").innerText)'), false);
    await send('Network.clearBrowserCookies');
    await login('cash-owner@example.test','Retail-Owner-123');
    const counter=JSON.parse(await readFile(root+'/cash-fixture.json','utf8'));
    if (process.env.ETHIONEXT_LABEL_ORIGIN) {
        await navigate('/shop/products/'+counter.product+'/label','article svg');
        const {data}=await send('Page.printToPDF',{printBackground:true,displayHeaderFooter:false,preferCSSPageSize:true,scale:1});
        const file=root+'/screenshots/counter-label';
        await writeFile(file+'.pdf',Buffer.from(data,'base64'));
        execFileSync('pdftoppm',['-r','200','-png',file+'.pdf',file]);
        const destination=execFileSync('zbarimg',['--quiet','--raw',file+'-1.png'],{encoding:'utf8'}).trim();
        assert.equal(destination,process.env.ETHIONEXT_LABEL_ORIGIN+'/shops/'+counter.tenant+'/products/'+counter.product);
        const anonymous=await fetch(destination);
        assert.equal(anonymous.status,200);
        assert.match(await anonymous.text(),/Counter coffee/);
    }
    for (const draft of counter.drafts) {
        assert.equal(await jsonPost('/shop/receipts/'+draft+'/post',{operation_key:randomUUID(),confirmed:true,lock_version:1}),200);
    }
    await navigate('/shop/customers','details');
    await evaluate('document.querySelector("main details").open=true'); await fill('input[name=name]','Synthetic counter customer'); await submit('form:has([name=name])');
    await waitFor('document.body.innerText.includes("Synthetic counter customer")');
    await screen('Customers');
    await navigate('/shop/sales','main input[name=name]');
    await fill('main input[name=name]','Coffee counter'); await submit('form:has([name=name])');
    await waitFor('document.querySelector("select[name=till]")');
    await fill('form:has([name=till]) [name=amount]','100'); await submit('form:has([name=till])');
    await waitFor('document.querySelector("[name=product_id_query]")');
    async function loseConfirmation(path) {
        await evaluate(`(() => {
            const original = window.fetch;
            window.fetch = async (...args) => {
                const response = await original(...args);
                if (args[0] === ${JSON.stringify(path)} && JSON.parse(args[1].body || '{}').ticket && response.ok) {
                    window.fetch = original;
                    throw new TypeError('Synthetic lost confirmation');
                }
                return response;
            };
        })()`);
    }
    const postingReferences = new Set();
    async function recoverMoney(page, selector) {
        await waitFor('document.body.innerText.includes("Check submission status")');
        await navigate(page, selector);
        await evaluate("[...document.querySelectorAll('main button')].find(b=>b.textContent==='Check submission status').click()");
        await waitFor('document.body.innerText.includes("Do not repeat the cash movement") && !document.body.innerText.includes("Check submission status")');
        const reference = await evaluate("document.querySelector('main [role=status]').textContent.match(/Posting reference #(\\d+)/)?.[1] ?? document.querySelector('main').innerText.match(/Posting reference #(\\d+)/)?.[1]");
        assert.ok(reference && !postingReferences.has(reference), 'Each recovered movement must show its own posting reference.');
        postingReferences.add(reference);
    }
    for (const [kind, label] of [['cash.in','Paid in'], ['cash.out','Paid out']]) {
        await evaluate(`var movement=[...document.querySelectorAll('main form')].find(f=>f.querySelector('button')?.textContent===${JSON.stringify(label)});movement.closest('details').open=true;movement.id='test-movement'`);
        await fill('#test-movement [name=amount]', '10'); await fill('#test-movement [name=reason]', 'Float exchange');
        await loseConfirmation('/shop/sales/drawer/'+kind); await submit('#test-movement');
        await recoverMoney('/shop/sales','[name=product_id_query]');
    }
    await fill('[name=product_id_query]','POS-12345');
    await waitFor('document.querySelector("[name=product_id] option:nth-child(2)")?.textContent.includes("Counter coffee")');
    await select('[name=product_id]',await evaluate('document.querySelector("[name=product_id] option:nth-child(2)").value'));
    await fill('article input[inputmode=decimal]','3');
    await evaluate("document.querySelector('details:has([name=customer_id_query])').open=true");
    await fill('[name=customer_id_query]','Synthetic counter customer');
    await waitFor('document.querySelector("[name=customer_id] option:nth-child(2)")?.textContent.includes("Synthetic counter customer")');
    await select('[name=customer_id]',await evaluate('document.querySelector("[name=customer_id] option:nth-child(2)").value'));
    const button = text => evaluate(`[...document.querySelectorAll('main button')].find(b=>b.textContent===${JSON.stringify(text)}).click()`);
    await button('Review total'); await waitFor('document.querySelector("[name=tender]")');
    assert.equal(await evaluate('document.querySelector("#checkout-summary").innerText.includes("300.00 ETB")'),true);
    await screen('Cash checkout'); await fill('[name=tender]','350'); await button('Complete cash sale');
    await waitFor('document.querySelector("#cash-receipt")');
    assert.ok(await evaluate('document.body.innerText.includes("50.00 ETB") && document.body.innerText.includes("300.00 ETB")'));
    await screen('Sales receipt');
    const returnUrl=await evaluate("document.querySelector('a[href*=\"/shop/returns?reference=\"]').href");
    await navigate('/shop/settings/returns','[name=mode]');
    await evaluate("document.querySelectorAll('main input[type=radio]')[1].click()");
    await click('main input[type=checkbox]');
    await submit('main form'); await waitFor('document.querySelector("main [role=status]")');
    await send('Network.clearBrowserCookies');
    await login('counter-returns@example.test','Counter-Returns-123');
    await navigate('/shop/returns','[name=reference]');
    await fill('[name=reference]', new URL(returnUrl).searchParams.get('reference'));
    await submit('form:has([name=reference])');
    await waitFor('document.querySelector("[name=evidence]")');
    await fill('main fieldset input[inputmode=decimal]','1');
    await evaluate("var selectDisposition=[...document.querySelectorAll('main select')].find(s=>[...s.options].some(o=>o.value==='resellable'));selectDisposition.value='resellable';selectDisposition.dispatchEvent(new Event('change',{bubbles:true}))");
    await fill('[name=reason]','Shelf return'); await fill('[name=evidence]','Inspected sealed coffee');
    await select('select[name=session]',await evaluate('document.querySelector("select[name=session] option:nth-child(2)").value'));
    await submit('form:has([name=evidence])'); await waitFor('document.body.innerText.includes("Awaiting approval")');
    await button('Approve this proposal'); await waitFor('document.body.innerText.includes("Post return and settle refund")');
    assert.ok(await evaluate('document.querySelector("main").innerText.includes("Refund drawer · Coffee counter")'));
    await screen('Return approval'); await button('Post return and settle refund');
    await waitFor('document.body.innerText.includes("Return posted")');
    assert.ok(await evaluate("document.querySelector('main').innerText.includes('Approved by · Counter shopkeeper')"));
    await send('Network.clearBrowserCookies');
    await login('cash-owner@example.test','Retail-Owner-123');
    await navigate('/shop/sales','main details');
    await evaluate("[...document.querySelectorAll('main details')].find(d=>d.querySelector('summary').innerText.includes('300.00')).open=true");
    await evaluate("var closeForm=[...document.querySelectorAll('main form')].find(f=>f.querySelector('button').textContent==='Close till');closeForm.id='closing-form'");
    await fill('#closing-form [name=amount]','300'); await submit('#closing-form');
    await waitFor('document.body.innerText.includes("Till closed") && !document.querySelector("[name=product_id_query]")');
    await navigate('/shop/expenses','[name=title]');
    await fill('[name=title]','Synthetic paper bags'); await fill('form:has([name=title]) [name=reason]','Counter supplies');
    await fill('form:has([name=title]) [name=amount]','15.25'); await loseConfirmation('/shop/expenses'); await submit('form:has([name=title])');
    await recoverMoney('/shop/expenses','[name=title]');
    await waitFor('document.body.innerText.includes("Synthetic paper bags")');
    await evaluate("document.querySelector('main article details').open=true");
    await fill('article [name=reason]','Duplicate expense'); await submit('article form');
    await waitFor('document.body.innerText.includes("Reversal of expense")');
    await screen('Operating expenses');
    await navigate('/shop/reports','main dl');
    for (const [label,amount] of [['Gross profit','120.00 ETB'],['Net sales excluding tax','200.00 ETB'],['Cost of goods sold after returns','80.00 ETB'],['Closed drawer variance','0.00 ETB']]) {
        assert.ok(await evaluate(`[...document.querySelectorAll('dt')].find(d=>d.innerText===${JSON.stringify(label)})?.nextElementSibling.innerText===${JSON.stringify(amount)}`),label);
    }
    await screen('Owner reports');
    await click('a[href*="/shop/sales/drawer/"]'); await waitFor('document.querySelector("main article") && document.body.innerText.includes("Expected cash")');
    await screen('Drawer ledger');
    assert.deepEqual(exceptions, []);
    console.log(JSON.stringify({ screens, widths: [320,360,390,768,1440], languages: ['en','am','om'], receipt: 'draft, exact preview, confirmed post', count: 'snapshot, submit, review without stock change', storekeeper: 'stale receipt and count redirects, real throttle and retry guidance, keyboard error focus', cashier: 'cost and receiving restrictions verified', javascriptExceptions: exceptions }, null, 2));
} catch (error) {
    console.error(JSON.stringify({ failed: error.message, exceptions, alerts: await evaluate('Array.from(document.querySelectorAll("[role=alert]")).map(e=>e.innerText)') }));
    throw error;
} finally {
    socket.close();
    await (await fetch(`${endpoint}/json/close/${target.id}`)).text();
}
