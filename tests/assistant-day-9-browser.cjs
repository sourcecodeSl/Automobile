const { spawn } = require('node:child_process')
const { once } = require('node:events')
const net = require('node:net')
const path = require('node:path')
const { setTimeout: pause } = require('node:timers/promises')

async function port() {
  const listener = net.createServer()
  await new Promise((resolve, reject) => listener.once('error', reject).listen(0, '127.0.0.1', resolve))
  const result = listener.address().port
  await new Promise(resolve => listener.close(resolve))
  return result
}

async function ready(url, child, test) {
  for (let i = 0; i < 100; i++) {
    if (child.exitCode !== null || !child.pid) throw new Error('Local fixture process stopped')
    try {
      if (test(await fetch(url, { method: 'HEAD', signal: AbortSignal.timeout(500) }))) return
    } catch {}
    await pause(100)
  }
  throw new Error('Local fixture server did not start')
}

async function run() {
  if (!/^automobile_ai_test_[a-f0-9]{12}$/.test(process.env.AUTOMOBILE_TEST_DB ?? '')) throw new Error('Use the SQL harness')
  const [backend, frontend] = [await port(), await port()]
  const root = path.resolve(__dirname, '..')
  const base = `http://127.0.0.1:${frontend}`
  const env = { ...process.env, AUTOMOBILE_LOCAL_API: '1', AUTOMOBILE_LOCAL_API_PORT: String(backend),
    AI_ASSISTANT_ENABLED: '1', AI_PROVIDER: 'offline', AI_MAX_TOOL_RESULTS: '25', VITE_ASSISTANT_MOCK: '0' }
  const services = []
  const launch = (file, args, cwd = root) => {
    const child = spawn(file, args, { cwd, env, windowsHide: true, stdio: 'inherit' })
    services.push(child)
    return child
  }
  try {
    const php = launch(path.join(root, '.local-dev', 'php', 'php.exe'), [
      '-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring', '-d',
      'extension=fileinfo', '-d', 'display_errors=0', '-S', `127.0.0.1:${backend}`, '-t', '.local-dev/php',
      'tests/assistant-day-9-router.php',
    ])
    const vite = launch(process.execPath, ['node_modules/vite/bin/vite.js', '--host', '127.0.0.1', '--port',
      String(frontend), '--strictPort', '--bypass-lock'], path.join(root, 'front end'))
    const fixture = response => response.headers.get('x-assistant-test-provider') === 'day9-fixture'
    await ready(`http://127.0.0.1:${backend}/backend/api/assistant.php`, php, fixture)
    await ready(base + '/backend/api/assistant.php', vite, fixture)
    await ready(base + '/src/main.tsx', vite, response => response.ok)
    const browser = launch(process.execPath, ['tests/assistant-frontend.cjs', base, '--direct', '--day9-fixture'])
    const [code] = await once(browser, 'exit')
    if (code !== 0) throw new Error('Day 9 browser fixture did not pass')
  } finally {
    await Promise.all(services.filter(child => child.exitCode === null && child.pid).map(async child => {
      const exited = once(child, 'exit')
      child.kill()
      await exited
    }))
  }
}
run().catch(error => { console.error(error.message); process.exitCode = 1 })
