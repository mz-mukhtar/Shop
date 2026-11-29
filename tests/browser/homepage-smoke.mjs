import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';

const endpoint = process.env.CDP_ENDPOINT || 'http://127.0.0.1:19224';
const url = process.env.ETHIONEXT_BROWSER_URL || 'http://127.0.0.1:18093';
for (const address of [endpoint, url]) {
    assert.equal(new URL(address).hostname, '127.0.0.1', 'Use a dedicated loopback test browser/server.');
}
const emptyExpected = process.env.ETHIONEXT_BROWSER_EXPECT_EMPTY === '1';
const page = await (await fetch(`${endpoint}/json/new?about:blank`, { method: 'PUT', signal: AbortSignal.timeout(5000) })).json();
assert.ok(page, 'Start a dedicated headless Chromium instance first.');
const socket = new WebSocket(page.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
const pending = new Map();
const exceptions = [];
let sequence = 0;
let completedLoads = 0;
socket.onmessage = (event) => {
    const message = JSON.parse(event.data);
    if (message.method === 'Page.loadEventFired') completedLoads++;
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
    const timeout = setTimeout(() => { pending.delete(id); reject(new Error(`${method} timed out`)); }, 15000);
    pending.set(id, { resolve: value => { clearTimeout(timeout); resolve(value); }, reject: error => { clearTimeout(timeout); reject(error); } });
    socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async (expression) => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    assert.ok(!result.exceptionDetails, result.exceptionDetails?.text);
    return result.result.value;
};
const pause = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));
const waitForLoad = async (previous) => {
    for (let i = 0; i < 100; i++) { if (completedLoads > previous) return; await pause(100); }
    throw new Error('Browser navigation did not finish.');
};
const waitFor = async (expression) => {
    for (let i = 0; i < 100; i++) {
        if (await evaluate(`!!(${expression})`)) return;
        await pause(100);
    }
    throw new Error(`Browser condition timed out: ${expression}`);
};

try {
    await send('Page.enable');
    await send('Runtime.enable');
    const initialLoads = completedLoads;
    await send('Page.navigate', { url });
    await waitForLoad(initialLoads);
    await waitFor(emptyExpected ? 'document.querySelector("h1") && document.querySelector("#directory")' : 'document.querySelector("h1") && document.querySelector("#directory article")');
    await waitFor('document.title.includes("EthioNext Shop")');
    const mounted = await evaluate('({ title: document.title, shops: document.querySelectorAll("#directory article").length, products: document.querySelectorAll("#directory article li").length, priced: document.body.innerText.includes("ETB /"), unfinished: !!document.querySelector("form[action*=checkout], form[action*=orders]") })');
    assert.ok(mounted.title.includes('EthioNext Shop'));
    if (emptyExpected) {
        assert.equal(mounted.shops, 0);
        assert.equal(mounted.products, 0);
        assert.equal(await evaluate('document.body.innerText.includes("No public shops yet")'), true);
    } else {
        assert.ok(mounted.shops > 0 && mounted.products > 0 && mounted.priced);
    }
    assert.equal(mounted.unfinished, false);
    const layouts = [];
    for (const width of [320, 360, 390, 768, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: false });
        await pause(100);
        const size = await evaluate('({ client: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth })');
        assert.ok(size.scroll <= size.client, `Horizontal overflow at ${width}px`);
        layouts.push({ width, noOverflow: true });
    }
    const languages = [];
    for (const locale of ['am', 'om', 'en']) {
        await evaluate(`(() => { const select = document.querySelector('select'); select.value = '${locale}'; select.dispatchEvent(new Event('change', { bubbles: true })); })()`);
        await waitFor(`document.documentElement.lang === '${locale}'`);
        assert.equal(await evaluate('document.querySelector("select").value'), locale);
        assert.equal(await evaluate('localStorage.getItem("ethionext_locale")'), locale);
        languages.push(locale);
    }
    const previousLoads = completedLoads;
    await send('Page.reload', { ignoreCache: true });
    await waitForLoad(previousLoads);
    await waitFor(emptyExpected ? 'document.querySelector("#directory") && document.documentElement.lang === "en"' : 'document.querySelector("#directory article") && document.documentElement.lang === "en"');
    if (!emptyExpected) {
        await send('Emulation.setDeviceMetricsOverride', { width: 360, height: 800, deviceScaleFactor: 1, mobile: true });
        const positions = await evaluate("({search:document.querySelector('[name=q]').getBoundingClientRect().top, product:document.querySelector('#directory h4 a').getBoundingClientRect().top})");
        assert.ok(positions.search < 350 && positions.product < 800, 'Search and merchandise must fit the first phone viewport.');
        async function search(name) {
            await evaluate(`document.querySelector('[name=q]').value = ${JSON.stringify(name)}; document.querySelector('[name=q]').focus()`);
            await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', text: '\r', code: 'Enter', windowsVirtualKeyCode: 13 });
            await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
            await waitFor(`document.querySelector('[name=q]') && new URL(location.href).searchParams.get('q') === ${JSON.stringify(name)}`);
        }
        await search('Shelf coffee 15');
        await evaluate("Array.from(document.querySelectorAll('#directory h4 a')).find(a => a.textContent === 'Shelf coffee 15').click()");
        await waitFor("document.querySelector('main h1')?.textContent === 'Shelf coffee 15'");
        assert.ok(await evaluate('document.body.innerText.includes("52.25 ETB /") && !!document.querySelector("a[href^=tel]")'));
        for (const language of ['am', 'om', 'en']) {
            await evaluate(`var input=document.querySelector('header select');input.value='${language}';input.dispatchEvent(new Event('change',{bubbles:true}))`);
            await waitFor(`document.documentElement.lang === '${language}'`);
            const contact = await evaluate(`({tel:document.querySelector('a[href^="tel:"]').getAttribute('href'),draft:document.querySelector('a[href^="sms:"][href*="?"]').getAttribute('href'),plain:document.querySelector('a[href^="sms:"]:not([href*="?"])').getAttribute('href'),email:!!document.querySelector('a[href^="mailto:"]')})`);
            assert.equal(contact.plain,contact.tel.replace('tel:','sms:'));
            const message = new URL(contact.draft).searchParams.get('body');
            assert.ok(message.includes('A Coffee Cooperative') && message.includes('Shelf coffee 15'));
            if(language === 'am') assert.match(message, /[\u1200-\u137F]/);
            assert.equal(contact.email,false);
            assert.ok(await evaluate('document.documentElement.scrollWidth <= 360 && !document.body.innerText.includes("directory.")'));
        }
        if (process.env.ETHIONEXT_BROWSER_ARTIFACTS) {
            await mkdir(process.env.ETHIONEXT_BROWSER_ARTIFACTS, { recursive: true });
            const shot = await send('Page.captureScreenshot', { format: 'png' });
            await writeFile(process.env.ETHIONEXT_BROWSER_ARTIFACTS + '/public-product-360.png', Buffer.from(shot.data, 'base64'));
        }
        await evaluate("document.querySelector('main a').click()");
        await waitFor("document.querySelector('main h1')?.textContent === 'A Coffee Cooperative' && document.querySelectorAll('main li').length === 12");
        await evaluate("document.querySelector('main nav a').click()");
        await waitFor("location.search.includes('page=2') && document.querySelectorAll('main li').length === 3");
        const beforeHome = completedLoads;
        await send('Page.navigate', { url });
        await waitForLoad(beforeHome);
        await waitFor('document.querySelector("[name=q]")');
        await search('A Coffee Cooperative');
        assert.equal(await evaluate("document.querySelector('#directory h3 a')?.textContent"), 'A Coffee Cooperative');
    }
    assert.deepEqual(exceptions, []);
    if (process.env.ETHIONEXT_BROWSER_ARTIFACTS) {
        await mkdir(process.env.ETHIONEXT_BROWSER_ARTIFACTS, { recursive: true });
        const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(`${process.env.ETHIONEXT_BROWSER_ARTIFACTS}/homepage.png`, Buffer.from(screenshot.data, 'base64'));
    }
    console.log(JSON.stringify({ emptyExpected, mounted, layouts, languages, reload: 'passed', javascriptExceptions: exceptions }, null, 2));
} finally {
    socket.close();
    await (await fetch(`${endpoint}/json/close/${page.id}`, { signal: AbortSignal.timeout(5000) })).text();
}
