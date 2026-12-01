const fs = require('node:fs')
const path = require('node:path')
const { randomBytes } = require('node:crypto')
const { spawnSync } = require('node:child_process')

const root = path.resolve(__dirname, '..')
const local = path.join(root, '.local-dev')
const suffix = randomBytes(6).toString('hex')
const database = 'automobile_ai_test_' + suffix
const reader = 'ai_test_' + suffix
const password = randomBytes(24).toString('hex')
const bootstrap = fs.readFileSync(path.join(local, 'mysql-first-start.sql'), 'ascii')
const rootPassword = bootstrap.match(/^ALTER USER 'root'@'localhost' IDENTIFIED BY '([a-f0-9]{48})';\r?$/m)?.[1]
if (!rootPassword) throw new Error('Isolated local MySQL bootstrap credential not found')
const defaults = path.join(local, database + '.ini')
fs.writeFileSync(defaults, '[client]\npassword=' + rootPassword + '\n', { flag: 'wx' })

function mysql(sql) {
  const result = spawnSync('mysql.exe', [
    '--defaults-file=' + defaults, '--protocol=MEMORY', '--shared-memory-base-name=AutomobileLocal33317',
    '--user=root', '--database=automobile_local', '--batch', '--skip-column-names', '--default-character-set=utf8mb4',
  ], { input: sql, encoding: 'utf8', env: { ...process.env, MYSQL_TEST_LOGIN_FILE: path.join(local, 'no-login-file') } })
  if (result.status !== 0) {
    throw new Error('Disposable MySQL fixture operation failed (' + (result.stderr?.match(/ERROR (\d+)/)?.[1] ?? result.error?.code ?? 'unknown') + ')')
  }
  return result.stdout.trim()
}

function runPhp(mode, script = 'tests/assistant-tools.php') {
  const result = spawnSync(path.join(local, 'php', 'php.exe'), [
    '-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=pdo_mysql',
    ...(['live', 'acceptance-live'].includes(mode) ? ['-d', 'extension=curl'] : []), script, mode,
  ], { cwd: root, stdio: 'inherit', env: { ...process.env, AUTOMOBILE_TEST_DB: database, AUTOMOBILE_TEST_PASSWORD: password } })
  if (result.status !== 0) throw new Error('Day 2 PHP tool checks failed')
}

function literal(value) {
  if (value === null) return 'NULL'
  if (Number.isSafeInteger(value)) return String(value)
  if (typeof value === 'string') return "CONVERT(X'" + Buffer.from(value).toString('hex') + "' USING utf8mb4)"
  throw new Error('Unexpected fixture value type')
}

let ownsSchema = false
let ownsReader = false
try {
  const [port, name, data] = mysql('SELECT @@port, DATABASE(), @@datadir;').split('\t')
  if (port !== '33317' || name !== 'automobile_local'
    || path.resolve(data).toLowerCase() !== path.join(local, 'mysql-data').toLowerCase()) {
    throw new Error('Target is not the isolated local instance')
  }
  mysql('CREATE DATABASE ' + database + ' CHARACTER SET utf8mb4;')
  ownsSchema = true
  const source = fs.readFileSync(path.join(root, 'backend', 'config', 'create_sale_vehicles.sql'), 'utf8')
  const views = fs.readFileSync(path.join(root, 'scripts', 'assistant-public-inventory.sql'), 'utf8')
  const rows = require('./fixtures/assistant-vehicles.json')
  if (rows.length < 30 || rows.some(row => !row.title.startsWith('Synthetic '))) throw new Error('Synthetic fixture required')
  const fields = ['id', 'title', 'make', 'model', 'year', 'mileage', 'fuel_type', 'transmission', 'engine_cc',
    'color', 'vehicle_condition', 'price', 'status', 'sort_order']
  const values = rows.map(row => [...fields.map(field => literal(row[field])), literal('backend/uploads/sale_vehicles/synthetic.png')].join(','))
  mysql(`USE ${database}; ${source} ${views}
    INSERT INTO sale_vehicles (${fields.join(',')},cover_path) VALUES (${values.join('),(')});
    INSERT INTO sale_vehicle_images (vehicle_id,file_path) VALUES (101,'backend/uploads/sale_vehicles/synthetic.png');
    CREATE TABLE customers (id INT);`)
  mysql(`CREATE USER '${reader}'@'127.0.0.1' IDENTIFIED BY '${password}';`)
  ownsReader = true
  mysql(`GRANT SELECT ON ${database}.assistant_public_vehicles TO '${reader}'@'127.0.0.1';
    GRANT SELECT ON ${database}.assistant_public_images TO '${reader}'@'127.0.0.1';`)
  runPhp('baseline')
  if (process.argv.includes('--conversation-evaluation')) {
    const inventory = () => mysql(`SELECT * FROM ${database}.sale_vehicles ORDER BY id; SELECT * FROM ${database}.sale_vehicle_images ORDER BY id;`)
    const before = inventory()
    const result = spawnSync(process.execPath, ['tests/assistant-conversation-evaluation.cjs',
      ...process.argv.filter(arg => ['--resume', '--candidate', '--availability-candidate',
        '--orchestration-candidate', '--preference-candidate', '--profile-candidate'].includes(arg))], { cwd: root, stdio: 'inherit',
      env: { ...process.env, AUTOMOBILE_TEST_DB: database, AUTOMOBILE_TEST_PASSWORD: password } })
    if (result.status !== 0) throw new Error('Conversation evaluation failed')
    const unchanged = inventory() === before
    const integrityFile = path.join(local, 'assistant-conversation-evaluation'
      + (process.argv.includes('--profile-candidate') ? '-profile'
        : process.argv.includes('--preference-candidate') ? '-preference'
        : process.argv.includes('--orchestration-candidate') ? '-orchestration'
        : process.argv.includes('--availability-candidate') ? '-availability'
        : process.argv.includes('--candidate') ? '-candidate' : '') + '-integrity.json')
    if (!process.argv.includes('--resume') || !fs.existsSync(integrityFile)) {
      fs.writeFileSync(integrityFile, JSON.stringify({
        checkedDuringCapture: !process.argv.includes('--resume'), unchanged,
      }) + '\n')
    }
    if (!unchanged) throw new Error('Synthetic inventory changed during evaluation')
    return
  }
  if (process.argv.some(arg => ['--availability-browser', '--reliability-browser', '--memory-browser', '--systematic-browser'].includes(arg))) {
    const mode = process.argv.includes('--availability-browser') ? '--availability'
      : process.argv.includes('--systematic-browser') ? '--systematic'
      : process.argv.includes('--memory-browser') ? '--memory' : '--reliability'
    const browser = spawnSync(process.execPath, ['tests/assistant-day-9-browser.cjs', mode], { cwd: root,
      stdio: 'inherit', env: { ...process.env, AUTOMOBILE_TEST_DB: database, AUTOMOBILE_TEST_PASSWORD: password } })
    if (browser.status !== 0) throw new Error('Reliability browser replay failed')
    return
  }
  if (process.argv.includes('--advisor')) {
    runPhp('baseline', 'tests/assistant-advisor.php')
    return
  }
  if (process.argv.includes('--needs')) {
    runPhp('baseline', 'tests/assistant-needs.php')
    if (process.argv.includes('--browser')) {
      const browser = spawnSync(process.execPath, ['tests/assistant-day-9-browser.cjs', '--needs'], { cwd: root, stdio: 'inherit',
        env: { ...process.env, AUTOMOBILE_TEST_DB: database, AUTOMOBILE_TEST_PASSWORD: password } })
      if (browser.status !== 0) throw new Error('Needs browser fixture failed')
    }
    return
  }
  if (process.argv.includes('--acceptance-offline')) {
    for (const mode of ['disabled', 'flash-quota', 'flash-lite-quota']) runPhp(mode, 'tests/assistant-live-acceptance.php')
    return
  }
  if (process.argv.includes('--acceptance-live')) {
    runPhp('acceptance-live', 'tests/assistant-live-acceptance.php')
    return
  }
  if (process.argv.includes('--quality') || process.argv.includes('--quality-holdout')) {
    runPhp(process.argv.includes('--quality-holdout') ? 'holdout' : 'baseline', 'tests/assistant-quality.php')
    return
  }
  if (process.argv.includes('--day8')) {
    runPhp('baseline', 'tests/assistant-day-8.php')
    return
  }
  if (process.argv.includes('--day9')) {
    const extras = [
      { ...rows[0], id: 201, title: 'Synthetic Diesel Fixture', make: 'Toyota', model: 'Hiace',
        year: 2019, mileage: 61000, fuel_type: 'Diesel', transmission: 'Manual', price: '8000000.00' },
      { ...rows[0], id: 202, title: 'Synthetic Unknown Fuel Fixture', make: 'Toyota', model: 'Unknown',
        year: null, mileage: null, fuel_type: null, color: null, price: '8100000.00' },
    ].map(row => [...fields.map(field => literal(row[field])), literal('backend/uploads/sale_vehicles/synthetic.png')].join(','))
    mysql(`INSERT INTO ${database}.sale_vehicles (${fields.join(',')},cover_path) VALUES (${extras.join('),(')});`)
    console.log('Day 9 isolated fixture query plan:', mysql(`EXPLAIN SELECT id FROM ${database}.assistant_public_vehicles
      WHERE price < 10000000.00 AND fuel_type <> 'Electric' ORDER BY mileage IS NULL, mileage, id LIMIT 25;`))
    runPhp('baseline', 'tests/assistant-day-9.php')
    if (process.argv.includes('--browser')) {
      const browser = spawnSync(process.execPath, ['tests/assistant-day-9-browser.cjs'], { cwd: root, stdio: 'inherit',
        env: { ...process.env, AUTOMOBILE_TEST_DB: database, AUTOMOBILE_TEST_PASSWORD: password } })
      if (browser.status !== 0) throw new Error('Day 9 browser fixture failed')
    }
    mysql(`UPDATE ${database}.sale_vehicles SET status='reserved' WHERE id=102;
      UPDATE ${database}.sale_vehicles SET price=11000000.00 WHERE id=107;`)
    runPhp('day9_freshness', 'tests/assistant-day-9.php')
    return
  }
  if (process.argv.includes('--budget-audit') || process.argv.includes('--budget-protection')) {
    runPhp(process.argv.includes('--budget-protection') ? 'budget-protection' : 'budget-audit', 'tests/assistant-budget-audit.php')
    return
  }
  if (process.argv.includes('--conversation')) runPhp('baseline', 'tests/assistant-conversation.php')
  if (process.argv.includes('--live-gemini')) {
    runPhp('live', 'tests/assistant-gemini-live.php')
    return
  }
  mysql(`UPDATE ${database}.sale_vehicles SET status='reserved' WHERE id=101;`)
  runPhp('status_changed')
  if (process.argv.includes('--conversation')) runPhp('status_changed', 'tests/assistant-conversation.php')
  mysql(`UPDATE ${database}.sale_vehicles SET status='sold' WHERE status='available';`)
  runPhp('empty')
} finally {
  try {
    const cleanup = [
      ownsReader ? `DROP USER '${reader}'@'127.0.0.1';` : '',
      ownsSchema ? `DROP DATABASE ${database};` : '',
    ].join(' ')
    if (ownsReader || ownsSchema) mysql(cleanup)
  } finally {
    fs.unlinkSync(defaults)
  }
}
