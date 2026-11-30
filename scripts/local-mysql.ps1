param([switch]$Initialize)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath (Join-Path $PSScriptRoot '..')
if (netstat.exe -ano -p tcp | Select-String '^\s*TCP\s+\S+:33317\s+\S+\s+LISTENING\s+\d+\s*$') {
    throw 'Port 33317 already has a listener. Use the running isolated MySQL instance or stop the listener before restarting.'
}
$local = (New-Item -ItemType Directory -Force '.local-dev').FullName
$data = Join-Path $local 'mysql-data'
$mysql = (Get-Command mysqld.exe).Source
$serverArgs = @(
    '--no-defaults'
    "--datadir=$data"
    '--bind-address=127.0.0.1'
    '--port=33317'
    '--mysqlx=OFF'
    '--skip-name-resolve'
    '--shared-memory'
    '--shared-memory-base-name=AutomobileLocal33317'
    '--local-infile=OFF'
    '--character-set-server=utf8mb4'
    '--collation-server=utf8mb4_general_ci'
    "--log-error=$local/mysql.log"
)

if ($Initialize) {
    if ((Test-Path -LiteralPath $data) -or (Test-Path -LiteralPath "$local/db-password.txt")) {
        throw 'Local database files already exist. Use the restart command without -Initialize.'
    }
    if (-not (Test-Path -LiteralPath "$local/fixture.sql")) {
        throw 'Run node scripts/local-fixture.cjs first.'
    }
    $rootSecret = node -p "require('node:crypto').randomBytes(24).toString('hex')"
    $appSecret = node -p "require('node:crypto').randomBytes(24).toString('hex')"
    if ($rootSecret -notmatch '^[a-f0-9]{48}$' -or $appSecret -notmatch '^[a-f0-9]{48}$') {
        throw 'Could not generate local-only passwords.'
    }
    $init = Join-Path $local 'mysql-first-start.sql'
    @"
ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootSecret';
CREATE DATABASE automobile_local CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER 'automobile_local'@'127.0.0.1' IDENTIFIED BY '$appSecret';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON automobile_local.* TO 'automobile_local'@'127.0.0.1';
"@ | Set-Content -LiteralPath $init -Encoding ASCII
    Set-Content -LiteralPath "$local/db-password.txt" -Value $appSecret -Encoding ASCII
    @"
[client]
host=127.0.0.1
port=33317
protocol=tcp
user=automobile_local
password=$appSecret
default-character-set=utf8mb4
database=automobile_local
"@ | Set-Content -LiteralPath "$local/mysql-client.ini" -Encoding ASCII
    & $mysql --no-defaults --initialize-insecure "--datadir=$data" "--log-error=$local/mysql.log"
    if ($LASTEXITCODE -ne 0) { throw 'MySQL initialization failed. See the local MySQL log.' }
    $serverArgs += "--init-file=$init"
}

if (-not (Test-Path -LiteralPath "$data/mysql")) {
    throw 'The isolated MySQL data directory has not been initialized.'
}
& $mysql @serverArgs --console
if ($LASTEXITCODE -ne 0) { throw "Local MySQL exited with code $LASTEXITCODE." }
