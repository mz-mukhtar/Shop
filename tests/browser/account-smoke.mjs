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

const mailbox = process.env.ETHIONEXT_BROWSER_MAILBOX;
assert.ok(typeof mailbox === 'string' && /^\/tmp\/ethionext-phase(?:2b?|3)-[a-zA-Z0-9_]+\/smtp-messages\.json$/.test(mailbox), 'Use only the isolated test mail sink.');
const fill = async (name, value) => evaluate(`(() => { const input = document.querySelector('[name="${name}"]'); Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, ${JSON.stringify(value)}); input.dispatchEvent(new Event('input', { bubbles: true })); })()`);
const submit = async (index = 0) => evaluate(`document.querySelectorAll('form')[${index}].requestSubmit()`);
const navigate = async (path, selector) => { await send('Page.navigate', { url: path.startsWith('http') ? path : url + path }); await waitFor(`document.querySelector(${JSON.stringify(selector)})`); };
const mail = async (key) => {
    for (let i = 0; i < 50; i++) {
        const messages = JSON.parse(await readFile(mailbox, 'utf8'));
        const message = messages.findLast(item => item[key]);
        if (message) return message[key];
        await pause(100);
    }
    throw new Error(`No ${key} received by isolated SMTP sink.`);
};
const screens = [];
const checkLayout = async (name) => {
    for (const width of [320, 360, 390, 768, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: false });
        await pause(50);
        assert.equal(await evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth'), true, `${name} overflow at ${width}`);
    }
    for (const locale of ['am', 'om', 'en']) {
        await evaluate(`(() => { const select = document.querySelector('select'); select.value = '${locale}'; select.dispatchEvent(new Event('change', { bubbles: true })); })()`);
        await waitFor(`document.documentElement.lang === '${locale}'`);
        assert.equal(await evaluate('document.querySelector("h1").innerText.startsWith("authui.")'), false);
    }
    screens.push(name);
};
try {
    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.clearBrowserCookies');
    await navigate('/login', '[name="password"]');
    await checkLayout('Login');
    await fill('email', 'browser@example.test');
    await fill('password', 'Browser-Password-123');
    await submit();
    await waitFor('location.pathname === "/account/verify-email" && document.querySelector("[name=code]")');
    await checkLayout('VerifyEmail');
    await submit(0);
    await waitFor('document.querySelector("[role=status]")');
    const code = await mail('code');
    await fill('code', code);
    await submit(1);
    await waitFor('location.pathname === "/shop" && document.querySelector("main h1")');
    await navigate("/account", "main h1");
    await checkLayout('Account');
    await evaluate('document.querySelector("[data-logout]").click()');
    await waitFor('location.pathname === "/" && document.querySelector("#directory")');
    await navigate('/forgot-password', '[name="email"]');
    await checkLayout('ForgotPassword');
    await fill('email', 'browser@example.test');
    await submit();
    await waitFor('document.querySelector("[role=status]")');
    const resetUrl = await mail('resetUrl');
    assert.equal(new URL(resetUrl).origin, url);
    await navigate(resetUrl, '[name="password_confirmation"]');
    await waitFor('document.querySelector("[name=email]").value === "browser@example.test" && location.hash === ""');
    await checkLayout('ResetPassword');
    await fill('password', 'Changed-Browser-Password-123');
    await fill('password_confirmation', 'Changed-Browser-Password-123');
    await submit();
    await waitFor('location.pathname === "/login" && document.querySelector("[role=status]")');
    await navigate(resetUrl, '[name="password_confirmation"]');
    await waitFor('document.querySelector("[name=email]").value === "browser@example.test"');
    await fill('password', 'Replay-Browser-Password-123');
    await fill('password_confirmation', 'Replay-Browser-Password-123');
    await submit();
    await waitFor('document.querySelector("[role=alert]")');
    assert.equal(await evaluate('document.querySelector("[role=alert]").innerText.includes("invalid, expired or already used")'), true);
    await navigate('/login', '[name="password"]');
    await fill('email', 'browser@example.test');
    await fill('password', 'Changed-Browser-Password-123');
    await submit();
    await waitFor('location.pathname === "/shop" && document.querySelector("main h1")');
    await navigate("/account", "main h1");
    assert.deepEqual(exceptions, []);
    if (process.env.ETHIONEXT_BROWSER_ARTIFACTS) {
        await mkdir(process.env.ETHIONEXT_BROWSER_ARTIFACTS, { recursive: true });
        const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(`${process.env.ETHIONEXT_BROWSER_ARTIFACTS}/account.png`, Buffer.from(screenshot.data, 'base64'));
    }
    console.log(JSON.stringify({ screens, widths: [320, 360, 390, 768, 1440], languages: ['en', 'am', 'om'], verification: 'SMTP + browser passed', recovery: 'SMTP + browser passed', replayRejected: true, newPasswordLogin: true, javascriptExceptions: exceptions }, null, 2));
} finally { socket.close(); }
