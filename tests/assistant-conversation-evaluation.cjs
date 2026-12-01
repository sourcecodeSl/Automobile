const fs = require('node:fs')
const path = require('node:path')
const { spawn, spawnSync } = require('node:child_process')
const { createHash } = require('node:crypto')
const net = require('node:net')
const { setTimeout: delay } = require('node:timers/promises')
const { once } = require('node:events')

const groups = {
  supplied: require('./fixtures/assistant-conversation-evaluation.json'),
  holdout: require('./fixtures/assistant-conversation-evaluation-holdout.json'),
}
if (process.argv.includes('--profile-candidate')) {
  groups.profile = [{ id: 'E17', title: 'English first-car customer profile',
    expected: 'Capture compound requirements, verify the profile, and safely update the shortlist and budget.',
    turns: require('./fixtures/assistant-customer-profile-replay.json') }]
}
const local = path.resolve('.local-dev')
const php = path.join(local, 'php', 'php.exe')
const label = process.argv.includes('--profile-candidate') ? '-profile'
  : process.argv.includes('--preference-candidate') ? '-preference'
  : process.argv.includes('--orchestration-candidate') ? '-orchestration'
  : process.argv.includes('--availability-candidate') ? '-availability'
  : process.argv.includes('--candidate') ? '-candidate' : ''
const output = path.join(local, 'assistant-conversation-evaluation' + label + '.jsonl')
const fixtureHash = createHash('sha256').update(JSON.stringify(groups)).digest('hex')
const phpArgs = ['-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring']

async function run() {
  if (!/^automobile_ai_test_[a-f0-9]{12}$/.test(process.env.AUTOMOBILE_TEST_DB ?? ''))
    throw new Error('Start through the disposable SQL harness')
  const socket = net.createServer()
  await new Promise((resolve, reject) => socket.once('error', reject).listen(0, '127.0.0.1', resolve))
  const port = socket.address().port
  await new Promise(resolve => socket.close(resolve))
  const sessions = fs.mkdtempSync(path.join(local, 'conversation-eval-'))
  const env = { ...process.env, AUTOMOBILE_LOCAL_API: '1', AI_ASSISTANT_ENABLED: '1', AI_PROVIDER: 'offline',
    AI_GEMINI_SYNTHETIC_ONLY: '1', AI_GEMINI_DIAGNOSTICS: '1', AI_SESSION_REQUESTS_PER_MINUTE: '30',
    ASSISTANT_EVAL_SESSIONS: sessions, GEMINI_API_KEY: '' }
  const child = spawn(php, [...phpArgs, '-d', 'session.save_path=' + sessions, '-d', 'display_errors=0',
    '-S', '127.0.0.1:' + port, 'tests/assistant-day-9-router.php'], { env, windowsHide: true })
  let logs = ''
  child.stderr.on('data', chunk => { logs += chunk })
  const endpoint = 'http://127.0.0.1:' + port + '/backend/api/assistant.php'
  function readPhp(code, args = []) {
    const result = spawnSync(php, [...phpArgs, '-r', code, '--', ...args], { env, encoding: 'utf8' })
    if (result.status !== 0) throw new Error('Could not read isolated fixture evidence')
    return JSON.parse(result.stdout)
  }
  try {
    let fingerprint
    for (let attempt = 0; attempt < 50 && !fingerprint; attempt++) {
      try {
        const ready = await fetch(endpoint, { method: 'HEAD' })
        if (ready.headers.get('x-assistant-test-provider') === 'day9-fixture')
          fingerprint = ready.headers.get('x-assistant-runtime-fingerprint')
      } catch {}
      if (!fingerprint) await delay(100)
    }
    if (!fingerprint) throw new Error('Synthetic endpoint did not confirm its fingerprint')
    const localFingerprint = readPhp("require 'backend/assistant/config.php'; echo json_encode(assistantRuntimeFingerprint());")
    if (fingerprint !== localFingerprint) throw new Error('Synthetic endpoint fingerprint mismatch')
    const oracle = readPhp(`require 'tests/assistant-day-9-fixture.php';
        echo json_encode(day9FixturePdo()->query('SELECT id, title, make, model, CAST(price AS CHAR) AS price,
          year, mileage, fuel_type, transmission, engine_cc, color, vehicle_condition, status
          FROM assistant_public_vehicles')->fetchAll(), JSON_THROW_ON_ERROR);`)
    const oracleHash = createHash('sha256').update(JSON.stringify(oracle)).digest('hex')
    const lookup = new Map(oracle.map(row => [row.id, row]))
    let rows = process.argv.includes('--resume') && fs.existsSync(output)
      ? fs.readFileSync(output, 'utf8').trim().split(/\r?\n/).filter(Boolean).map(line => JSON.parse(line)) : []
    if (rows.some(row => row.fingerprint !== fingerprint || row.fixtureHash !== fixtureHash || row.oracleHash !== oracleHash))
      throw new Error('Resume requires the same release and fixtures')
    for (const [group, conversations] of Object.entries(groups)) {
      for (const conversation of conversations) {
        if (rows.filter(row => row.conversation === conversation.id).length === conversation.turns.length) continue
        rows = rows.filter(row => row.conversation !== conversation.id)
        let cookie
        let state = {}
        for (const [i, message] of conversation.turns.entries()) {
          const start = performance.now()
          const response = await fetch(endpoint, { method: 'POST',
            headers: { 'content-type': 'application/json', ...(cookie ? { Cookie: cookie } : {}) },
            body: JSON.stringify({ message }), signal: AbortSignal.timeout(15000) })
          const actual = await response.json()
          const latencyMs = Math.round((performance.now() - start) * 10) / 10
          cookie = response.headers.get('set-cookie')?.split(';')[0] ?? cookie
          const session = cookie?.match(/^dn_assistant=([\w,-]{16,128})$/)?.[1]
          const after = session ? readPhp(`session_id($argv[1]); session_start(['save_path'=>getenv('ASSISTANT_EVAL_SESSIONS'),'read_and_close'=>true]);
              $s=$_SESSION['assistantState']??[]; $s=array_intersect_key($s,array_flip(['filters','statedMax','needs','listingIds',
                'selectedListingId','language','awaitingAdviceBudget','awaitingBudgetUnit','excluded','soft','preferredMake','acceptedOptions','hypotheticalFuel']));
              echo json_encode((object)$s,JSON_THROW_ON_ERROR);`, [session]) : {}
          const line = logs.split(/\r?\n/).find(value => value.includes('Assistant turn ' + actual.requestId + ' '))
          const diagnostic = line ? JSON.parse(line.slice(line.indexOf('{'))) : null
          const facts = (actual.vehicles ?? []).map(car => {
            const verified = lookup.get(car.id)
            return { id: car.id, verified, mismatches: verified ? Object.entries(verified)
              .filter(([field, value]) => car[field] !== value).map(([field]) => field) : ['not in public inventory'] }
          })
          rows.push({ group, conversation: conversation.id, title: conversation.title, turn: i + 1, message,
            expected: conversation.expected, status: response.status, requestId: actual.requestId,
            route: response.ok ? (diagnostic?.action?.includes('fallback') ? 'local-fallback' : 'local')
              : actual.error?.code === 'provider_unavailable' ? 'provider-disabled' : 'application-error',
            earlierTurnBlocked: rows.some(row => row.conversation === conversation.id && row.route === 'provider-disabled'),
            model: null, diagnostic, tools: null, before: state, after, actual, facts,
            apiRequests: 0, inputTokens: 0, outputTokens: 0, thinkingTokens: 0, latencyMs, fingerprint, fixtureHash, oracleHash })
          state = after
        }
        const temporary = output + '.tmp'
        fs.writeFileSync(temporary, rows.map(row => JSON.stringify(row)).join('\n') + '\n')
        fs.renameSync(temporary, output)
        console.log(conversation.id, conversation.turns.length)
      }
    }
    console.log('Captured', rows.length, 'turns with fingerprint', fingerprint)
  } finally {
    if (child.exitCode === null && child.pid) {
      const closed = once(child, 'exit')
      child.kill()
      await closed
    }
    for (const filename of fs.readdirSync(sessions)) {
      if (/^sess_[\w,-]+$/.test(filename)) fs.unlinkSync(path.join(sessions, filename))
    }
    fs.rmdirSync(sessions)
  }
}
run().catch(error => { console.error(error.message); process.exitCode = 1 })
