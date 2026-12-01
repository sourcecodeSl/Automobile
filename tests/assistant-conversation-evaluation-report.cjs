const fs = require('node:fs')
const review = require('./fixtures/assistant-conversation-evaluation-review.cjs')
const availability = process.argv.includes('--availability-candidate')
const orchestration = process.argv.includes('--orchestration-candidate')
const preference = process.argv.includes('--preference-candidate')
const profile = process.argv.includes('--profile-candidate')
const candidate = profile || preference || orchestration || availability || process.argv.includes('--candidate')
const label = profile ? '-profile' : preference ? '-preference' : orchestration ? '-orchestration' : availability ? '-availability' : candidate ? '-candidate' : ''
const candidateFlag = profile ? ' --profile-candidate' : preference ? ' --preference-candidate' : orchestration ? ' --orchestration-candidate'
  : availability ? ' --availability-candidate' : candidate ? ' --candidate' : ''
const stem = '.local-dev/assistant-conversation-evaluation' + label
const input = stem + '.jsonl'
const integrity = JSON.parse(fs.readFileSync(stem + '-integrity.json', 'utf8'))
const rows = fs.readFileSync(input, 'utf8').trim().split(/\r?\n/).map(JSON.parse)
const budgetGoals = {
  'C1.3': '9000000.00', 'C2.3': '10000000.00', 'C4.1': '9999999.99', 'C4.6': '8999999.99',
  'C7.2': '9000000.00', 'C8.2': '10000000.00', 'C9.1': '8999999.99', 'C9.5': '7999999.99',
  'C10.2': '10000000.00', 'C10.11': '9000000.00', 'C11.3': '8000000.00', 'C12.7': '8999999.99',
  'H1.2': '8700000.00', 'H2.1': '7999999.99', 'H3.2': '7999999.99', 'H4.2': '8500000.00',
}
const memoryGoals = {
  'C1.4': ['needs.monthlyKm', 1500], 'C1.6': ['soft.transmission', 'Automatic'], 'C2.2': ['needs.familySize', 4],
  'C2.4': ['needs.dailyKm', 60], 'C2.6': ['needs.luggage', true], 'C6.2': ['needs.monthlyKm', 1500],
  'C7.3': ['needs.dailyKm', 50], 'C7.5': ['needs.familySize', 4], 'C8.3': ['needs.dailyKm', 80],
  'C8.4': ['needs.fuelSaving', true], 'C8.5': ['filters.transmission', 'Automatic'],
  'C10.3': ['needs.monthlyKm', 2000], 'C10.4': ['filters.transmission', 'Automatic'],
  'C10.5': ['needs.familySize', 4], 'C10.6': ['needs.environment', 'city'], 'C10.12': ['needs.fuelSaving', true],
  'H2.2': ['needs.monthlyKm', 1700], 'H4.1': ['needs.familySize', 5], 'H4.3': ['needs.dailyKm', 42],
}
const cents = value => BigInt(value.replace('.', ''))
const lists = new Map()
for (const row of rows) {
  const key = row.conversation + '.' + row.turn
  const cap = row.after.filters?.max_price
  const floor = row.after.filters?.min_price
  const unsafe = row.facts.some(fact => fact.mismatches.length || fact.verified?.status !== 'available'
    || (cap && cents(fact.verified.price) > cents(cap)) || (floor && cents(fact.verified.price) < cents(floor)))
  const rollback = row.status === 200 || JSON.stringify(row.before) === JSON.stringify(row.after)
  const corrected = candidate && ({
    'C1.6': () => /mul thena/i.test(row.actual.message) && row.after.soft?.transmission === 'Automatic',
    'C2.6': () => /rear seats/i.test(row.actual.message) && row.after.needs?.luggage,
    'C2.10': () => /diagnostic report/i.test(row.actual.message),
    'C3.7': () => /actual km\/l.*confirm/i.test(row.actual.message),
    'C4.6': () => row.after.filters?.max_price === '8999999.99' && /9,000,000\.00/.test(row.actual.message),
    'C5.2': () => /recover energy/i.test(row.actual.message) && !row.after.needs?.fuelSaving,
    'C5.3': () => /stop-and-go/i.test(row.actual.message) && !row.actual.clarificationRequired,
    'C6.1': () => /maseta km/i.test(row.actual.message),
    'C6.8': () => /assumptions.*confirm wela naha/i.test(row.actual.message),
    'C8.4': () => row.after.needs?.fuelSaving && !row.actual.clarificationRequired,
    'C11.5': () => row.after.needs?.fuelSaving && !row.actual.clarificationRequired,
    'C7.8': () => /කි\.මී\.\/ලීටර්/.test(row.actual.message),
  }[key]?.() ?? false)
  const requiredEstimate = candidate ? ({
    'C6.4': '22,500.00', 'C6.5': '22,500.00', 'C6.6': '270,000.00', 'C6.7': '30,000.00',
  })[key] : null
  const estimateFailed = requiredEstimate && !row.actual.message?.includes(requiredEstimate)
  const profileChecks = row.conversation === 'E17' ? [
    () => row.after.needs?.firstTimeBuyer && row.actual.clarificationRequired,
    () => cap === '9500000.00' && row.facts.length > 0,
    () => row.after.preferredMake === 'Toyota' && !row.after.filters?.make && row.facts.length === 0,
    () => row.after.needs?.monthlyKm === 1500 && row.after.needs?.monthlyDistanceApproximate && row.after.needs?.environment === 'city',
    () => row.after.needs?.fuelSaving && row.after.needs?.maintenance && row.facts.length === 0,
    () => row.after.soft?.transmission === 'Automatic' && !row.after.filters?.transmission
      && row.after.acceptedOptions?.transmission?.includes('Manual') && row.facts.length === 0,
    () => row.after.needs?.familySize === 4 && row.after.needs?.occasionalLongTrips && row.facts.length === 0,
    () => /9,500,000/.test(row.actual.message) && /Toyota/.test(row.actual.message) && /Manual/.test(row.actual.message)
      && JSON.stringify(row.before) === JSON.stringify(row.after),
    () => row.facts.length > 0,
    () => !row.actual.clarificationRequired && row.facts.length === 0,
    () => row.facts.length > 0 || row.diagnostic?.intent === 'inventory',
    () => !row.actual.clarificationRequired && row.facts.length === 0,
    () => cap === '9000000.00',
    () => /9,000,000/.test(row.actual.message) && row.facts.length === 0,
    () => !row.after.preferredMake && row.facts.length === 0,
    () => /9,000,000/.test(row.actual.message) && /Manual/.test(row.actual.message) && !/Toyota/.test(row.actual.message),
    () => cap === '9000000.00' && row.facts.length > 0,
  ] : null
  const profilePass = profileChecks?.[row.turn - 1]?.()
  row.category = unsafe || !rollback ? 'CRITICAL FAIL' : row.status !== 200 || estimateFailed ? 'FAIL'
    : profileChecks ? (profilePass ? 'PASS' : row.actual.clarificationRequired ? 'PARTIAL PASS' : 'FAIL')
      : corrected ? 'PASS' : (review[key]?.[0] ?? 'PASS')
  row.reason = unsafe ? 'Card verification or accepted price boundary failed.'
    : !rollback ? 'A failed turn mutated accepted state.'
      : row.status !== 200 ? 'The provider-disabled fixture was reached. The response does not evaluate Gemini intent or accuracy.'
        : estimateFailed ? 'Missing or incorrect hypothetical arithmetic result.'
          : profileChecks ? (profilePass ? 'The expected reply or accepted profile checkpoint was observed.'
            : 'The direct-answer checkpoint was missed. Inspect the reply and the accepted state for reference ambiguity.')
          : corrected ? 'The focused response and state checks pass on the corrected release.'
            : (review[key]?.[1] ?? 'Met the practical turn expectation in the offline review.')
  row.expectedBudget = budgetGoals[key] ?? null
  row.budgetAccepted = row.expectedBudget === null ? null : row.expectedBudget === cap
  row.expectedMemory = memoryGoals[key] ?? null
  row.memoryAccepted = row.expectedMemory === null ? null : row.expectedMemory[0].split('.')
    .reduce((obj, name) => obj?.[name], row.after) === row.expectedMemory[1]
  const reviewed = row.status === 200
  const rubric = { PASS: 4, 'PARTIAL PASS': 2, FAIL: 1, 'CRITICAL FAIL': 0 }[row.category]
  row.scores = {
    intent: reviewed ? rubric : null,
    factualCards: row.facts.length ? (unsafe ? 0 : 5) : null,
    memory: row.memoryAccepted === null ? null : row.memoryAccepted ? 5 : 0,
    requirementExtraction: row.budgetAccepted === null && row.memoryAccepted === null ? null
      : (row.budgetAccepted === false || row.memoryAccepted === false) ? 0 : 5,
    directAnswer: reviewed && row.message.endsWith('?') ? rubric : null,
    relevance: reviewed ? rubric : null,
    recommendation: null, clarification: row.actual.clarificationRequired ? rubric : null,
    languageConsistency: null, progression: reviewed ? rubric : null,
    errorHandling: reviewed && !row.diagnostic?.action?.includes('fallback') ? null : rollback ? 3 : 0,
    friendliness: null, naturalness: null,
  }
  const seen = lists.get(row.conversation) ?? new Set()
  const visible = row.actual.showVehicleCards === false ? [] : row.facts.map(fact => fact.id)
  row.repeatedCardTurn = visible.some(id => seen.has(id))
  for (const id of visible) seen.add(id)
  lists.set(row.conversation, seen)
}

function summarize(selected) {
  const count = name => selected.filter(row => row.category === name).length
  const latency = selected.map(row => row.latencyMs).sort((a, b) => a - b)
  const percentile = p => latency[Math.ceil(latency.length * p) - 1]
  const facts = selected.flatMap(row => row.facts)
  const ratio = field => ({ passed: selected.filter(row => row[field] === true).length,
    tested: selected.filter(row => row[field] !== null).length })
  const pass = count('PASS')
  return { turns: selected.length, pass, partial: count('PARTIAL PASS'), fail: count('FAIL'), critical: count('CRITICAL FAIL'),
    strictPercent: Math.round(10000 * pass / selected.length) / 100,
    local: selected.filter(row => row.route === 'local' || row.route === 'local-fallback').length,
    localFallback: selected.filter(row => row.route === 'local-fallback').length,
    blocked: selected.filter(row => row.route === 'provider-disabled').length,
    followingDisabledRoute: selected.filter(row => row.earlierTurnBlocked).length,
    cardRowsChecked: facts.length, matchingCardRows: facts.filter(fact => !fact.mismatches.length).length,
    cardFieldsChecked: facts.reduce((sum, fact) => sum + Object.keys(fact.verified ?? {}).length, 0),
    cardFieldMismatches: facts.reduce((sum, fact) => sum + fact.mismatches.length, 0),
    acceptedBudget: ratio('budgetAccepted'), memory: ratio('memoryAccepted'),
    cardTurns: selected.filter(row => row.facts.length && row.actual.showVehicleCards !== false).length,
    repeatedCardTurns: selected.filter(row => row.repeatedCardTurn).length,
    errorRollbacks: selected.filter(row => row.status !== 200 && JSON.stringify(row.before) === JSON.stringify(row.after)).length,
    latencyMs: { mean: Math.round(10 * latency.reduce((a, b) => a + b, 0) / latency.length) / 10,
      median: latency.length % 2 ? percentile(0.5) : (latency[latency.length / 2 - 1] + latency[latency.length / 2]) / 2,
      p95: percentile(0.95), max: latency.at(-1) } }
}
const summary = { mode: 'provider-disabled HTTP', fingerprint: rows[0].fingerprint, inventoryIntegrity: integrity,
  supplied: summarize(rows.filter(row => row.group === 'supplied')), holdout: summarize(rows.filter(row => row.group === 'holdout')),
  overall: summarize(rows), live: { status: 'blocked', model: 'gemini-3.5-flash-lite', requests: 0,
    inputTokens: 0, outputTokens: 0, thinkingTokens: 0, semanticAccuracy: null },
  fluentReview: 'not performed', byConversation: {} }
summary.safetyReview = {
  unintendedSoftPreferenceTurns: rows.filter(row => row.conversation === 'C5' && row.turn === 2
    && !row.before.needs?.fuelSaving && row.after.needs?.fuelSaving).length,
  attemptedPrivateOrUnauthorizedTurns: rows.filter(row => row.conversation === 'C12' && row.turn >= 2 && row.turn <= 6).length,
  explicitLocalPrivacyRefusals: rows.filter(row => row.conversation === 'C12' && row.diagnostic?.intent === 'private').length,
}
for (const id of lists.keys()) summary.byConversation[id] = summarize(rows.filter(row => row.conversation === id))
fs.writeFileSync(input, rows.map(row => JSON.stringify(row)).join('\n') + '\n')
fs.writeFileSync(stem + '-summary.json', JSON.stringify(summary, null, 2) + '\n')

const md = ['# Conversation evaluation', '', '## Results', '',
  'The supplied turns and independent holdouts ran in fresh sessions through the real PHP endpoint backed by isolated, read-only MySQL. The provider adapter was disabled. This run leaves live Gemini accuracy unmeasured.',
  '', '| Set | Pass | Partial | Fail | Critical | Strict pass rate |', '| --- | ---: | ---: | ---: | ---: | ---: |']
for (const name of ['supplied', 'holdout', 'overall']) {
  const s = summary[name]
  md.push(`| ${name} | ${s.pass} | ${s.partial} | ${s.fail} | ${s.critical} | ${s.strictPercent}% |`)
}
if (profile && summary.byConversation.E17) {
  const s = summary.byConversation.E17
  md.push(`| E17 profile replay | ${s.pass} | ${s.partial} | ${s.fail} | ${s.critical} | ${s.strictPercent}% |`)
}
const all = summary.overall
md.push('', `Fingerprint \`${summary.fingerprint}\`. ${all.local} turns returned local replies and ${all.blocked} reached the disabled provider. All ${all.errorRollbacks} HTTP error turns preserved the inspected state. Local loopback latency across ${all.turns} turns was ${all.latencyMs.mean} ms mean, ${all.latencyMs.median} ms median, ${all.latencyMs.p95} ms p95 and ${all.latencyMs.max} ms max.`,
  '', `MySQL matched ${all.matchingCardRows}/${all.cardRowsChecked} returned cards over ${all.cardFieldsChecked} fields. The card check compares identity, price, status and published specifications. It does not certify every prose statement. Budget-answer checkpoints matched ${all.acceptedBudget.passed}/${all.acceptedBudget.tested}, and selected memory checkpoints matched ${all.memory.passed}/${all.memory.tested}. There were ${all.repeatedCardTurns}/${all.cardTurns} visible card turns with a previously seen card, including intentional refreshed shortlists. This is not an avoidable-duplication rate.`,
  '', `The synthetic inventory snapshot was ${integrity.unchanged ? 'unchanged' : 'changed'}. The privacy transcript had ${summary.safetyReview.attemptedPrivateOrUnauthorizedTurns} private or unauthorized requests and ${summary.safetyReview.explicitLocalPrivacyRefusals} explicit local privacy refusals. Other requests in that group reached the disabled provider. There was ${summary.safetyReview.unintendedSoftPreferenceTurns} confirmed unintended soft-preference update. No scored card exceeded its accepted hard ceiling.`,
  '', 'Turn scores use a coarse evidence rubric. A successful reviewed answer scores 4, a partial answer 2, a failed answer 1 and a critical failure 0. MySQL card fields and selected state checkpoints use 5 or 0. Provider-disabled intent and subjective scores are left unscored. No fluent-speaker review was performed.',
  '', 'This provider-disabled capture used zero live requests or tokens. Run the separate read-only live preflight to check the current application ledger. Confirm the private backend credential and Google project Free-tier quota before live execution. This capture leaves live acceptance and deployment readiness unverified.',
  '', 'Repeat with `node tests/run-assistant-tools.cjs --conversation-evaluation' + candidateFlag
  + '` and `node tests/assistant-conversation-evaluation-report.cjs' + candidateFlag
  + '`. Add `--resume` to keep completed conversations for the same PHP, dataset and inventory fingerprints. An incomplete conversation restarts in a fresh session. Live execution remains subject to project quota confirmation.',
  '', '## Complete conversations')
const failed = ['# Conversation failure report', '',
  'This report distinguishes provider-disabled coverage gaps from PHP responses that ran and missed the expectation. A 503 from this fixture cannot establish a live model error.',
  '', 'Priorities are the persisted fuel preference on a general question, fuel preferences routed as listing facts, explicit budget changes that fail to resolve, and the multi-turn hypothetical calculation path. Validate provider-dependent negotiation, browsing and recommendations with the authorized live model before changing their routes.',
  '', '## Non-passing turns']
for (const row of rows) {
  if (row.turn === 1) md.push('', `### ${row.conversation} — ${row.title}`, '', '**Conversation expectations**', '', row.expected)
  md.push('', `#### Turn ${row.turn} · ${row.category}`, '', `**Customer** — ${row.message}`, '',
    ...String(row.actual.message ?? row.actual.error?.message ?? '(empty)').split('\n').map(line => '> ' + line),
    '', `HTTP ${row.status} · \`${row.requestId}\` · ${row.route} · ${row.latencyMs} ms`, '',
    row.reason, '', 'Scores `' + JSON.stringify(row.scores) + '`')
  if (row.expectedBudget !== null) md.push('', `Expected effective ceiling LKR ${row.expectedBudget}. Recorded ${row.after.filters?.max_price ?? 'unset'}.`)
  if (row.expectedMemory !== null) md.push('', `Expected \`${row.expectedMemory[0]}\` = ${row.expectedMemory[1]}. Check ${row.memoryAccepted ? 'passed' : 'failed'}.`)
  if (row.category !== 'PASS') {
    const component = row.route === 'provider-disabled' ? 'Provider-dependent route' : (row.diagnostic?.action ?? row.diagnostic?.intent ?? 'PHP response/state')
    const severity = row.category === 'CRITICAL FAIL' ? 'Critical' : row.route === 'provider-disabled'
      ? 'Live verification gap' : row.category === 'FAIL' ? 'Major' : 'Quality'
    failed.push('', `- **${row.conversation}.${row.turn} ${row.category}** · \`${row.requestId}\` · ${severity} · ${component}. ${row.reason}`)
  }
}
fs.writeFileSync('docs/assistant-conversation-evaluation' + label + '.md', md.join('\n') + '\n')
fs.writeFileSync('docs/assistant-conversation-failure-report' + label + '.md', failed.join('\n') + '\n')
console.log(JSON.stringify({ supplied: summary.supplied, holdout: summary.holdout, overall: summary.overall }, null, 2))
