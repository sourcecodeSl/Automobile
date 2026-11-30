const fs = require('node:fs')
const path = require('node:path')
const { createHash } = require('node:crypto')
const { execFileSync } = require('node:child_process')

const root = path.resolve(__dirname, '..')
const hash = value => createHash('sha256').update(value).digest('hex')
const read = file => fs.readFileSync(path.join(root, file))
const command = (file, args) => execFileSync(file, args, { cwd: root, encoding: 'utf8' }).trim()
const php = path.join(root, '.local-dev', 'php', 'php.exe')
const tracked = command('git', ['-c', 'core.quotepath=false', 'ls-files', '--cached', '--others', '--exclude-standard'])
  .split(/\r?\n/).filter(file =>
  /^(backend\/(assistant\/|api\/assistant)|front end\/src\/components\/assistant\/|scripts\/assistant|tests\/assistant)/.test(file))
const fileHashes = Object.fromEntries([...new Set([...tracked, 'tests/fixtures/assistant-day-9.json',
  'front end/package.json', 'front end/package-lock.json', 'package-lock.json', 'tests/run-assistant-tools.cjs',
  'front end/vite.config.ts', 'front end/src/pages/Invoices.tsx', 'front end/src/pages/Quotations.tsx',
  'front end/src/pages/VehicleModels.tsx'])]
  .sort().map(file => [file, hash(read(file))]))
const contracts = command(php, ['-n', '-r',
  'require "backend/assistant/InventoryTools.php"; $db = new class extends PDO { public function __construct() {} }; echo json_encode((new InventoryTools(new PublicInventory($db, 25)))->contracts(), JSON_THROW_ON_ERROR);'])
const assets = fs.readdirSync(path.join(root, 'front end/dist/assets')).sort()
console.log(JSON.stringify({
  candidate: 'RC1-local',
  baseCommit: command('git', ['rev-parse', 'HEAD']),
  trackedCodeFingerprint: hash(JSON.stringify(fileHashes)),
  evaluation: 'Day 5 v4 report namespace, existing strict and functional scorers',
  modelForFutureEvaluation: 'gemini-3.5-flash-lite',
  systemPromptSha256: hash(read('backend/assistant/system-prompt.php')),
  publicToolContractSha256: hash(contracts),
  runtimeConfigSourceSha256: hash(read('backend/assistant/config.php')),
  inventoryFixtureSha256: hash(read('tests/fixtures/assistant-vehicles.json')),
  day9ScenariosSha256: hash(read('tests/fixtures/assistant-day-9.json')),
  php: command(php, ['-n', '-r', 'echo PHP_VERSION;']),
  node: process.version,
  build: Object.fromEntries(assets.map(file => [file, hash(read('front end/dist/assets/' + file))])),
  sourceFiles: fileHashes,
}, null, 2))
