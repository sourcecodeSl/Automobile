const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs/promises');
const path = require('node:path');
const { setTimeout: wait } = require('node:timers/promises');
const { once } = require('node:events');

const url = process.argv[2] || 'http://127.0.0.1:5175';
const direct = process.argv[3] === '--direct';
const day8 = direct && process.argv.includes('--day8');
const day9 = direct && process.argv.includes('--day9-fixture');
const planning = direct && process.argv.includes('--planning');
const availability = direct && process.argv.includes('--availability');
const reliability = availability || (direct && process.argv.includes('--reliability'));
const systematic = direct && process.argv.includes('--systematic');
const memory = systematic || (direct && process.argv.includes('--memory'));
const needs = direct && (process.argv.includes('--needs') || planning || reliability || memory);
const budgetEndpoint = direct ? undefined : process.argv[3];
if (direct && url !== 'http://127.0.0.1:5176'
  && !((day9 || needs) && /^http:\/\/127\.0\.0\.1:[0-9]{4,5}$/.test(url))) throw new Error('Direct mode requires the isolated local Vite profile.');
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
    '--disable-gpu', '--disable-software-rasterizer', '--user-data-dir=' + profile, 'about:blank',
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
      if (method === 'Network.requestWillBeSent' && /\/backend\/api\/(?:assistant|leads)\.php(?:$|\?)|generativelanguage\.googleapis\.com/.test(params.request.url)) {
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
    await cdp('Network.setBlockedURLs', { urls: ['*://generativelanguage.googleapis.com/*',
      '*://*/backend/api/leads.php*',
      ...((budgetEndpoint || direct) ? [] : ['*/backend/api/assistant.php'])] });
    if (budgetEndpoint) await cdp('Fetch.enable', { patterns: [{ urlPattern: '*/backend/api/assistant.php' }] });
    await viewport(1440, 900);
    await cdp('Page.navigate', { url });
    await until(() => evaluate(`!!document.querySelector('button[aria-label="Open vehicle assistant"]')`), 'public launcher', day9 ? 45000 : 30000);
    await until(() => evaluate(`!!document.querySelector('nav a[href="#home"]')`), 'landing preloader completed');
    assert.equal(await evaluate("!!document.querySelector('.automart-chat-panel')"), false);
    await click('Open vehicle assistant');
    if (direct) {
      assert.ok(!(await text()).includes('Mock preview'));
      assert.equal(await evaluate("fetch('/backend/api/assistant.php', { method: 'HEAD' }).then(r => r.headers.get('X-Assistant-Test-Provider'))"),
        day9 ? 'day9-fixture' : 'scripted', 'The loopback PHP router must confirm the offline provider before any POST');
      const card = () => evaluate("Array.from(document.querySelectorAll('.chat-turn:last-child article')).map(c => [c.querySelector('h3').textContent,c.querySelector('.chat-car-price').textContent,c.querySelector('a').hash])");
      if (needs) {
        const local = spawnSync(path.join(out, 'php', 'php.exe'), ['-n', '-r',
          "require 'backend/assistant/config.php'; echo assistantRuntimeFingerprint();"], { encoding: 'utf8' });
        assert.equal(local.status, 0);
        assert.equal(await evaluate("fetch('/backend/api/assistant.php', { method: 'HEAD' }).then(r => r.headers.get('X-Assistant-Runtime-Fingerprint'))"), local.stdout.trim());
        if (memory) {
          let session;
          const turns = systematic ? require('./fixtures/assistant-systematic-replay.json').map(([message, , expected]) => [message, expected]) : [
            ['Hi, mama podi economical car ekak hoyanawa', 'budget eka keeyada'],
            ['laksha 90ta wada wadi wenna ba', 'LKR 9,000,000.00'],
            ['mama maseta 1500km wage drive karanawa', '1,500 km'],
          ];
          for (const [i, [message, expected]] of turns.entries()) {
            await send(message, expected);
            await until(() => evaluate(`document.querySelectorAll('.chat-turn-reply').length === ${i + 1}`), 'memory turn');
            const { cookies } = await cdp('Network.getCookies', { urls: [url + '/backend/api/assistant.php'] });
            const id = cookies.find(cookie => cookie.name === 'dn_assistant')?.value;
            assert.match(id, /^[a-zA-Z0-9,-]{16,128}$/);
            session ??= id;
            assert.equal(id, session);
            const result = spawnSync(path.join(out, 'php', 'php.exe'), ['-n', '-r',
              "session_id($argv[1]); session_start(['save_path' => getenv('ASSISTANT_MEMORY_SESSIONS'), 'read_and_close' => true]); echo json_encode($_SESSION['assistantState'], JSON_THROW_ON_ERROR);",
              '--', id], { encoding: 'utf8' });
            assert.equal(result.status, 0);
            const state = JSON.parse(result.stdout);
            const accepted = { ceiling: state.filters?.max_price, pending: Boolean(state.needs?.awaitingBudget || state.awaitingAdviceBudget || state.awaitingBudgetUnit),
              compact: state.needs?.compact, fuelSaving: state.needs?.fuelSaving, monthly: state.needs?.monthlyKm,
              approximate: state.needs?.monthlyDistanceApproximate, listings: state.listingIds, language: state.language };
            console.log('MEMORY', i + 1, JSON.stringify(accepted));
            assert.equal(accepted.compact, true);
            assert.equal(accepted.fuelSaving, true);
            assert.equal(accepted.language, systematic && i === 3 ? 'mixed' : 'singlish');
            assert.equal(accepted.pending, i === 0);
            if (i > 0) assert.equal(accepted.ceiling, '9000000.00');
            if (i === 1) assert.equal((await card()).length, 1);
            if (i >= 2) {
              assert.equal(accepted.monthly, 1500);
              assert.equal(accepted.approximate, true);
              assert.equal(state.needs.dailyKm, undefined);
              assert.deepEqual(await card(), []);
              const response = await evaluate("document.querySelector('.chat-turn:last-child .chat-turn-reply').textContent");
              assert.doesNotMatch(response, /budget eka keeyada|daily distance|(?:\d+(?:\.\d+)?)\s*km\/L\s+listing/i);
              console.log('MEMORY REPLY', response);
            }
          }
        } else if (reliability) {
          await evaluate(`(() => {
            const realFetch = window.fetch;
            window.replay = [];
            window.fetch = async (...args) => {
              const started = performance.now();
              const response = await realFetch(...args);
              if (args[0] === '/backend/api/assistant.php' && args[1]?.method === 'POST') {
                const body = await response.clone().json();
                window.replay.push({ status: response.status, id: body.requestId, message: body.message,
                  decision: response.headers.get('x-assistant-fixture-decision'), cards: body.vehicles?.length,
                  renderedCards: body.showVehicleCards === false ? 0 : body.vehicles?.length, ms: Math.round(performance.now() - started) });
              }
              return response;
            };
            return true;
          })()`);
          const replay = availability ? require('./fixtures/assistant-availability-replay.json')
            : require('./fixtures/assistant-reliability-replay.json');
          for (const [i, [message, , expected]] of replay.entries()) {
            await input(message);
            await key('Enter');
            await until(() => evaluate(`window.replay.length === ${i + 1}`), 'replay HTTP response');
            const row = await evaluate('window.replay.at(-1)');
            console.log('REPLAY', i + 1, JSON.stringify(row));
            assert.equal(row.status, 200);
            if (expected) assert.ok(row.message.toLowerCase().includes(expected.toLowerCase()), row.message);
            await until(() => evaluate(`document.querySelectorAll('.chat-turn-reply').length === ${i + 1}`), 'rendered turn');
            if (i >= 5 && (!availability || ![11, 12].includes(i))) assert.deepEqual(await card(), []);
            if (availability && [7, 8, 9, 10].includes(i)) assert.equal(row.decision, null);
            assert.doesNotMatch(row.message, /\d+\s*km\s*\/\s*l\b/i);
          }
          await evaluate("document.querySelector('.chat-turn:last-child a[href$=\"#contact\"]').click()");
          await until(() => evaluate("document.querySelector('#contact textarea')?.value.includes('Demo Toyota Aqua')"), 'reviewable inquiry prefill');
          assert.equal(requests.filter(request => request.includes('/backend/api/leads.php')).length, 0);
        } else if (!planning) {
          await send('Hi, mata wahana ekak balanna one', 'Oyata budget eka keeyada?');
          assert.deepEqual(await card(), []);
          await send('mata wife ekai lamai dennai innawa. laksha 100 budget ekata hoda car ekak monada?', 'family eke 4 denek');
          await until(async () => (await card()).length === 1, 'Aqua shortlist');
          await send('mama dawasakata 60km withara drive karanawa. mata galapena car ekak monada?', '60 km kiyala');
          await send('petrol cost eka adu karaganna mata mona wage car ekakda hoda?', 'battery condition');
        assert.deepEqual(await card(), []);
          await send('why do you recommend Aqua for me?', 'Its hybrid drivetrain is relevant');
        assert.deepEqual(await card(), []);
          await send('petrol walata loku ganak yan nathi car ekak one', 'Traffic eke slow karaddi');
          await until(() => evaluate("document.querySelector('.chat-turn:last-child .chat-turn-reply')?.textContent.includes('real fuel use')"),
            'fuel advice after the exact Singlish request');
          assert.deepEqual(await card(), []);
          await send('Eke battery condition eka kohomada?', 'battery diagnostic report');
          assert.deepEqual(await card(), []);
          await send('meka litre ekakata km keeyak karanawada?', 'actual fuel economy eka (km/L) listing eken confirm karanna ba');
          assert.deepEqual(await card(), []);
        } else {
          const advance = async (message, expected) => {
            const count = await evaluate("document.querySelectorAll('.chat-turn-reply').length");
            await send(message, expected);
            await until(() => evaluate("document.querySelectorAll('.chat-turn-reply').length > " + count
              + " && document.querySelector('.chat-turn:last-child .chat-turn-reply')?.textContent.includes(" + quoted(expected) + ")"), expected);
          };
          await advance('Hi', 'Welcome to D&N Automart');
          const family = 'mata wife ekai lamai dennai innawa. family ekata hoda car ekak one';
          await advance(family, 'approximate budget eka');
          assert.deepEqual(await card(), []);
          await advance(family, 'Approximate maximum ekak');
          assert.deepEqual(await card(), []);
          await advance('mama dawasakata 60km withara drive karanawa', '60 km kiyala');
          assert.deepEqual(await card(), []);
          await advance('ai e car eka mata recommend karanne?', 'Mona listing eka');
          await advance('family trip yanna luggage space eka athida?', 'Mona listing eka');
          await advance('test drive ekak ganna puluwanda?', 'Inquiry eka yawanna kalin');
          assert.deepEqual(await card(), []);
          await advance('laksha 90 wage budget ekak thiyenne', 'LKR 9,000,000.00 wage');
          await until(async () => (await card()).length === 1, 'budget produces a verified shortlist');
          await advance('family trip yanna luggage space eka athida?', 'Toyota Aqua eke boot space eka confirm wela naha');
          assert.deepEqual(await card(), []);
          await advance('test drive ekak ganna puluwanda?', 'Toyota Aqua ekata inquiry');
          await evaluate("document.querySelector('.chat-turn:last-child a[href$=\"#contact\"]').click()");
          await until(() => evaluate("document.querySelector('#contact textarea')?.value.includes('Demo Toyota Aqua')"), 'reviewable inquiry prefill');
        assert.equal(requests.filter(request => request.includes('/backend/api/leads.php')).length, 0);
        }
        assert.equal(requests.filter(request => request.includes('generativelanguage.googleapis.com')).length, 0);
        console.log('PASS: exact customer exchange via Chromium, Vite, scripted PHP and MySQL with matching source fingerprint' + (planning ? ' and reviewed inquiry draft' : ''));
        return;
      }
      if (day9) {
        const sql = spawnSync(path.join(out, 'php', 'php.exe'), ['-n', '-d', 'extension_dir=.local-dev/php/ext',
          '-d', 'extension=pdo_mysql', '-r',
          "require 'tests/assistant-day-9-fixture.php'; echo json_encode(day9FixturePdo()->query(\"SELECT id,title,CAST(price AS CHAR) AS price,mileage FROM assistant_public_vehicles WHERE price < 10000000.00 ORDER BY mileage IS NULL,mileage,id\")->fetchAll(), JSON_THROW_ON_ERROR);",
        ], { encoding: 'utf8' });
        assert.equal(sql.status, 0, 'Synthetic multi-car SQL oracle');
        const winners = JSON.parse(sql.stdout);
        const expected = winners.map(row => [row.title, 'LKR ' + row.price.replace(/\B(?=(\d{3})+\.)/g, ','), '#vehicle-' + row.id]);
        const start = Date.now();
        await send('Recommend a vehicle under LKR 10 million, lower mileage', expected[0][1]);
        const observed = Date.now() - start;
        assert.deepEqual(await card(), expected.slice(0, 3));
        assert.ok((await text()).includes('Lower mileage preference · ' + winners[0].mileage.toLocaleString('en-LK') + ' km'));
        await screenshot('day9-ranking-desktop');
        const more = await evaluate(`(() => {
          const button = document.querySelector('.chat-car-pagination button');
          button.focus(); button.click(); return !!button;
        })()`);
        assert.ok(more);
        await until(async () => (await card()).length === 6, 'more ranked cards');
        assert.deepEqual(await card(), expected.slice(0, 6));
        await until(() => evaluate("document.activeElement.hash === " + quoted(expected[3][2])), 'newly revealed card receives focus');
        await viewport(390, 844, true);
        const diff = Math.abs(winners[0].mileage - winners[1].mileage);
        await send('Compare the first two', 'The mileage difference is ' + diff.toLocaleString('en-LK') + ' km.');
        assert.deepEqual(await card(), expected.slice(0, 2));
        await screenshot('day9-comparison-mobile');
        await send('What is the mileage of the first vehicle?', winners[0].mileage.toLocaleString('en-LK') + ' km.');
        assert.deepEqual(await card(), [], 'a focused specification does not repeat a vehicle card');
        await viewport(768, 1024);
        await until(() => evaluate("document.querySelector('.chat-composer').getBoundingClientRect().bottom <= innerHeight"), 'tablet composer');
        assert.equal(await evaluate(`import('/src/components/assistant/api.ts').then(async ({ phpChat, readReply }) => {
          const original = window.fetch;
          try {
            try { readReply({ vehicles: Array.from({ length: 26 }, () => ({})) }); return false; }
            catch (e) { if (e.message !== 'The assistant returned an unreadable reply.') return false; }
            window.fetch = async (url, init) => {
              if (init.redirect !== 'error') throw new Error('Redirect protection missing');
              return new Response(JSON.stringify({ message: 'x'.repeat(131073) }));
            };
            try { await phpChat.send('Test response size', new AbortController().signal); return false; }
            catch (e) { return e.message === 'The assistant returned an unreadable reply.'; }
          } finally { window.fetch = original; }
        })`), true, 'Assistant body and collection limits');
        assert.equal(requests.filter(request => request.includes('generativelanguage.googleapis.com')).length, 0);
        console.log('PASS: multi-car ranking, comparison, pagination, keyboard focus and exact MySQL prices; first reply observed in %d ms', observed);
        return;
      }
      const sql = spawnSync(path.join(out, 'php', 'php.exe'), ['-n', '-d', 'extension_dir=.local-dev/php/ext',
        '-d', 'extension=pdo_mysql', '-r',
        "require 'backend/assistant/config.php'; echo json_encode(assistantPdo()->query(\"SELECT id,title,CAST(price AS CHAR) AS price FROM assistant_public_vehicles WHERE id=7 AND BINARY title='Demo Toyota Aqua'\")->fetch(), JSON_THROW_ON_ERROR);",
      ], { env: { ...process.env, AUTOMOBILE_LOCAL_API: '1' }, encoding: 'utf8' });
      assert.equal(sql.status, 0, 'Synthetic SQL oracle');
      const row = JSON.parse(sql.stdout);
      assert.ok(row);
      const exact = [[row.title, 'LKR ' + row.price.replace(/\B(?=(\d{3})+\.)/g, ','), '#vehicle-' + row.id]];
      if (day8) {
        await send('I need a family car.', 'What is your maximum budget?');
        await send('My budget is 100.', 'What is your budget');
        const start = Date.now();
        await send('lakhs', 'Below your maximum by LKR 1,250,000.00');
        console.log('Day 8 first recommendation observed in %d ms', Date.now() - start);
        assert.deepEqual(await card(), exact);
        await send('Prefer lower mileage.', 'Lower mileage preference');
        await screenshot('day8-php-desktop');
        await viewport(390, 844, true);
        await send('වාහනයක් නිර්දේශ කරන්න, අඩු ධාවන දුර', 'අඩු ධාවන දුර සඳහා ඔබේ කැමැත්ත');
        assert.deepEqual(await card(), exact);
        await screenshot('day8-php-mobile');
        await viewport(768, 1024);
        await until(() => evaluate("document.querySelector('.chat-composer').getBoundingClientRect().bottom <= innerHeight"), 'tablet composer');
        await send('Compare the first two', 'Which listing');
        await send('Can I book a test drive?', 'Contact the dealership');
        await until(() => evaluate("!!document.querySelector('.chat-turn:last-child a[href=\"/#contact\"]')"), 'approved contact link');
        await click('New conversation');
        await includes('New conversation started');
        await send('Recommend a vehicle', 'What is your maximum budget?');
        assert.deepEqual(await card(), []);
        assert.equal(requests.filter(request => request.includes('generativelanguage.googleapis.com')).length, 0);
        console.log('PASS: offline browser discovery, clarification, SQL cards, ranking reasons, safe references, contact and reset');
        return;
      }
      const start = Date.now();
      await send('Show Toyota cars up to LKR 10 million.', 'LKR 8,750,000.00');
      const browserMs = Date.now() - start;
      assert.deepEqual(await card(), exact);
      assert.ok((await text()).includes('Image unavailable'));
      await click('View Vehicle: Demo Toyota Aqua');
      await until(() => evaluate("document.body.style.overflow === 'hidden' && [...document.querySelectorAll('h3')].some(h => h.textContent === 'Demo Toyota Aqua')"),
        'real listing details overlay');
      await evaluate("window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))");
      await until(() => evaluate("document.body.style.overflow !== 'hidden'"), 'listing details close');
      await click('Open vehicle assistant');
      await send('Automatic ones only.', 'LKR 8,750,000.00');
      await until(async () => JSON.stringify(await card()) === JSON.stringify(exact), 'saved budget and transmission');
      await send('Show details', 'LKR 8,750,000.00');
      await until(async () => JSON.stringify(await card()) === JSON.stringify(exact), 'contextual listing details');
      await send('What about Honda?', 'couldn’t find');
      assert.deepEqual(await card(), []);
      await click('New conversation');
      await includes('New conversation started');
      await send('Show details', 'Which listing');
      assert.deepEqual(await card(), []);
      await viewport(390, 844, true);
      await send('ලක්ෂ 100කට අඩුවෙන් තියෙන වාහන මොනවාද?', 'LKR 8,750,000.00');
      assert.deepEqual(await card(), exact);
      assert.equal(await evaluate("document.querySelector('.chat-turn:last-child .chat-turn-reply').lang"), 'si');
      await screenshot('day7-php-mobile');
      await send('Laksha 100 ta aduwen cars monawada thiyenne?', 'LKR 8,750,000.00');
      await until(() => evaluate("document.querySelector('.chat-turn:last-child .chat-turn-reply')?.lang === 'si-Latn'"), 'Singlish reply');
      await send('ලක්ෂ 100ට අඩු cars ටික show කරන්න.', 'LKR 8,750,000.00');
      await until(async () => JSON.stringify(await card()) === JSON.stringify(exact), 'mixed reply cards');
      await viewport(1440, 900);
      await screenshot('day7-php-desktop');
      await viewport(768, 1024);
      await until(() => evaluate("document.querySelector('.chat-composer').getBoundingClientRect().bottom <= innerHeight"), 'tablet composer');
      await click('New conversation');
      await includes('New conversation started');
      await send('Mage budget eka 100.', 'budget eka rupiyal');
      assert.deepEqual(await card(), []);
      await send('Simulate offline service outage', 'Danata e details check karanna ba');
      await screenshot('day7-php-error');
      assert.equal(await evaluate(`import('/src/components/assistant/api.ts').then(async ({ phpChat }) => {
        const original = window.fetch;
        try {
          for (const status of [401, 403, 404, 500, 502, 503]) {
            window.fetch = async () => new Response('internal debug payload', { status });
            try { await phpChat.send('Test', new AbortController().signal); return false; }
            catch (e) { if (e.message !== 'The assistant is temporarily unavailable. Please try again later.') return false; }
          }
          return true;
        } finally { window.fetch = original; }
      })`), true, 'Frontend error adapter hides raw response bodies');
      assert.equal(requests.filter(request => request.includes('generativelanguage.googleapis.com')).length, 0);
      console.log('PASS: same-origin browser → PHP → scripted tools → MySQL; first response observed in %d ms', browserMs);
      return;
    }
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
    await viewport(1440, 520);
    await until(() => evaluate(`(() => {
      const panel = document.querySelector('.automart-chat-panel');
      const nav = document.querySelector('nav');
      const header = panel.querySelector('.chat-header');
      const rect = header.getBoundingClientRect();
      const x = rect.left + rect.width / 2;
      const y = Math.max(rect.top, nav.getBoundingClientRect().top) + 5;
      const tax = nav.querySelector('a[href="/tax-calculation"]').getBoundingClientRect();
      const taxX = tax.left + tax.width / 2;
      const taxY = tax.top + tax.height / 2;
      return y < Math.min(rect.bottom, nav.getBoundingClientRect().bottom)
        && header.contains(document.elementFromPoint(x, y))
        && header.contains(document.elementFromPoint(taxX, taxY));
    })()`), 'chat header above overlapping desktop navigation and Tax Calculation link');
    await viewport(390, 844, true);
    await until(() => evaluate(`[...document.querySelectorAll('.chat-header button')].every(button => {
      const rect = button.getBoundingClientRect();
      return button.contains(document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2));
    })`), 'all mobile chat header buttons reachable');
    await viewport(1440, 900);
    assert.equal(await evaluate(`import('/src/components/assistant/mock.ts').then(async ({ createMockChat }) => {
      const client = createMockChat();
      const cases = [
        ['Hello.', 'Hello! Welcome to D&N Automart. How can I help you find your next vehicle?'],
        ['Hi.', 'Hello! Welcome'], ['Good morning.', 'Hello! Welcome'], ['How are you?', 'Hello! Welcome'],
        ['Thank you.', 'You’re welcome'], ['ආයුබෝවන්.', 'සාදරයෙන් පිළිගනිමු'],
        ['What can you help me with?', 'compare vehicles'], ['Nice to meet you.', 'in this preview'],
      ];
      const results = await Promise.all(cases.map(async ([input, expected]) => {
        const { reply } = await client.send(input, new AbortController().signal);
        return reply.vehicles.length === 0 && !reply.clarificationRequired && reply.message.includes(expected);
      }));
      return results.every(Boolean);
    })`), true, 'Mock social replies contain no cards');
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
    await includes('Preparing a reply');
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
    await send('/slow', 'Preparing a reply');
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
    await cdp('Page.navigate', { url: new URL('/login', url).href });
    await until(() => evaluate("location.pathname === '/admin' && !!document.querySelector('input[type=password]')"), 'legacy login redirect');
    await cdp('Page.navigate', { url: new URL('/admin/quotations', url).href });
    const protectedLogin = () => evaluate("location.pathname === '/admin/quotations' && !!document.querySelector('input[type=password]')");
    await until(protectedLogin, 'unauthenticated quotation route');
    await cdp('Page.reload');
    await until(protectedLogin, 'protected quotation route after refresh');
    assert.equal(await evaluate("!!document.querySelector('.automart-chat')"), false);
    assert.deepEqual(errors, []);
    assert.deepEqual(requests, []);
    console.log('PASS: Chromium chat interactions, Unicode, mock isolation, seven responsive viewports, login redirect and protected route reload');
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
