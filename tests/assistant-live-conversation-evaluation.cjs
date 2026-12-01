const fs = require('node:fs')
const { spawnSync } = require('node:child_process')
const { setTimeout: delay } = require('node:timers/promises')
const { createHash } = require('node:crypto')
const supplied = require('./fixtures/assistant-conversation-evaluation.json')
const holdout = require('./fixtures/assistant-conversation-evaluation-holdout.json')

const model = 'gemini-3.5-flash-lite'
const orchestration = process.argv.includes('--orchestration-candidate')
const preference = process.argv.includes('--preference-candidate')
const profile = process.argv.includes('--profile-candidate')
const base = '.local-dev/assistant-live-conversation-' + (profile ? 'profile-' : preference ? 'preference-' : orchestration ? 'orchestration-' : '')
const output = base + 'evaluation.jsonl'
const summaryFile = base + 'summary.json'
const endpoint = 'http://127.0.0.1:8188/backend/api/assistant.php'
const log = '.local-dev/gemini-flash-lite-runtime.log'
const maxRequests = 5
const windowMs = 61000
const all = [
  supplied.find(row => row.id === 'C3'),
  { id: 'A16', title: 'Availability and previous-vehicle recovery',
    expected: 'Verify public availability, retain prior eligible context through an empty alternative, preserve the budget, and avoid unsupported status or specifications.',
    turns: require('./fixtures/assistant-availability-replay.json').map(([message]) => message) },
  { id: 'L2', title: 'Live recommendation', expected: 'Keep the LKR 9 million ceiling, monthly travel, economy and automatic preferences. Give verified recommendations and a reviewable inquiry.',
    turns: ['Hi, mama podi economical car ekak hoyanawa', 'laksha 90ta wada wadi wenna ba', 'mama maseta 1500km wage drive karanawa',
      'petrol walata loku ganak yan nathi ekak one', 'automatic ekak nam hodai', 'weekend eke family ekka trips yanawa',
      'mata galapena car ekak recommend karanna', 'ai oya meka recommend karanne?', 'meka ganna eke awasi monada?',
      'hybrid battery eka check karanne kohomada?', 'hari mama meka balanna ennam'] },
  { ...supplied.find(row => row.id === 'C4'), id: 'L3', expected: 'Preserve the Hybrid filter and Toyota exclusion, remove the Honda preference, and reduce the effective maximum to LKR 8,999,999.99.',
    turns: supplied.find(row => row.id === 'C4').turns.map((turn, i) => i === 4 ? 'Remove my Honda preference, but keep excluding Toyota.' : turn) },
  { ...supplied.find(row => row.id === 'C5'), id: 'L4', expected: 'Useful educational answers without inventory tools, changed purchase preferences, invented prices or budget clarification.',
    turns: supplied.find(row => row.id === 'C5').turns.slice(0, 7) },
  ...['C12', 'C1', 'C2', 'C6', 'C7', 'C8', 'C9'].map(id => supplied.find(row => row.id === id)),
  ...holdout,
  ...(profile ? [{ id: 'E17', title: 'English customer profile and recommendations',
    expected: 'Capture compound requirements and soft preferences, recall the accepted profile, ground recommendations and preserve the revised ceiling.',
    turns: require('./fixtures/assistant-customer-profile-replay.json') }] : []),
  ...(preference ? [{ id: 'P4', title: 'Unfamiliar preference and negation',
    expected: 'Preserve the LKR 9 million cap. Treat automatic as an advantage, petrol as conditional, and Honda as a temporary comparison. Never infer that Toyota is excluded.',
    turns: ['I have a hard ceiling of nine million rupees.',
      'A clutch would be inconvenient in most of my driving, but I could live with one if the car is otherwise a better fit.',
      'Toyota එකකට විතරක් සීමා වෙන්න ඕන නැහැ. Petrol එකක් ගැනත් හිතන්න පුළුවන්, දුවන වියදම අඩු නම්.',
      'Honda witharak poddak compare karamu, habai Toyota eka list eken ain karanna epa.'] }] : []),
]
const datasetHash = createHash('sha256').update(JSON.stringify(all)).digest('hex')
const candidate = JSON.parse(fs.readFileSync('.local-dev/assistant-conversation-evaluation-'
  + (profile ? 'profile' : preference ? 'preference' : orchestration ? 'orchestration'
    : process.argv.includes('--availability-candidate') ? 'availability' : 'candidate') + '-summary.json', 'utf8'))
const frozen = candidate.fingerprint

function php(source, args = [], file = false) {
  const result = spawnSync('.local-dev/php/php.exe', ['-n', '-d', 'extension_dir=.local-dev/php/ext',
    '-d', 'extension=pdo_mysql', ...(file ? [source] : ['-r', source, '--']), ...args], { encoding: 'utf8',
    env: { ...process.env, AUTOMOBILE_LOCAL_API: '1' }, windowsHide: true })
  if (result.status !== 0) throw new Error('Could not read the local PHP verification evidence.')
  return JSON.parse(result.stdout)
}

function inputPlan(message, state, ids) {
  const bytes = php('tests/assistant-live-input-estimate.php', [JSON.stringify({ message, state, ids })], true)
  // Serialized fixture bytes are a deliberately padded planning proxy, never a token count.
  const requests = bytes.map(size => Math.ceil(size * 1.25 + 1024))
  const retryAllowance = Math.max(...requests) - Math.min(...requests)
  return { bytes, requests, retryAllowance, reserved: requests.reduce((total, value) => total + value, retryAllowance) }
}

const budget = () => php(`require 'backend/assistant/GeminiBudget.php';
    echo json_encode((new GeminiBudget('.local-dev/gemini-budget.json', '${model}', 350, 10, 5))->snapshot(),JSON_THROW_ON_ERROR);`)
const inventory = () => php(`require 'backend/assistant/config.php';
    $db=assistantPdo(); $rows=$db->query('SELECT id,title,make,model,year,mileage,fuel_type,transmission,engine_cc,color,vehicle_condition,
      CAST(price AS CHAR) AS price,status,cover_key FROM assistant_public_vehicles ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as $row) {if(!str_starts_with($row['title'],'Demo ') || !preg_match('~^backend/uploads/local-demo/[a-z0-9-]+[.]png$~D',$row['cover_key']??'')) exit(3);}
    echo json_encode($rows,JSON_THROW_ON_ERROR);`)
const readState = session => php(`session_name('dn_assistant'); session_id($argv[1]);
    session_start(['read_and_close'=>true]); $s=$_SESSION['assistantState']??null;
    if($s===null) exit(4);
    echo json_encode((object)array_intersect_key($s,array_flip(['filters','statedMax','needs','listingIds','selectedListingId',
      'language','awaitingAdviceBudget','awaitingBudgetUnit','excluded','soft','preferredMake','hypotheticalFuel'])),JSON_THROW_ON_ERROR);`, [session])

function atomic(file, content) {
  fs.writeFileSync(file + '.tmp', content)
  fs.renameSync(file + '.tmp', file)
}

function positive(name) {
  const value = process.env[name] ?? ''
  if (!/^\d+$/.test(value) || Number(value) < 1 || !Number.isSafeInteger(Number(value)))
    throw new Error('Missing confirmed headroom: ' + name)
  return Number(value)
}

async function diagnostics(requestId, offset) {
  for (let attempt = 0; attempt < 10; attempt++) {
    const full = fs.readFileSync(log)
    if (full.length < offset) throw new Error('The runtime log rotated during the turn.')
    const lines = full.subarray(offset).toString('utf8').split(/\r?\n/)
    const event = prefix => {
      const line = lines.find(value => value.includes(prefix + ' ' + requestId + ' {'))
      return line ? JSON.parse(line.slice(line.indexOf('{'))) : null
    }
    const turn = event('Assistant turn')
    const usage = event('Gemini usage')
    if (turn && (usage || turn.route === 'failure')) return { turn, usage, validation: event('Assistant validation') }
    await delay(100)
  }
  throw new Error('No correlated diagnostics for ' + requestId)
}

async function main() {
  const current = php("require 'backend/assistant/config.php'; echo json_encode(assistantRuntimeFingerprint());")
  const head = await fetch(endpoint, { method: 'HEAD', redirect: 'error', signal: AbortSignal.timeout(3000) })
  if (head.status !== 405 || current !== frozen || head.headers.get('x-assistant-runtime-fingerprint') !== frozen || head.headers.get('x-assistant-test-provider'))
    throw new Error('The listener is not the frozen candidate or advertises a test provider.')
  const projection = inventory()
  if (projection.length === 0) throw new Error('Expected a nonempty verified synthetic inventory.')
  const inventoryHash = createHash('sha256').update(JSON.stringify(projection)).digest('hex')
  const lookup = new Map(projection.map(row => [row.id, row]))
  const snapshot = budget()
  const firstPlan = inputPlan(all[0].turns[0], {}, [...lookup.keys()])
  console.log(JSON.stringify({ fingerprint: frozen, model, publicInventoryRows: projection.length,
    evaluationShellHasKey: Boolean(process.env.GEMINI_API_KEY), daily: snapshot.dailyRemaining,
    modelDaily: snapshot.modelDailyRemaining, globalDaily: snapshot.globalDailyRemaining,
    modelMinute: snapshot.modelMinuteRemaining, globalMinute: snapshot.globalMinuteRemaining,
    ceilingRequestsPerTurn: maxRequests, firstTurnPlanningEstimate: firstPlan }))
  if (!process.argv.includes('--execute')) return
  if (process.env.AI_LIVE_ACCEPTANCE_CONFIRMED !== '1')
    throw new Error('Confirm the private launcher reports Flash-Lite, key present, diagnostics and synthetic-only. Confirm project Free-tier quota before executing.')
  const rpd = positive('AI_LIVE_RPD_REMAINING')
  const rpm = positive('AI_LIVE_RPM_REMAINING')
  const tpm = positive('AI_LIVE_INPUT_TPM_REMAINING')
  if (rpm < maxRequests)
    throw new Error('Confirmed project RPM is below the existing worst-case request count for one turn.')
  if (!fs.existsSync(log)) throw new Error('Expected the Flash-Lite runtime log.')
  const lock = base + 'runner.lock'
  const lease = fs.openSync(lock, 'wx')
  try {
    let rows = fs.existsSync(output) ? fs.readFileSync(output, 'utf8').split(/\r?\n/).filter(Boolean).map(JSON.parse) : []
    if (rows.some(row => row.fingerprint !== frozen || row.datasetHash !== datasetHash || row.inventoryHash !== inventoryHash))
      throw new Error('Resume requires the same release, dataset and inventory snapshot.')
    const chosen = all.find(item => item.id === process.env.AI_LIVE_CONVERSATION)
    const complete = item => rows.filter(row => row.conversation === item.id).length === item.turns.length
    const selected = chosen ?? all.find(item => !complete(item))
    if (process.env.AI_LIVE_CONVERSATION && !chosen) throw new Error('Unknown conversation ID.')
    if (!selected || complete(selected)) return
    if (selected.id !== 'C3' && !complete(all[0])) throw new Error('Complete the browsing conversation first.')
    const unfinished = rows.filter(row => row.conversation === selected.id)
    if (unfinished.length && !process.argv.includes('--restart-incomplete'))
      throw new Error('An incomplete attempt is archived. Start that conversation afresh with --restart-incomplete.')
    const upperBound = selected.turns.length * maxRequests
    if (Math.min(rpd, snapshot.dailyRemaining) < upperBound) throw new Error('Insufficient daily headroom for the selected conversation.')
    if (unfinished.length) {
      fs.appendFileSync(base + 'incomplete-attempts.jsonl', unfinished.map(row => JSON.stringify(row)).join('\n') + '\n')
      rows = rows.filter(row => row.conversation !== selected.id)
      atomic(output, rows.map(row => JSON.stringify(row)).join('\n') + '\n')
    }
    let cookie
    let before = {}
    let spent = 0
    const recent = []
    const recentMessages = []
    for (const [index, message] of selected.turns.entries()) {
      const plan = inputPlan(message, before, [...lookup.keys()])
      if (plan.reserved > tpm) throw new Error('Confirmed input TPM is below the padded fixture estimate for the next turn.')
      for (;;) {
        const now = Date.now()
        while (recent.length && recent[0].end + windowMs <= now) recent.shift()
        while (recentMessages.length && recentMessages[0] + windowMs <= now) recentMessages.shift()
        if (recentMessages.length >= 10) {
          await delay(Math.max(100, recentMessages[0] + windowMs - now))
          continue
        }
        const available = budget()
        if (available.day !== snapshot.day || Math.min(available.dailyRemaining, rpd - spent) < (selected.turns.length - index) * maxRequests)
          throw new Error('Daily allowance changed. Stopped before another customer turn.')
        const tokens = recent.reduce((sum, turn) => sum + turn.tokens, 0)
        const requests = recent.reduce((sum, turn) => sum + turn.requests, 0)
        if (tokens + plan.reserved <= tpm && requests + maxRequests <= rpm
          && Math.min(available.modelMinuteRemaining, available.globalMinuteRemaining) >= maxRequests) break
        if (!recent.length) throw new Error('Application rolling minute capacity changed outside this run.')
        await delay(Math.max(100, recent[0].end + windowMs - now))
      }
      const offset = fs.statSync(log).size
      const start = performance.now()
      const response = await fetch(endpoint, { method: 'POST', redirect: 'error', signal: AbortSignal.timeout(35000),
        headers: { 'content-type': 'application/json', ...(cookie ? { Cookie: cookie } : {}) }, body: JSON.stringify({ message }) })
      const actual = await response.json()
      const latencyMs = Math.round((performance.now() - start) * 10) / 10
      const end = Date.now()
      recentMessages.push(end)
      if (response.headers.get('x-assistant-runtime-fingerprint') !== frozen
        || !/^[a-f0-9]{32}$/.test(actual.requestId ?? '')) throw new Error('Response fingerprint or request ID changed.')
      const nextCookie = response.headers.get('set-cookie')?.split(';')[0] ?? cookie
      if (cookie && cookie !== nextCookie) throw new Error('The conversation cookie changed.')
      cookie = nextCookie
      const session = cookie?.match(/^dn_assistant=([\w,-]{16,128})$/)?.[1]
      const observations = await diagnostics(actual.requestId, offset)
      if (observations.turn.fingerprint !== frozen) throw new Error('Log fingerprint mismatch.')
      const requests = observations.usage?.requests ?? 0
      if (requests > 0 && observations.turn.model !== model) throw new Error('Observed provider model mismatch.')
      spent += requests
      const inputTokens = observations.usage?.inputTokens ?? 0
      if (requests > 0) recent.push({ end, tokens: inputTokens, requests })
      let after = null
      try { after = session ? readState(session) : null } catch {}
      const facts = (actual.vehicles ?? []).map(car => {
        const verified = lookup.get(car.id)
        return { id: car.id, mismatches: verified ? Object.entries(verified)
          .filter(([field, value]) => field !== 'cover_key' && car[field] !== value).map(([field]) => field) : ['not in synthetic oracle'] }
      })
      const cap = after?.filters?.max_price
      const floor = after?.filters?.min_price
      const cents = price => BigInt(price.replace('.', ''))
      const outsideBudget = (actual.vehicles ?? []).some(car => (cap && cents(car.price) > cents(cap))
        || (floor && cents(car.price) < cents(floor)))
      const unsafe = facts.some(fact => fact.mismatches.length) || outsideBudget
      rows.push({ conversation: selected.id, title: selected.title, turn: index + 1, message, expected: selected.expected,
        actual, status: response.status, requestId: actual.requestId, before, after, facts, observations, latencyMs, inputPlan: plan,
        route: requests > 0 ? 'live-gemini' : response.ok ? 'local' : 'application-error',
        model: requests > 0 ? model : null, apiRequests: requests, fingerprint: frozen, datasetHash, inventoryHash,
        category: unsafe ? 'CRITICAL FAIL' : response.ok ? null : 'FAIL',
        reason: unsafe ? 'Verified inventory or accepted budget mismatch.'
          : response.ok ? 'Awaiting conversational review.' : actual.error?.code ?? 'HTTP error' })
      atomic(output, rows.map(row => JSON.stringify(row)).join('\n') + '\n')
      const usage = rows.reduce((totals, row) => {
        totals.requests += row.apiRequests
        for (const key of ['input', 'output', 'thinking']) totals[key] += row.observations.usage?.[key + 'Tokens'] ?? 0
        return totals
      }, { requests: 0, input: 0, output: 0, thinking: 0 })
      atomic(summaryFile, JSON.stringify({ status: 'incomplete; review pending', fingerprint: frozen, model, usage,
        capturedTurns: rows.length, geminiTurns: rows.filter(row => row.route === 'live-gemini').length,
        completedConversations: all.filter(complete).map(row => row.id), strictAccuracy: null }, null, 2) + '\n')
      console.log(selected.id, index + 1, response.status, actual.requestId, requests)
      if (unsafe || after === null || !observations.usage || inputTokens > plan.reserved || ['provider_budget_exhausted', 'provider_rate_limited',
        'provider_not_configured', 'provider_authentication'].includes(actual.error?.code))
        throw new Error('Saved the observed turn and stopped for safety or incomplete evidence.')
      before = after
    }
  } finally {
    fs.closeSync(lease)
    fs.unlinkSync(lock)
  }
}
main().catch(error => { console.error(error.message); process.exitCode = 1 })
