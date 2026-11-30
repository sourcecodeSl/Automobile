param(
    [switch]$GeminiFlashLite,
    [switch]$CheckConfiguration,
    [switch]$EvaluateOriginal
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath (Join-Path $PSScriptRoot '..')
$env:AUTOMOBILE_LOCAL_API = '1'
if ($EvaluateOriginal -and !$GeminiFlashLite) {
    throw 'Use -GeminiFlashLite when evaluating the original live fixture.'
}
if ($GeminiFlashLite) {
    if ([string]::IsNullOrWhiteSpace($env:GEMINI_API_KEY)) {
        throw 'Start this profile from the private terminal that already has GEMINI_API_KEY.'
    }
    $env:AI_PROVIDER = 'gemini'
    $env:AI_MODEL = 'gemini-3.5-flash-lite'
    $env:AI_ASSISTANT_ENABLED = '1'
    $env:AI_GEMINI_SYNTHETIC_ONLY = '1'
    $env:AI_GEMINI_DAILY_REQUESTS = '350'
    $env:AI_GEMINI_REQUESTS_PER_MINUTE = '10'
    $env:AI_GEMINI_DIAGNOSTICS = '1'
    $env:AI_GEMINI_TRACE_TOOLS = '1'
    $env:AI_REQUEST_TIMEOUT = '25'
}

$phpArgs = @('-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=pdo_mysql',
    '-d', 'extension=fileinfo', '-d', 'extension=mbstring', '-d', 'extension=curl',
    '-d', 'display_errors=0', '-d', 'log_errors=1')
if ($GeminiFlashLite) {
    $log = Join-Path (Resolve-Path -LiteralPath '.local-dev').Path 'gemini-flash-lite-runtime.log'
    $phpArgs += @('-d', "error_log=$log")
}
if ($GeminiFlashLite -or $CheckConfiguration) {
    @'
<?php
require 'backend/assistant/config.php';
$config = assistantConfig();
echo json_encode([
    'enabled' => $config['enabled'],
    'providerGemini' => $config['provider'] === 'gemini',
    'modelFlashLite' => $config['model'] === 'gemini-3.5-flash-lite',
    'keyPresent' => $config['geminiApiKey'] !== null,
    'curl' => extension_loaded('curl'),
    'dailyCap' => $config['geminiDailyRequests'],
    'minuteCap' => $config['geminiRequestsPerMinute'],
    'timeoutSeconds' => $config['timeout'],
    'diagnostics' => getenv('AI_GEMINI_DIAGNOSTICS') === '1',
    'toolTrace' => getenv('AI_GEMINI_TRACE_TOOLS') === '1',
    'syntheticOnly' => $config['geminiSyntheticOnly'],
], JSON_THROW_ON_ERROR), PHP_EOL;
'@ | & ./.local-dev/php/php.exe @phpArgs
    if ($LASTEXITCODE -ne 0) { throw 'PHP configuration check failed.' }
    if ($CheckConfiguration) { return }
}

if ($EvaluateOriginal) {
    $env:AI_GEMINI_EVAL_SET = 'base'
    $env:AI_GEMINI_EVAL_LIMIT = '90'
    $env:AI_GEMINI_EVAL_DELAY_MS = '1000'
    & node tests/run-assistant-tools.cjs --live-gemini
    if ($LASTEXITCODE -ne 0) { throw 'The synthetic live evaluation runner failed.' }
    return
}

$listener = netstat.exe -ano -p tcp | Select-String '^\s*TCP\s+\S+:8187\s+\S+\s+LISTENING\s+\d+\s*$'
if ($listener) {
    throw 'Port 8187 already has a listener. Stop the existing PHP server before restarting.'
}

& ./.local-dev/php/php.exe @phpArgs -S 127.0.0.1:8187 -t .local-dev/php scripts/local-router.php
if ($LASTEXITCODE -ne 0) { throw "Local PHP exited with code $LASTEXITCODE." }
