# D&N Automart Day 4 Gemini Developer API

The selected model is `gemini-3.8-flash`. Google documents standard free-tier text input and output, function calling, and structured output for this model. Project-specific access and quotas must be checked in Google AI Studio. No authorized key was present during implementation. Day 4 verified the adapter with mocked Gemini responses and real loopback TLS and MySQL. No Gemini API requests were made. [Model capabilities](https://ai.google.dev/gemini-api/docs/models/gemini-3.8-flash) · [Pricing](https://ai.google.dev/gemini-api/docs/pricing#gemini-3.8-flash) · [Project limits](https://ai.google.dev/gemini-api/docs/rate-limits)

## Architecture

```mermaid
flowchart LR
    Browser[Local browser or PowerShell] --> PHP[PHP chat endpoint]
    PHP --> Session[Bounded server session]
    PHP --> Conversation[AssistantConversation]
    Conversation --> Adapter[GeminiProvider]
    Adapter --> Budget[Local request ledger]
    Adapter --> CURL[PHP cURL over HTTPS]
    CURL --> Gemini[Gemini Developer API]
    Conversation --> Tools[Nine validated inventory tools]
    Tools --> Views[(Read-only public MySQL views)]
    Conversation --> Render[Fresh results and localized server renderer]
    Render --> PHP
```

The adapter sends JSON to `POST https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent` and authenticates with the server-only `x-goog-api-key` header. It uses a fixed Google host, rejects redirects, verifies certificate trust and hostname, and bounds connection time, response time, and response bytes. There are no built-in search, code, or file tools. [GenerateContent REST reference](https://ai.google.dev/api/generate-content) · [Key setup](https://ai.google.dev/gemini-api/docs/api-key)

Discovery uses native function calling with the nine registry schemas. PHP validates required fields, optional arguments, integers, arrays, enum values, monetary strings, and result limits. The adapter maps explicit filter removal to existing orchestration metadata. It retains original Gemini content parts and thought signatures in memory and returns function responses in order with each supplied call ID. The local result ID travels in the function result body. [Function calling](https://ai.google.dev/gemini-api/docs/function-calling) · [GenerateContent thought signatures](https://ai.google.dev/gemini-api/docs/thinking#signatures)

The final decision uses a separate JSON-schema request without tools. This avoids depending on combined tool and structured-output preview behavior. The final schema permits a language, an intent kind, and up to three server-issued result IDs. PHP rejects made-up references, refreshes the selected inventory results, and builds the response text and cards itself. Discovery prose is discarded. The provider interface still supports future explicit OpenAI wiring. [Structured output guide](https://ai.google.dev/gemini-api/docs/structured-output)

## Windows activation

Start with an authorized Google AI Studio project whose Gemini Developer API usage is on the **Free** tier and has no paid billing enabled. Confirm `gemini-3.8-flash` and the project’s active limits before putting any key into the server environment. If the project cannot access the model on the Free tier, stop and request approval before selecting a different model. The adapter never falls back to another model or provider. [Google AI Studio keys](https://aistudio.google.com/api-keys) · [Gemini API billing](https://ai.google.dev/gemini-api/docs/billing)

In a private PowerShell terminal at the repository root, run the following after the project and quota are approved. The key prompt is masked and the process environment is inherited by the PHP launcher. Do not put the key in the repository, `VITE_*` variables, a frontend file, or chat. Use only synthetic inventory and questions during free-tier development.

```powershell
$secret = Read-Host 'Gemini API key' -AsSecureString
$env:GEMINI_API_KEY = [System.Net.NetworkCredential]::new('', $secret).Password
$secret.Dispose()
Remove-Variable secret
$env:AI_PROVIDER = 'gemini'
$env:AI_MODEL = 'gemini-3.8-flash'
$env:AI_ASSISTANT_ENABLED = '1'
$env:AI_GEMINI_SYNTHETIC_ONLY = '1'
$env:AI_GEMINI_DAILY_REQUESTS = '5'
$env:AI_GEMINI_REQUESTS_PER_MINUTE = '5'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1
```

The values of five are **example local caps**. Use them only if they fit the verified, approved account limits. If PHP is already running, stop its local terminal with Ctrl+C before restarting the launcher. Keep MySQL and Vite running. When finished, stop PHP, set `$env:AI_ASSISTANT_ENABLED = '0'`, and clear the private terminal’s key with `Remove-Item Env:GEMINI_API_KEY`. The production copy remains gated out of this development adapter.

The portable PHP already includes cURL and the launcher loads it. Windows cURL uses the native trust store when available. `AI_GEMINI_CA_FILE` can point to an approved PEM bundle if needed. Keep TLS validation enabled. The automated loopback test creates a temporary certificate and verifies that cURL rejects untrusted certificates and mismatched hostnames. Google's endpoint was not contacted for a live handshake.

| Setting | Default or behavior |
|---|---|
| `AI_ASSISTANT_ENABLED` | Disabled unless set to `1`. |
| `AI_PROVIDER`, `AI_MODEL`, `GEMINI_API_KEY` | Select `gemini`, approved `gemini-3.8-flash`, and a private process key. |
| `AI_GEMINI_SYNTHETIC_ONLY` | Must be `1` for local live calls. This is an operator acknowledgment and does not inspect messages for personal information. |
| `AI_GEMINI_DAILY_REQUESTS` | Default 0. Cap on outbound attempts across local chat and evaluation, including failed attempts. |
| `AI_GEMINI_REQUESTS_PER_MINUTE` | Default 5. Shared sliding-window cap. |
| `AI_CONNECT_TIMEOUT`, `AI_REQUEST_TIMEOUT` | 3 and 8 seconds by default. Transport calls share the remaining conversation deadline. |
| `AI_MAX_OUTPUT_TOKENS`, `AI_MAX_TOOL_CALLS`, `AI_MAX_TOOL_ROUNDS` | Defaults of 400, 6, and 3. The provider uses low thinking for this model. |
| `AI_MAX_CONVERSATION_TURNS`, `AI_MAX_TOOL_RESULTS`, `AI_MAX_INPUT_LENGTH` | Defaults of 6, 5, and 1,000. Existing API byte limits and session throttling still apply. |

## Local smoke test and session follow-up

After confirming the Free project and restarting PHP, use synthetic questions in a separate terminal. The first request performs a small connectivity and conversation check. Continue only if it returns the expected grounded answer. Add requests only within the approved budget. UTF-8 encoding is explicit so Sinhala text survives Windows PowerShell.

```powershell
$url = 'http://127.0.0.1:8187/backend/api/assistant.php'
$message = @{message='Toyota Aqua thiyenawada?'} | ConvertTo-Json -Compress
Invoke-RestMethod -Uri $url -Method Post -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes($message)) -SessionVariable bot
$message = @{message='මේ වාහනයේ mileage එක කීයද?'} | ConvertTo-Json -Compress
Invoke-RestMethod -Uri $url -Method Post -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes($message)) -WebSession $bot
```

The request and response contract remains the same, including `requestId`, `message`, `language`, `vehicles`, and `clarificationRequired`. Missing settings fail closed. Timeout, invalid authentication, inaccessible model, safety block, malformed reply and quota exhaustion use safe errors. Retry-After is forwarded where available. The development adapter makes no automatic retries, including on quota exhaustion. The API performs no implicit paid-tier or alternate model fallback.

## Evaluation and budget

The 90 original cases remain unchanged. The separate 60-case challenge set covers all four language groups, informal spellings, number words, decimal and ambiguous budgets, prior constraints, unavailable listings, unknown specs, and privacy or configuration requests. Only the synthetic question and permitted conversation context are sent to Gemini. Expected tools, arguments and facts remain in the evaluator.

After the initial smoke test, stop the PHP process in its terminal with Ctrl+C so you can reuse that terminal's securely configured environment. Start with one case within the remaining budget. The CLI harness uses the disposable MySQL fixture with a separate SELECT-only account and does not need the PHP server running. It records report rows in ignored `.local-dev/gemini-eval-base.jsonl` or `gemini-eval-challenge.jsonl`. Rerun the same command to continue from the next unfinished case. A throttle, daily cap or account error stops the batch and leaves the interrupted case pending.

```powershell
$env:AI_GEMINI_EVAL_LIMIT = '1'
$env:AI_GEMINI_EVAL_DELAY_MS = '65000'
node tests/run-assistant-tools.cjs --live-gemini
# After reviewing the result and verifying remaining quota, set a small batch limit and rerun.
# Set AI_GEMINI_EVAL_SET=challenge separately for the additional cases.
```

The ledger counts every upstream attempt, including discovery and final formatting. It resets its daily window at midnight Pacific time. The evaluator reports per-language outcomes, criterion counts, usage, failures and latency. The PHP log contains request IDs, safe error categories, numeric usage, and an upstream response ID when present. Prompts, keys and raw upstream bodies are excluded. Account quota is project-specific. Other project usage is outside the local ledger. [Official rate-limit rules](https://ai.google.dev/gemini-api/docs/rate-limits)

## Tests and results

```powershell
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_sqlite -d extension=curl tests/assistant-gemini.php
node tests/assistant-gemini-tls.cjs
node tests/assistant-http.cjs --conversation --gemini
node tests/run-assistant-tools.cjs --conversation
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_mysql -d extension=pdo_sqlite tests/assistant-inventory.php
node .local-dev/smoke.cjs http://127.0.0.1:5173
Push-Location 'front end'
npm.cmd run build
Pop-Location
```

Mocked payload, metadata replay, error handling, budget, exact-decimal tests and the loopback TLS suite passed. HTTP tests passed with mocked Gemini HTTP and restricted MySQL. Day 1 through Day 3 regression suites and the website smoke check passed. No model was run live. All 90 original and 60 challenge live cases are pending. Live success rates, failed live questions, token usage, latency, and before-and-after accuracy are unavailable. The new parser aliases cover the exact supported Sinhala and romanized amount phrases. The prompt now gives more explicit guidance on language preference, natural code-switching and recommendation criteria.

## Release requirements

Review Google's unpaid-service data-use terms and obtain company privacy approval before any public rollout. Unpaid submissions may be used for product improvement and reviewed by humans. Never transmit confidential data or real customer personal information in this development setup. The app’s SQL reader and grounded rendering protect inventory access and fact output. They do not sanitize arbitrary customer messages. Public rollout still requires approved data handling, verified gateway limits and origin isolation, staging database and TLS verification, short session retention, and independent live evaluation before the acceptance targets can be assessed. [Gemini API terms](https://ai.google.dev/gemini-api/terms)

## Flash-Lite structured-response retest

Both live English attempts executed `search_vehicles` and received final-generation usage metadata before returning HTTP 502. The rejected responses were not captured. The exact offending part, field, or reference remains unknown. The final schema now enumerates server-issued result IDs. PHP joins visible JSON fragments, ignores recognized thought metadata, and rejects unsupported parts, properties, and references.

The approved local Flash-Lite profile sets 350 attempts per Pacific day, 10 per rolling minute, and a 25-second timeout. It enables diagnostics and tool tracing for synthetic use. It inherits the API key from the calling terminal and preserves the existing ledger. Use the profile only with the confirmed Free-tier Flash-Lite project. The profile does not change defaults for other launches.

PowerShell variables set after PHP starts do not change that process's environment. The environment example is documentation and is not loaded at startup. To verify effective settings without starting a listener or sending an API request, add `-CheckConfiguration` to the command below. To restart, stop local PHP with Ctrl+C and run the command from the same private terminal that holds the key.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite
```

In another PowerShell terminal, send exactly one English request.

```powershell
$url = 'http://127.0.0.1:8187/backend/api/assistant.php'
function Send-AssistantSmoke([string]$message) {
    $body = @{ message = $message } | ConvertTo-Json -Compress
    Invoke-RestMethod -Uri $url -Method Post -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes($body))
}
Send-AssistantSmoke 'Show available Toyota Aqua listings under LKR 10,000,000.'
```

Expect HTTP 200, English, available listing #7, exact price `8750000.00` LKR, and exclusion of reserved listing #8. If it fails, stop and correlate these safe log lines by request ID:

```powershell
Select-String -LiteralPath .\.local-dev\gemini-flash-lite-runtime.log -Pattern 'Assistant validation|Gemini usage'
```

Validation logs contain fixed stage and reason codes. Prompts, keys, tool arguments, raw provider replies, and result-ID values are excluded. After English succeeds, check both limits before each independent Sinhala and Singlish request.

```powershell
Send-AssistantSmoke 'දැනට ලබාගත හැකි වාහන මොනවාද?'
Send-AssistantSmoke 'Toyota Aqua eke mileage eka keeyada?'
```

Expect available public inventory in Sinhala and 38,000 km for the Aqua in Singlish. Stop on quota errors or a repeated validation failure. Leave the full live evaluation for a separate approved run.
