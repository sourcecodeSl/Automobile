$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath (Join-Path $PSScriptRoot '..')
$env:AUTOMOBILE_LOCAL_API = '1'
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_mysql -d extension=fileinfo -d extension=mbstring -d display_errors=0 -d log_errors=1 -S 127.0.0.1:8187 -t .local-dev/php scripts/local-router.php
if ($LASTEXITCODE -ne 0) { throw "Local PHP exited with code $LASTEXITCODE." }
