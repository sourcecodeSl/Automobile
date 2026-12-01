param(
    [switch]$GeminiFlashLite,
    [switch]$ScriptedAssistant,
    [ValidateRange(1024,65535)][int]$Port = 8187,
    [switch]$CheckConfiguration,
    [switch]$EvaluateOriginal,
    [ValidateSet('A','B','C','All')][string]$EvaluateDay5,
    [ValidateSet('A','B','C','All')][string]$PlanDay5,
    [ValidateSet('FlashLite','Flash')][string]$Day5Model = 'FlashLite',
    [switch]$GeminiFlash
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath (Join-Path $PSScriptRoot '..')
$env:AUTOMOBILE_LOCAL_API = '1'
if ($GeminiFlash -and $GeminiFlashLite) {
    throw 'Select one Gemini model profile.'
}
$flashProfile = $GeminiFlash -or (($PlanDay5 -or $EvaluateDay5) -and $Day5Model -eq 'Flash')

if ($ScriptedAssistant -and ($GeminiFlash -or $GeminiFlashLite -or $CheckConfiguration -or $EvaluateOriginal -or $EvaluateDay5 -or $PlanDay5)) {
    throw 'Use the scripted profile separately from Gemini, planning and evaluation profiles.'
}
if ($ScriptedAssistant) {
    $env:AI_ASSISTANT_ENABLED = '1'
    $env:AI_PROVIDER = 'offline'
    $env:AI_GEMINI_TRACE_TOOLS = '0'
    $env:AI_GEMINI_DIAGNOSTICS = '0'
}
if ($PlanDay5 -and ($EvaluateDay5 -or $EvaluateOriginal -or $GeminiFlash -or $GeminiFlashLite -or $CheckConfiguration)) {
    throw 'Use -PlanDay5 by itself with optional -Day5Model.'
}
if ($PlanDay5) {
    $env:AI_GEMINI_PLAN_GROUP = $PlanDay5.ToUpperInvariant()
    $env:AI_GEMINI_PLAN_MODEL = $Day5Model
    @'
<?php
require 'tests/assistant-evaluation-report.php';
$group = getenv('AI_GEMINI_PLAN_GROUP');
$flash = getenv('AI_GEMINI_PLAN_MODEL') === 'Flash';
$groups = $group === 'ALL' ? ['A', 'B', 'C'] : [$group];
$counts = [];
foreach ($groups as $id) {
    [$cases] = evaluationCases($id === 'C' ? 'challenge' : 'base', $id, '.local-dev/');
    $counts[$id] = count($cases);
}
$budget = evaluationBudget('.local-dev/gemini-budget.json', [
    'model' => $flash ? GeminiBudget::FLASH : GeminiBudget::FLASH_LITE,
    'geminiDailyRequests' => $flash ? 15 : 350,
    'geminiRequestsPerMinute' => $flash ? 4 : 10,
]);
unset($budget['recent'], $budget['globalRecent'], $budget['timestamp']);
echo json_encode([
    'group' => $group,
    'model' => $flash ? 'gemini-3.8-flash' : 'gemini-3.5-flash-lite',
    'caseCount' => array_sum($counts),
    'casesByGroup' => $counts,
    'upperBoundIncludingMargin' => array_sum($counts) * 5 + 5,
    'canStartProviderCase' => $budget['dailyRemaining'] >= 5 && $budget['minuteCap'] >= 5,
    'budget' => $budget,
], JSON_THROW_ON_ERROR), PHP_EOL;
'@ | & ./.local-dev/php/php.exe -n
    if ($LASTEXITCODE -ne 0) { throw 'Day 5 evaluation plan check failed.' }
    return
}
if ($EvaluateOriginal -and !$GeminiFlashLite) {
    throw 'Use -GeminiFlashLite when evaluating the original live fixture.'
}
if ($EvaluateDay5 -and ($EvaluateOriginal -or $GeminiFlash -or $GeminiFlashLite -or $CheckConfiguration)) {
    throw 'Use -EvaluateDay5 by itself with optional -Day5Model.'
}
if ($GeminiFlash -or $GeminiFlashLite -or $EvaluateDay5) {
    if (!$CheckConfiguration -and [string]::IsNullOrWhiteSpace($env:GEMINI_API_KEY)) {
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
    if ($flashProfile) {
        $env:AI_MODEL = 'gemini-3.8-flash'
        $env:AI_GEMINI_DAILY_REQUESTS = '15'
        $env:AI_GEMINI_REQUESTS_PER_MINUTE = '4'
    }
}

$phpArgs = @('-n', '-d', 'extension_dir=.local-dev/php/ext', '-d', 'extension=pdo_mysql',
    '-d', 'extension=fileinfo', '-d', 'extension=mbstring', '-d', 'extension=curl',
    '-d', 'display_errors=0', '-d', 'log_errors=1')
if ($GeminiFlash -or $GeminiFlashLite) {
    $logName = if ($GeminiFlash) { 'gemini-3.8-flash-runtime.log' } else { 'gemini-flash-lite-runtime.log' }
    $log = Join-Path (Resolve-Path -LiteralPath '.local-dev').Path $logName
    $phpArgs += @('-d', "error_log=$log")
}
if ($GeminiFlash -or $GeminiFlashLite -or $CheckConfiguration) {
    @'
<?php
require 'backend/assistant/config.php';
$config = assistantConfig();
echo json_encode([
    'enabled' => $config['enabled'],
    'providerGemini' => $config['provider'] === 'gemini',
    'model' => $config['model'],
    'modelFlashLite' => $config['model'] === 'gemini-3.5-flash-lite',
    'keyPresent' => $config['geminiApiKey'] !== null,
    'curl' => extension_loaded('curl'),
    'dailyCap' => $config['geminiDailyRequests'],
    'minuteCap' => $config['geminiRequestsPerMinute'],
    'timeoutSeconds' => $config['timeout'],
    'connectTimeoutSeconds' => $config['connectTimeout'],
    'configuredOutputTokenCeiling' => $config['maxOutputTokens'],
    'httpSafetyMarginRequests' => 5,
    'publicChatEnabled' => false,
    'diagnostics' => getenv('AI_GEMINI_DIAGNOSTICS') === '1',
    'toolTrace' => getenv('AI_GEMINI_TRACE_TOOLS') === '1',
    'syntheticOnly' => $config['geminiSyntheticOnly'],
], JSON_THROW_ON_ERROR), PHP_EOL;
'@ | & ./.local-dev/php/php.exe @phpArgs
    if ($LASTEXITCODE -ne 0) { throw 'PHP configuration check failed.' }
    if ($CheckConfiguration) { return }
}

if ($EvaluateOriginal -or $EvaluateDay5) {
    $env:AI_GEMINI_EVAL_SET = 'base'
    $env:AI_GEMINI_EVAL_DAY5_GROUP = if ($EvaluateDay5 -eq 'All') { 'all' }
        elseif ($EvaluateDay5) { $EvaluateDay5.ToUpperInvariant() } else { '' }
    $env:AI_GEMINI_EVAL_LIMIT = '150'
    $env:AI_GEMINI_EVAL_DELAY_MS = '1000'
    & node tests/run-assistant-tools.cjs --live-gemini
    if ($LASTEXITCODE -ne 0) { throw 'The synthetic live evaluation runner failed.' }
    return
}

$listener = netstat.exe -ano -p tcp | Select-String "^\s*TCP\s+\S+:$Port\s+\S+\s+LISTENING\s+\d+\s*$"
if ($listener) {
    throw "Port $Port already has a listener. Stop the existing PHP server or select an unused local port."
}

$router = if ($ScriptedAssistant) { 'tests/assistant-integration-router.php' } else { 'scripts/local-router.php' }
& ./.local-dev/php/php.exe @phpArgs -S "127.0.0.1:$Port" -t .local-dev/php $router
if ($LASTEXITCODE -ne 0) { throw "Local PHP exited with code $LASTEXITCODE." }
