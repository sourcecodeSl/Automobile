const assert = require('node:assert/strict')
const { spawn, spawnSync } = require('node:child_process')
const { once } = require('node:events')
const fs = require('node:fs')
const https = require('node:https')
const path = require('node:path')

const root = path.resolve(__dirname, '..')
const local = path.join(root, '.local-dev')
const php = path.join(local, 'php', 'php.exe')

async function run() {
  const openssl = spawnSync('openssl', ['version'])
  if (openssl.error?.code === 'ENOENT') {
    console.log('SKIPPED: local Gemini transport TLS test requires OpenSSL CLI.')
    return
  }
  assert.equal(openssl.status, 0)
  const fixture = fs.mkdtempSync(path.join(local, 'gemini-tls-'))
  const key = path.join(fixture, 'key.pem')
  const cert = path.join(fixture, 'cert.pem')
  try {
    const produced = spawnSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes',
      '-days', '1', '-subj', '/CN=localhost', '-addext', 'subjectAltName=DNS:localhost', '-keyout', key, '-out', cert],
    { env: { ...process.env, MSYS2_ARG_CONV_EXCL: '*' } })
    assert.equal(produced.status, 0, 'Create ephemeral loopback certificate')
    const server = https.createServer({ key: fs.readFileSync(key), cert: fs.readFileSync(cert) }, (request, response) => {
      request.resume()
      if (request.url === '/ok') response.end('{}')
      if (request.url === '/large') response.end('x'.repeat(270000))
    })
    server.listen(0, '127.0.0.1')
    await once(server, 'listening')
    const authority = server.address().port
    const source = `
      require $argv[1];
      try {
          $transport = new GeminiHttpTransport(250, $argv[3] === '' ? null : $argv[3]);
          $response = $transport($argv[2], ['Content-Type: application/json'], '{}', (int) $argv[4]);
          echo $response['status'];
      } catch (AssistantFailure $error) {
          echo $error->safeCode . (isset($error->diagnostic['category']) ? ':' . $error->diagnostic['category'] : '');
          if ($error->safeCode === 'provider_timeout') echo '|' . json_encode($error->diagnostic, JSON_THROW_ON_ERROR);
      }
    `
    try {
      for (const [host, route, ca, timeout, expected] of [
        ['localhost', '/ok', '', '1500', 'provider_unavailable:tls_verification'],
        ['127.0.0.1', '/ok', cert, '1500', 'provider_unavailable:tls_verification'],
        ['localhost', '/ok', cert, '1500', '200'],
        ['localhost', '/large', cert, '1500', 'invalid_provider_response'],
        ['localhost', '/slow', cert, '150', 'provider_timeout:timeout'],
      ]) {
        const child = spawn(php, ['-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=curl', '-r', source,
          path.join(root, 'backend', 'assistant', 'GeminiHttpTransport.php'),
          `https://${host}:${authority}${route}`, ca, timeout], { cwd: root, stdio: ['ignore', 'pipe', 'pipe'] })
        let output = ''
        child.stdout.on('data', data => { output += data })
        const [code] = await once(child, 'close')
        assert.equal(code, 0)
        const [status, diagnostic] = output.split('|')
        assert.equal(status, expected, host + route)
        if (route === '/slow') {
          const timing = JSON.parse(diagnostic)
          assert.equal(timing.connectLimitMs, 150)
          assert.equal(timing.totalLimitMs, 150)
          assert.equal(timing.firstByteMs, null)
          assert.deepEqual(Object.keys(timing).sort(), [
            'category', 'connectLimitMs', 'curlCode', 'dnsMs', 'firstByteMs', 'tcpMs', 'tlsMs', 'totalLimitMs',
          ])
        }
      }
      console.log('PASS: real loopback cURL rejects untrusted and mismatched TLS, accepts trusted TLS, and enforces size and timeout')
    } finally {
      server.closeAllConnections()
      await new Promise(resolve => server.close(resolve))
    }
  } finally {
    fs.rmSync(fixture, { recursive: true })
  }
}

run().catch(error => { console.error(error); process.exitCode = 1 })
