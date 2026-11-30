const fs = require('node:fs')
const path = require('node:path')
const { randomBytes } = require('node:crypto')
const { spawnSync } = require('node:child_process')

const local = path.resolve(__dirname, '../.local-dev')
const passwordFile = path.join(local, 'ai-db-password.txt')
if (fs.existsSync(passwordFile)) throw new Error('An assistant credential already exists. Run the tests to verify it.')
const init = fs.readFileSync(path.join(local, 'mysql-first-start.sql'), 'ascii')
const rootPassword = init.match(/^ALTER USER 'root'@'localhost' IDENTIFIED BY '([a-f0-9]{48})';\r?$/m)?.[1]
if (!rootPassword) throw new Error('Isolated local MySQL bootstrap credential not found')

const rootDefaults = path.join(local, 'mysql-assistant-setup.ini')
fs.writeFileSync(rootDefaults, `[client]\npassword=${rootPassword}\n`, { flag: 'wx' })
function mysql(sql) {
  const result = spawnSync('mysql.exe', [
    `--defaults-file=${rootDefaults}`, '--protocol=MEMORY', '--shared-memory-base-name=AutomobileLocal33317',
    '--user=root', '--database=automobile_local', '--batch', '--skip-column-names',
  ], { input: sql, encoding: 'utf8', env: { ...process.env, MYSQL_TEST_LOGIN_FILE: path.join(local, 'no-login-file') } })
  if (result.status !== 0) {
    const code = result.stderr?.match(/ERROR (\d+)/)?.[1] ?? result.error?.code ?? 'unknown'
    throw new Error(`Local MySQL setup failed (${code}). Review the isolated instance before retrying.`)
  }
  return result.stdout.trim()
}

try {
  const [port, database, data] = mysql('SELECT @@port, DATABASE(), @@datadir;').split('\t')
  if (port !== '33317' || database !== 'automobile_local'
      || path.resolve(data).toLowerCase() !== path.join(local, 'mysql-data').toLowerCase()) {
    throw new Error('Target is not the isolated local database')
  }
  const password = randomBytes(24).toString('hex')
  const views = fs.readFileSync(path.join(__dirname, 'assistant-public-inventory.sql'), 'utf8')
    .replaceAll('/sale_vehicles/', '/(sale_vehicles|local-demo)/')
  mysql(`${views}
CREATE USER 'automobile_ai_reader'@'127.0.0.1' IDENTIFIED BY '${password}';
GRANT SELECT ON automobile_local.assistant_public_vehicles TO 'automobile_ai_reader'@'127.0.0.1';
GRANT SELECT ON automobile_local.assistant_public_images TO 'automobile_ai_reader'@'127.0.0.1';`)
  fs.writeFileSync(passwordFile, password + '\n', { flag: 'wx' })
  console.log('Provisioned two local inventory views and a SELECT-only account.')
} finally {
  fs.unlinkSync(rootDefaults)
}
