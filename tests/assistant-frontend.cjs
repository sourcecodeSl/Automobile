const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const fs = require('node:fs/promises');
const path = require('node:path');
const { setTimeout: wait } = require('node:timers/promises');
const { once } = require('node:events');

const url = process.argv[2] || 'http://127.0.0.1:5175';
const budgetEndpoint = process.argv[3];
if (budgetEndpoint && !/^http:\/\/127\.0\.0\.1:[0-9]+\/backend\/api\/assistant\.php$/.test(budgetEndpoint)) {
  throw new Error('The budget endpoint must be the offline loopback PHP fixture.');
}
const chrome = process.env.ASSISTANT_TEST_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const out = path.resolve('.local-dev');

async function until(probe, label, timeout = 12000) {
  const deadline = Date.now() + timeout;
  while (Date.now() < deadline) {
    const result = await probe();
    if (result) return result;
    await wait(100);
  }
  throw new Error('Timed out: ' + label);
}

async function main() {
  const profile = await fs.mkdtemp(path.join(out, 'assistant-chrome-'));
  const child = spawn(chrome, [
    '--headless=new', '--remote-debugging-port=0', '--no-first-run', '--disable-background-networking',
    '--disable-gpu', '--user-data-dir=' + profile, 'about:blank',
  ], { stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
  const exited = once(child, 'exit');
  let startupLog = '';
  child.stderr.on('data', chunk => { startupLog = (startupLog + chunk).slice(-2500); });
  let socket;
  try {
    const port = await until(async () => {
      const active = await fs.readFile(path.join(profile, 'DevToolsActivePort'), 'utf8').catch(() => '');
      return Number(active.split('\n')[0]);
    }, 'Chrome DevTools');
    const [target] = await fetch(`http://127.0.0.1:${port}/json/list`).then(response => response.json());
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await Promise.race([once(socket, 'open'), wait(5000, null, { ref: false }).then(() => {
      throw new Error('Chrome WebSocket did not open');
    })]);
    const commands = new Map();
    const errors = [];
    const requests = [];
    const budgetReplies = [];
    let sequence = 0;
    socket.addEventListener('message', event => {
      const { id, result, error, method, params } = JSON.parse(event.data);
      const command = commands.get(id);
      if (command) {
        commands.delete(id);
        if (error) command.reject(new Error(error.message));
        else command.resolve(result);
      }
      if (method === 'Runtime.exceptionThrown') errors.push(params.exceptionDetails.text);
      if (method === 'Runtime.consoleAPICalled' && params.type === 'error') {
        errors.push(params.args.map(arg => arg.value ?? arg.description ?? arg.type).join(' '));
      }
      if (method === 'Network.requestWillBeSent' && /\/backend\/api\/assistant\.php(?:$|\?)|generativelanguage\.googleapis\.com/.test(params.request.url)) {
        requests.push(params.request.url);
      }
      if (method === 'Fetch.requestPaused' && budgetEndpoint) {
        void (async () => {
          const response = await fetch(budgetEndpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: params.request.postData, signal: AbortSignal.timeout(5000) });
          const body = await response.text();
          budgetReplies.push(JSON.parse(body));
          await cdp('Fetch.fulfillRequest', { requestId: params.requestId, responseCode: response.status,
            responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from(body).toString('base64') });
        })().catch(error => errors.push(error.message));
      }
    });
    const cdp = (method, params = {}) => new Promise((resolve, reject) => {
      const id = ++sequence;
      const timer = setTimeout(() => { commands.delete(id); reject(new Error('Chromium command timed out: ' + method)); }, 10000);
      commands.set(id, {
        resolve: value => { clearTimeout(timer); resolve(value); },
        reject: error => { clearTimeout(timer); reject(error); },
      });
      socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
      const result = await cdp('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
      if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || expression);
      return result.result.value;
    };
    const quoted = JSON.stringify;
    const text = () => evaluate("document.querySelector('.automart-chat')?.innerText || ''");
    const includes = value => until(async () => (await text()).includes(value), value);
    const click = label => evaluate(`[...document.querySelectorAll('button, a, summary')].find(el =>
      el.getAttribute('aria-label') === ${quoted(label)} || el.textContent.trim() === ${quoted(label)}).click()`);
    const input = value => evaluate(`(() => {
      const field = document.querySelector('#automart-chat-input');
      Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set.call(field, ${quoted(value)});
      field.dispatchEvent(new Event('input', { bubbles: true }));
      field.focus();
    })()`);
    const key = (value, extras = {}) => evaluate(`document.querySelector('#automart-chat-input').dispatchEvent(
      new KeyboardEvent('keydown', { bubbles: true, cancelable: true, key: ${quoted(value)}, ...${quoted(extras)} }))`);
    const send = async (value, expected) => { await input(value); await key('Enter'); await includes(expected); };
    const viewport = (width, height, mobile = false) => cdp('Emulation.setDeviceMetricsOverride',
      { width, height, deviceScaleFactor: 1, mobile });
    const screenshot = async name => {
      const { data } = await cdp('Page.captureScreenshot', { format: 'png' });
      await fs.writeFile(path.join(out, `assistant-${name}.png`), Buffer.from(data, 'base64'));
    };
    await cdp('Runtime.enable');
    await cdp('Network.enable');
    await cdp('Page.enable');
    await cdp('Network.setBlockedURLs', { urls: ['*://generativelanguage.googleapis.com/*', ...budgetEndpoint ? [] : ['*/backend/api/assistant.php']] });
    if (budgetEndpoint) await cdp('Fetch.enable', { patterns: [{ urlPattern: '*/backend/api/assistant.php' }] });
    await viewport(1440, 900);
    await cdp('Page.navigate', { url });
    await until(() => evaluate(`!!document.querySelector('button[aria-label="Open vehicle assistant"]')`), 'public launcher', 30000);
    await until(() => evaluate(`!!document.querySelector('nav a[href="#home"]')`), 'landing preloader completed');
    assert.equal(await evaluate("!!document.querySelector('.automart-chat-panel')"), false);
    await click('Open vehicle assistant');
    if (budgetEndpoint) {
      assert.ok(!(await text()).includes('Mock preview'), 'The browser must use the PHP adapter');
      const cards = () => evaluate(`[...document.querySelectorAll('.chat-turn:last-child article')].map(card => ({
        title: card.querySelector('h3').textContent, price: card.querySelector('.chat-car-price').textContent,
        id: Number(card.querySelector('a').hash.slice('#vehicle-'.length)),
      }))`);
      for (const [message, expected] of [
        ['Show vehicles up to LKR 8,750,000.', 'LKR 8,750,000.00'],
        ['Show vehicles under LKR 8,750,000.', 'couldn’t find'],
        ['what are the vehicles under 10000000', 'What is your budget'],
      ]) {
        await send(message, expected);
        const reply = budgetReplies.at(-1);
        assert.deepEqual(await cards(), reply.vehicles.map(({ title, price, id }) =>
          ({ title, price: 'LKR ' + price.replace(/\B(?=(\d{3})+\.)/g, ','), id })));
      }
      assert.equal(budgetReplies.length, 3);
      assert.deepEqual(errors, []);
      assert.equal(requests.filter(request => request.includes('generativelanguage.googleapis.com')).length, 0);
      console.log('PASS: three browser replies from PHP/MySQL match displayed cards, including empty and clarification');
      return;
    }
    await includes('Mock preview');
    await includes('Find your next car.');
    await evaluate('Promise.race([document.fonts.ready.then(() => true), new Promise(resolve => setTimeout(resolve, 2500))])');
    await wait(450);
    await screenshot('desktop-welcome');
    assert.equal(await evaluate("document.activeElement.id"), 'automart-chat-input');
    assert.ok(await evaluate(`document.querySelector('button[aria-label="Send message"]').disabled`));
    assert.equal(await evaluate("!!document.querySelector('#automart-chat-count')"), false);
    const singleLineHeight = await evaluate("document.querySelector('#automart-chat-input').offsetHeight");
    await input('line one\nline two\nline three');
    assert.ok(await evaluate("document.querySelector('#automart-chat-input').offsetHeight") > singleLineHeight);
    await input('a'.repeat(1001));
    await includes('1001/1000');
    assert.ok(await evaluate("document.querySelector('.chat-send').disabled"));
    await click('More examples');
    await includes('දැනට තියෙන වාහන මොනවාද?');
    await click('Explore hybrids');
    assert.equal(await evaluate("document.querySelector('#automart-chat-input').value"), 'Show hybrid vehicles');
    await key('Enter', { isComposing: true });
    await key('Enter', { shiftKey: true });
    assert.equal(await evaluate("document.querySelector('[role=log]').children.length"), 0);
    await key('Enter');
    await includes('Finding matching vehicles');
    await key('Enter');
    await includes('LKR 8,750,000.00');
    assert.equal(await evaluate("document.querySelector('[role=log]').children.length"), 1);
    assert.equal(await evaluate("document.querySelectorAll('[role=log] article').length"), 1);
    const desktopCardHeight = await evaluate("Math.round(document.querySelector('[role=log] article').getBoundingClientRect().height)");
    assert.ok(await evaluate("document.querySelector('[role=log] article').textContent.includes('Image unavailable')"));
    assert.equal(await evaluate("!!document.querySelector('[role=log] article img')"), false);
    await screenshot('desktop-vehicle');
    await click('Minimize chat');
    await click('Open vehicle assistant');
    await includes('LKR 8,750,000.00');
    await click('View Vehicle');
    await until(() => evaluate("document.querySelector('#demo-vehicle-title')?.textContent === 'Demo Toyota Aqua'"), 'approved details target');
    await click('Close vehicle details');
    await click('Open vehicle assistant');
    await send('/compare', 'Compare their exact listed prices');
    assert.equal(await evaluate("document.querySelectorAll('[role=log] article').length"), 3);
    await screenshot('desktop-comparison');
    await includes('Image unavailable');
    assert.ok(await evaluate("[...document.querySelectorAll('article')].find(el => el.textContent.includes('Synthetic Nissan Leaf')).textContent.includes('Automatic')"));
    assert.ok(await evaluate("![...document.querySelectorAll('article')].find(el => el.textContent.includes('Synthetic Nissan Leaf')).textContent.includes('Mileage')"));
    await send('දැනට තියෙන වාහන මොනවාද?', 'ආදර්ශ වාහන');
    await send('Automatic car ekak thiyenawada?', 'Oyata galapena');
    await send('available car එකක් තියෙනවද?', 'ඔයාගේ search');
    await send('/clarify', 'What is your budget');
    await send('/empty', 'No available vehicles match');
    await send('/private', 'Customer records are private');
    await send('/unsupported', 'verified information');
    await send('/many', '3 of 5 vehicles shown');
    assert.equal(await evaluate("document.querySelector('.chat-turn:last-child').querySelectorAll('article').length"), 3);
    await click('Show 2 more');
    await includes('5 of 5 vehicles shown');
    assert.equal(await evaluate("document.querySelector('.chat-turn:last-child').querySelectorAll('article').length"), 5);
    assert.equal(await evaluate("document.activeElement.getAttribute('aria-label')"), 'View Vehicle: Synthetic Suzuki Swift');
    await send('<img src=x onerror=alert(1)>', '<img src=x onerror=alert(1)>');
    await until(() => evaluate("!document.querySelector('.chat-send').disabled || !document.querySelector('.chat-pulse')"), 'unsafe text response completed');
    assert.equal(await evaluate("!!document.querySelector('[role=log] img[src=x]')"), false);
    await send('/malformed', 'unreadable reply');
    await send('/network', 'connection was lost');
    await click('New conversation');
    await includes('New conversation started');
    await send('/unavailable', 'temporarily unavailable');
    await screenshot('error');
    await send('/timeout', 'took too long');
    await click('New conversation');
    await includes('New conversation started');
    await send('/slow', 'Finding matching vehicles');
    await screenshot('loading');
    await click('Close chat');
    await wait(3600);
    await click('Open vehicle assistant');
    assert.equal(await evaluate("document.querySelector('.chat-pulse') === null"), true);
    await send('/rate', 'Too many requests');
    assert.ok(await evaluate("[...document.querySelectorAll('button')].find(el => el.textContent === 'Retry').disabled"));
    await until(() => evaluate("[...document.querySelectorAll('button')].some(el => el.textContent === 'Retry' && !el.disabled)"), 'Retry-After expires');
    await click('Retry');
    await until(() => evaluate("!document.querySelector('.chat-pulse') && !document.querySelector('.automart-chat [role=alert]')"), 'manual retry succeeds');
    await send('/expired', 'previous session expired');
    assert.equal(await evaluate("document.querySelector('[role=log]').children.length"), 1);
    await click('Vehicle Tax Calculator');
    await until(() => evaluate("location.pathname === '/tax-calculation'"), 'public route navigation');
    await includes('previous session expired');
    await click('New conversation');
    await includes('New conversation started');
    assert.equal(await evaluate("document.querySelector('[role=log]').children.length"), 0);
    await key('Escape');
    assert.equal(await evaluate("document.activeElement.getAttribute('aria-label')"), 'Open vehicle assistant');
    await click('Open vehicle assistant');
    for (const [width, height, mobile] of [[320, 568, true], [375, 667, true], [390, 844, true],
      [768, 1024, false], [1024, 768, false], [667, 375, true], [1440, 900, false]]) {
      await viewport(width, height, mobile);
      await wait(150);
      const geometry = await evaluate(`(() => {
        const panel = document.querySelector('.automart-chat-panel').getBoundingClientRect();
        const input = document.querySelector('.chat-composer').getBoundingClientRect();
        return { panel: panel.width, right: panel.right, bottom: input.bottom, width: innerWidth, height: innerHeight,
          scroll: document.documentElement.scrollWidth };
      })()`);
      assert.ok(geometry.panel <= width && geometry.right <= width + 1 && geometry.bottom <= height + 1
        && geometry.scroll <= geometry.width + 1, JSON.stringify({ width, height, geometry }));
      if (width === 390) {
        await screenshot('mobile-welcome');
        await send('What Toyota cars are available?', 'LKR 8,750,000.00');
        console.log('Toyota Aqua card height (px): desktop %d, mobile %d', desktopCardHeight,
          await evaluate("Math.round(document.querySelector('[role=log] article').getBoundingClientRect().height)"));
        await screenshot('mobile-vehicle');
      }
    }
    const validation = await evaluate(`import('/src/components/assistant/api.ts').then(api => {
      const bad = api.replySchema.safeParse({ message: 42 });
      const unsafe = api.vehicleSchema.parse({ id: 1, title: 'Test', price: '1000000.01', priceCurrency: 'LKR',
        status: 'available', coverUrl: 'https://private.invalid/test', galleryUrls: ['javascript:alert(1)'] });
      return !bad.success && !unsafe.coverUrl && !unsafe.galleryUrls.length && api.formatExactPrice(unsafe.price) === 'LKR 1,000,000.01';
    })`);
    assert.equal(validation, true);
    const cancelled = await evaluate(`import('/src/components/assistant/mock.ts').then(async ({ createMockChat }) => {
      const controller = new AbortController();
      const pending = createMockChat().send('/slow', controller.signal);
      controller.abort();
      try { await pending; return false; } catch (error) { return error.name === 'AbortError'; }
    })`);
    assert.equal(cancelled, true);
    await cdp('Page.navigate', { url: new URL('/admin', url).href });
    await until(() => evaluate("location.pathname === '/admin' && !!document.querySelector('input[type=password]')"), 'admin login');
    assert.equal(await evaluate("!!document.querySelector('.automart-chat')"), false);
    assert.deepEqual(errors, []);
    assert.deepEqual(requests, []);
    console.log('PASS: Chromium chat interactions, Unicode, safety, mock isolation, public routes and seven responsive viewports');
  } catch (error) {
    if (startupLog) console.error(startupLog);
    throw error;
  } finally {
    socket?.close();
    if (child.exitCode === null) child.kill();
    await exited.catch(() => {});
    if (path.dirname(profile) === out && path.basename(profile).startsWith('assistant-chrome-')) {
      await fs.rm(profile, { recursive: true, force: true, maxRetries: 5 }).catch(() => {});
    }
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
