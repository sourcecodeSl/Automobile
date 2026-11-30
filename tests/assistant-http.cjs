const assert = require('node:assert/strict')
const { spawn } = require('node:child_process')
const net = require('node:net')
const path = require('node:path')

const root = path.resolve(__dirname, '..')
async function port() {
  const listener = net.createServer()
  await new Promise((resolve, reject) => listener.once('error', reject).listen(0, '127.0.0.1', resolve))
  const selected = listener.address().port
  await new Promise(resolve => listener.close(resolve))
  return selected
}

async function withServer(enabled, extra, test) {
  const selected = await port()
  const base = `http://127.0.0.1:${selected}/backend/api/`
  const server = spawn(path.join(root, '.local-dev', 'php', 'php.exe'), [
    '-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=pdo_mysql',
    '-d', 'extension=mbstring', '-d', 'extension=fileinfo', '-d', 'display_errors=0',
    '-S', `127.0.0.1:${selected}`, '-t', '.local-dev/php', 'scripts/local-router.php',
  ], { cwd: root, env: { ...process.env, AUTOMOBILE_LOCAL_API: '1', AI_ASSISTANT_ENABLED: enabled, ...extra },
    stdio: ['ignore', 'ignore', 'pipe'] })
  try {
    await new Promise((resolve, reject) => {
      const timeout = setTimeout(() => reject(new Error('PHP startup timed out')), 5000)
      server.once('error', reject)
      server.once('exit', () => reject(new Error('PHP exited before startup')))
      server.stderr.on('data', data => {
        if (String(data).includes(' started')) {
          clearTimeout(timeout)
          resolve()
        }
      })
    })
    const request = (route, init) => fetch(base + route, { ...init, signal: AbortSignal.timeout(5000) })
    await test(request)
  } finally {
    server.kill()
  }
}

function post(body, type = 'application/json') {
  return { method: 'POST', headers: { 'Content-Type': type }, body }
}

async function error(request, init, status, code) {
  const response = await request('assistant.php', init)
  assert.equal(response.status, status)
  assert.match(response.headers.get('content-type'), /application\/json; charset=UTF-8/i)
  const body = await response.json()
  assert.deepEqual(Object.keys(body).sort(), ['error', 'requestId'])
  assert.deepEqual(Object.keys(body.error).sort(), ['code', 'message'])
  assert.equal(body.error.code, code)
  assert.match(body.requestId, /^[a-f0-9]{32}$/)
  assert.equal(body.requestId, response.headers.get('x-request-id'))
  assert.doesNotMatch(JSON.stringify(body), /PDO|mysql|password|api.key|DB_HOST|SQLSTATE|secret-fixture-token/)
  return response
}

async function run() {
  const valid = post(JSON.stringify({ message: 'මේ Aqua එක available ද? 🚗' }))
  await withServer('0', {}, async request => {
    await error(request, valid, 503, 'assistant_disabled')
    const legacy = await request('sale_vehicles.php')
    assert.equal(legacy.status, 200)
    assert.ok((await legacy.json()).some(row => row.title === 'Demo Honda Fit' && row.status === 'reserved'))
    console.log('PASS: disabled assistant and existing listing API')
  })
  await withServer('1', { AI_MAX_INPUT_LENGTH: '30' }, async request => {
    const method = await error(request, undefined, 405, 'method_not_allowed')
    assert.equal(method.headers.get('allow'), 'POST')
    await error(request, post('{}', 'text/plain'), 415, 'unsupported_media_type')
    await error(request, post(Buffer.from([0xff])), 400, 'invalid_json')
    await error(request, post('{'), 400, 'invalid_json')
    for (const body of [{ message: [] }, { message: '' }, { message: '\u200b' },
      { message: 'a'.repeat(31) }, { message: 'ok', sql: 'SELECT 1' }, ['ok']]) {
      await error(request, post(JSON.stringify(body)), 422, 'invalid_message')
    }
    await error(request, post('X'.repeat(8193)), 413, 'request_too_large')
    await error(request, valid, 501, 'chat_not_implemented')
    const stock = await (await request('sale_vehicles.php')).json()
    const available = stock.find(row => row.status === 'available')
    const reserved = stock.find(row => row.status === 'reserved')
    for (const query of [`cover=${available.id}`, `image=${available.images[0].id}`]) {
      const image = await request('assistant-media.php?' + query)
      assert.equal(image.status, 200)
      assert.match(image.headers.get('content-type'), /^image\//)
      assert.ok((await image.arrayBuffer()).byteLength > 0)
    }
    for (const query of [`cover=${reserved.id}`, 'cover[]=1', 'path=backend/uploads/documents/example.pdf']) {
      assert.equal((await request('assistant-media.php?' + query)).status, 404)
    }
    console.log('PASS: method, media type, request limits, UTF-8, unavailable chat and media authorization')
  })
  await withServer('1', { AI_REQUEST_TIMEOUT: '0', AI_API_KEY: 'secret-fixture-token' }, async request => {
    await error(request, valid, 503, 'assistant_unavailable')
    console.log('PASS: safe configuration error, request identifier and no credential leakage')
  })
}

run().catch(error => { console.error(error); process.exitCode = 1 })
