# Day 7 integration and deployment preparation

## Operating modes

The public-site chat uses the existing same-origin `POST /backend/api/assistant.php`. PHP owns the conversation cookie and tool selection state. The browser sends a message or reset action, validates the response and renders the grounded cards. Vite mock mode remains an explicit development-only option. A failed PHP request surfaces an error in the real adapter.

The new scripted PHP profile uses the normal endpoint, conversation handler, restricted MySQL account, inventory tools and response renderer. Its test router is confined to the local CLI server and the offline provider setting. It checks for the synthetic demo fixture before scripted tool selection and has no upstream call. The script deliberately proposes an incorrect ceiling so that real HTTP requests exercise the authoritative server-side budget. It is a development adapter and supports a limited set of deterministic interactions.

## Start local services

Run the database command from the repository root if the existing isolated MySQL instance is stopped. It checks for a listener on port 33317 and refuses a duplicate startup.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-mysql.ps1
```

Run the scripted PHP profile in its own terminal. Port 8188 leaves the earlier port 8187 setup available.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8188
```

From the repository root in a separate terminal, start the real frontend adapter at `http://127.0.0.1:5176/`.

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8188'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5176 --strictPort
```

For the frontend-only synthetic adapter, set `VITE_ASSISTANT_MOCK=1` in the Vite terminal and restart Vite. The established mock preview remains available on port 5175 if its earlier development services are running. The production build excludes the mock module.

After explicit live authorization and quota verification, stop the scripted PHP terminal. Use the same port for Gemini so the existing real-mode Vite proxy keeps working. Run from the repository root in the private terminal holding the configured key.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```

The existing launcher selects Flash-Lite, synthetic-only operation, a 25-second conversation deadline and the approved local caps. The frontend contains no key or model endpoint. On the HTTP path and the evaluation runner, five daily requests are reserved. The existing stronger-model evaluation profile remains separate.

## Budget and benchmark integrity

Use the read-only quota planner before any authorized live run.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All
```

The saved Pacific-day ledger was verified at 341 of 350 requests used, with nine remaining and four above the reserve. The evaluator requires worst-case headroom for another five-call case in addition to that reserve. No live authorization or key was available in the test process, and project quota was not polled. Day 7 used zero Gemini requests and generated no Gemini token data.

PHP still builds bounds from explicit customer text and saved context using exact integer cents. Independent follow-ups preserve the authorized budget. The tool guard now requires a listing reference for details, availability and comparison. A reference can be explicit in the current message, saved from an earlier grounded response, or returned by a search in the same turn. Active budgets still apply to details and comparisons. The local generic hero image is excluded from assistant cards so the Aqua shows the neutral image placeholder in the fixture.

Day 4 stays at 61/90 strict passes. Day 5 v1 retains 11/29 Group A cases, with 9 strict and 11 functional recoveries. No v2 rows existed before Day 7. Inventory presentation, local replies, and listing authorization changed, so the v2 configuration fingerprint changes before the first run. Keep one frozen configuration throughout the benchmark. The runner refuses checkpoint rows from a different fingerprint. No v1 rows are imported.

```powershell
# Only after authorization and sufficient budget
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -EvaluateDay5 All
```

## Timeout investigation

The historical cURL code 28 at 3.003 seconds occurred on the first provider call. It matches the separate three-second connection cap. The 25-second deadline covers the whole conversation and all tool rounds. cURL receives the remaining deadline and limits connection setup to the lesser of three seconds or that remaining time. DNS, TCP and TLS can all consume the connection deadline. The old record cannot separate them. The browser abort deadline is 35 seconds. A client abort can discard the reply while PHP finishes work under its own deadline.

New sanitized timeout diagnostics record the configured connection and total limits and available DNS, TCP, TLS and first-byte milestones. A missing milestone is recorded as null. Public errors retain the existing safe codes. Phase timing does not include URLs, certificates, payloads or credentials. Loopback tests exercise trust and hostname verification, response size and a server that accepts TLS and withholds a response. No timeout values were raised and no automatic retry was enabled. [libcurl connection deadline](https://curl.se/libcurl/c/CURLOPT_CONNECTTIMEOUT_MS.html)

## Deployment preparation and release gates

The repository has an Apache SPA rewrite file that leaves `/backend/` to PHP. It does not identify the production PHP worker model, edge proxy, certificate issuer or infrastructure topology. The current assistant and assistant-media endpoints require the CLI development server, an explicit local flag and a loopback peer. They remain closed under Apache or PHP-FPM even if a forwarding chain claims a loopback client. The public website can continue to run with the assistant feature disabled.

Before opening public access, implement and verify these controls in the approved staging topology:

1. **Origin and TLS.** Serve the production Vite build and PHP under the approved HTTPS origin. Use a production PHP runtime. Block direct service ingress with the network ACL or firewall and a private listener. Forward only from explicitly trusted gateway addresses, overwrite forwarding headers at the edge and test direct-origin bypass. Validate the exact browser origin and bind state-changing POSTs to a session CSRF token. Keep JSON-only POST, bounded body and message size, strict cookie sessions and HTTPS-only Secure cookies.
2. **Abuse and quotas.** Enforce per-client and global request/concurrency limits before PHP and maintain a shared upstream ledger across all workers or instances. Origin checks and per-session limits alone cannot stop scripted clients. Verify reset, new sessions and concurrent workers cannot evade limits. Bound gateway and worker deadlines around the application deadline; do not expose the built-in PHP server to public traffic.
3. **Database.** Keep MySQL/MariaDB on a private network. Grant the assistant account SELECT on the two approved views from the PHP host only. Use a dedicated restricted definer for the non-updatable TEMPTABLE views. Validate the company MariaDB version in isolated staging with `utf8mb4`, exact DECIMAL prices, BINARY sort/filter behavior, prepared parameters, session and query timeouts, verified database TLS and denied private-table/write permissions. The current isolated tests used MySQL 8.0.43. MariaDB parity was not tested.
4. **Secrets, sessions and logs.** Set server values through an approved secret manager. Keep the public assistant disabled by default, with diagnostics and tool tracing off. Keep test routers, script fixtures, SQL dumps and `.local-dev` outside the deployed document root. Validate configuration at startup without printing secrets. Isolate the assistant session store, enforce idle expiry and bounded turn history, and schedule expiry cleanup. Verify secure cookies behind the approved TLS terminator. Retain request IDs, error codes, duration and usage counters only as needed. Avoid logging customer text, raw provider payloads, session IDs or database errors.
5. **Health and rollback.** Check the website independently. Probe the assistant’s method, disabled and bounded-error responses without spending quota. Verify staging keys, views and limits before authorization. To roll back, disable the assistant flag, deny assistant routes at the gateway and restore the previously verified app version. Preserve historical reports and the shared quota ledger.

Company approval is required before sending real public-inventory fields or customer text to an external provider. Review terms, regions, audience restrictions, notices, consent where required, retention, data-processing arrangements, third-party access and redaction of unsolicited personal information. Google’s terms distinguish paid and unpaid data use and caution against sensitive, confidential or personal input in unpaid services. The Day 7 tests use synthetic data. [Gemini API Additional Terms](https://ai.google.dev/gemini-api/terms)

## Verification commands

```powershell
node tests/run-assistant-tools.cjs --budget-audit
node tests/run-assistant-tools.cjs --budget-protection
node tests/run-assistant-tools.cjs --conversation
node tests/assistant-http.cjs --conversation --gemini
node tests/assistant-http.cjs --budget
node tests/assistant-gemini-tls.cjs
node tests/assistant-frontend.cjs http://127.0.0.1:5176 --direct
node tests/assistant-frontend.cjs
node .local-dev/smoke.cjs http://127.0.0.1:5176
git diff --check
```

The direct Chromium mode requires the scripted route to identify itself on a HEAD probe before it sends any chat. The frontend mock is disabled. The test compares the rendered title, ID and exact price to an independent SQL result. It exercises same-origin cookies, retained scope and budget, details, reset, English/Sinhala/Singlish/mixed replies, unit clarification and a controlled PHP outage. The local HTTP demo inventory has one available car. Multi-card, comparison, sorting, price boundaries and stale availability use the disposable MySQL fixtures; the separate mock-browser suite covers multi-card presentation. Physical mobile keyboards, assistive technology and authenticated admin workflows remain outside the executed browser tests.

The first rendered response in the final direct run was observed in 166 ms. That includes the browser test's polling interval and uses a scripted provider. The test does not estimate live Gemini latency or isolate database execution time. The budget audit passed 23/23, plus 25/25 SQL protection cases, two budget-bypass checks and two invented-ID checks. The 90 scripted conversations, 83 prior and seven new deterministic assertions, 17 workflow assertions, restricted MySQL grants, HTTP and TLS regressions, and public website smoke passed.

The screenshots show the direct PHP integration with a scripted provider. Files are `.local-dev/assistant-day7-php-desktop.png`, `.local-dev/assistant-day7-php-mobile.png` and `.local-dev/assistant-day7-php-error.png`.

The request gate and session changes are in `backend/api/assistant.php`, `backend/api/assistant-media.php` and `backend/assistant/config.php`. The listing scope, deterministic local replies, amount interpretation, fixture image validation and timing are in the existing assistant modules. The new `tests/assistant-integration-router.php` and updated launcher/Vite proxy support local offline integration. The budget, HTTP, transport and Chromium suites add targeted assertions. The example environment contains placeholders and no production credentials.

Day 8 needs authorized, budgeted live browser verification, then reproducible v2 results. Production deployment remains gated on approved ingress, distributed request controls, staging MariaDB/security verification, and provider/privacy review.
