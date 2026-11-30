# Day 5 assistant accuracy and reliability

## Baseline and objectives

The original live benchmark remains 61/90 strict passes (67.8%), with English 18/25, Sinhala 20/25, Singlish 17/25, and mixed 6/15. It recorded 88 accepted replies, 86/88 correct intents, 85/88 correct tools, 76/88 exact arguments, 84/88 expected cards, and 82/88 replies with required facts. Applicable prices and availability were each 66/66. The four private-data refusals used no tools, and the three required budget clarifications failed. Mean, p95 and maximum case times were 6.59 s, 13.26 s and 23.49 s. Known usage included 271 requests and 600,007 reported tokens.

The [Day 5 plan](assistant-day-5-plan.md#review-of-all-29-failed-cases) contains the per-case analysis of all 29 strict failures. Priorities are clarifying unitless budgets, keeping exact boundaries, preventing unrequested constraints, routing reply language, and preserving prices in the reply text. The original benchmark questions, fixture, scores and checkpoint remain the comparison baseline.

## Application flow and corrections

- `AssistantTurn.php` identifies monetary context and explicit units in English, Sinhala, Singlish and mixed requests. When the amount is ambiguous, PHP returns a localized clarification before calling Gemini or inventory. A unit supplied in a follow-up can resolve the previous amount. Only an explicit unit established in the session can be reused. Years, mileage, engine capacity, public IDs, model numbers and result counts have regression examples.
- `LkrPrice.php` and the turn parser use decimal strings and integer cents. Explicit strict bounds move by one cent, so a price below LKR 10 million caps at 9999999.99. Inclusive bounds retain 10000000.00. Supported ranges and exact prices set both bounds. For an explicitly approximate amount, the application searches within 5% on either side, rounded inward to whole cents.
- `AssistantConversation.php` passes verified bounds to Gemini and applies them to search arguments before SQL. It prevents an unrequested condition when no prior condition is active, rejects using a manufacturing-year filter for a registration-year request, and drops a previous model when the customer switches make. An empty search can recover a one-letter repetition only when the original spelling is present in the message and a unique approved public make or model matches. Broader spelling, variant interpretation, and unclear intent still use Gemini and the existing validated tool interface.
- Reply language is resolved separately from inventory facts. Explicit language requests take priority, with Sinhala script and common transliteration signals used for routing. Clear greetings, unit clarifications, private-data requests and a narrow set of unsupported questions resolve locally. Other turns use Gemini with the server language hint where available. The renderer uses fresh tool results and preserves names and technical terms. It includes exact price alongside relevant attributes for single- and multi-vehicle recommendations and offers to adjust a filter after an empty result.
- `InventoryTools.php` applies an omitted brand limit of 10 and an omitted model limit of 5, capped by `AI_MAX_TOOL_RESULTS`. Searches and cheapest listings default to the configured cap. Explicit limits still undergo schema validation. The scorer keeps exact matching on effective arguments. The Day 5 report also measures raw model argument matches and functionally equivalent brand/model limit variations separately.
- `GeminiProvider.php`, `GeminiHttpTransport.php`, `AssistantProvider.php` and `backend/api/assistant.php` retain the public error contract and attach sanitized upstream status, authentication, rate-limit, connection, TLS, timeout or transport diagnostics as applicable. Invalid responses include validation stage and reason, with discovery now distinguishing missing content, invalid role, and invalid parts. No raw provider bodies, headers or credentials are recorded. Earlier generic provider interruptions remain unclassified.
- `system-prompt.php` tells the model to honor server bounds and language, avoid unrequested filters, handle follow-up constraints, and avoid calls for non-inventory intents. Pricing and availability still come from the existing read-only public inventory views. TLS verification, response validation and the provider allowlist remain active. Automatic retries and automatic model fallback remain disabled.

## Offline verification

The deterministic Day 5 PHP test covers monetary variants, strict and inclusive bounds, approximate and exact budgets, invalid values, language routing and local no-tool intents. The disposable MySQL suite exercises the actual conversation path with a scripted provider, including clarification without a provider call, unit follow-up, strict boundary, unsupported condition inference, exact price in a single-card reply, make changes, private refusals, and bounded spelling recovery. The 90 original scripted mock cases still pass, including annotation checks and approved inventory tools.

The existing Day 1–4 coverage includes the restricted MySQL account, reserved and sold exclusion, fresh retrieval, input and response validation, cookie isolation, expiration, request limits, safe HTTP error responses, Gemini's simulated wire protocol and real loopback TLS. The new tests cover sanitized upstream and TLS/timeout categories and malformed discovery.

Offline results are not live model accuracy. Local decisions demonstrably bypass provider calls in mock tests. Day 5 live latency and token savings remain unmeasured.

Verified results were 83 deterministic Day 5 assertions, 10 additional MySQL-backed conversation assertions, and 90/90 original scripted conversations. The PHP inventory and restricted-account suite, HTTP and session suite, Gemini mock tests, real loopback TLS checks, Vite production build, public website smoke, and Git whitespace check also passed. The frontend build required a sandbox-approved rerun because esbuild could not access the Vite config in the sandbox. The website smoke passed with an isolated temporary PHP process and Gemini disabled.

## Live evaluation workflow

Check case selection and quota without a key, MySQL connection, or provider request.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All
```

The read-only plan was verified for all three groups and for the stronger model profile.

Once a live run is authorized, use the private PowerShell session that already holds the key. Keep the isolated MySQL service running. One command runs A, B and C in order and advances as long as there is budget for another case.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -EvaluateDay5 All
```

If the workflow stops on quota, resume with the same command in a permitted quota window. Completed groups and case rows are reused within one configuration version. A provider interruption or critical error also stops the workflow. The shared evaluator lock covers the full execution, including transitions between groups. Each group retains its own checkpoints, batch summaries and final report. The consolidated report appends to `.local-dev/gemini-eval-day5-v2-<model>-consolidated.jsonl` on completion or safe stop, with the next group and case recorded where available. The 95% decision uses a complete Group B. Results for pending groups and the stronger-model recommendation remain provisional.

The full workflow schedules 179 scored cases, with a worst-case 895 requests before the margin. It may span quota windows. Group-specific commands are also available.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -EvaluateDay5 A
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -EvaluateDay5 B
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -EvaluateDay5 C
```

Group A selects the 29 failed cases from the saved original checkpoint, B uses all 90 original cases, and C uses the separate 60 challenges. Each invocation automatically progresses through paced batches, appends per-case checkpoints, and stops on provider interruption or insufficient headroom. A shared evaluator lock prevents concurrent runs. The model, group and configuration fingerprint are stored in separate `.local-dev/gemini-eval-day5-v2-*` checkpoint and report files. Resume with the same command and settings. If code or fixture contents change during a group, the runner rejects appending to the previous configuration. Reports for A and B include a same-case Day 4 comparison.

The authoritative budget and filter correction starts v2. The v1 run paused at 11/29 Group A cases and remains archived under `.local-dev/gemini-eval-day5-v1-*`. On the corrected application, rerun all 29 Group A cases for a comparable recovery score, then run all 90 original cases under Group B. The workflow reuses the shared request ledger. Historical case results are never imported into v2. Live evaluation still requires authorization and an approved quota window.

Run the 23-case audit with `node tests/run-assistant-tools.cjs --budget-audit` and the additional SQL-backed protection cases with `node tests/run-assistant-tools.cjs --budget-protection`. For the existing local non-mock Vite site on port 5173, `node tests/assistant-http.cjs --budget --browser` checks that rendered cards agree with PHP responses backed by MySQL. These tests do not call Gemini.

| Group | Cases | Upper bound on requests | With safety margin |
|---|---:|---:|---:|
| A | 29 | 145 | 150 |
| B | 90 | 450 | 455 |
| C | 60 | 300 | 305 |

These are five-requests-per-case upper bounds. Actual consumption depends on tool rounds and local decisions. The Flash-Lite profile keeps the approved local limits of 350 per day and 10 per minute. Group B may span quota windows and will resume from its checkpoint. At verification the Pacific-day ledger still showed 310/350 used, leaving 40 attempts before the margin. No live run was launched.

## Optional model comparison

Add `-Day5Model Flash` to any authorized group command to select `gemini-3.8-flash`, with limits of 20 daily and five per minute from the confirmed project quota. `-Day5Model FlashLite` selects `gemini-3.5-flash-lite` and is the default. The shared ledger is still enforced, so a model switch cannot reclaim spent requests. Run the same group against both models on the same code and fixture. Compare strict score, per-language and functional scores, clarification, arguments, facts, time percentiles, requests and tokens. The same mechanism supports `AI_MODEL` for local application configuration. Project-specific access has not been retested live. [Gemini 3.8 Flash capabilities](https://ai.google.dev/gemini-api/docs/models/gemini-3.8-flash)

Google lists free standard text input and output for both models within free-tier allowances. For a hypothetical paid comparison, use uncached input tokens and output plus thinking tokens. Per million tokens, standard Flash-Lite input and output are USD 0.30 and 2.50. Flash input and output are USD 0.75 and 3.75 through December 2026, then USD 1.50 and 7.50 from January 2027. For example, the Day 4 scored cases used 571,553 input and 18,241 output-plus-thinking tokens. At November rates, those counts would cost approximately USD 0.22 on Flash-Lite or USD 0.50 on Flash. Actual model consumption can differ. [Google Gemini API pricing](https://ai.google.dev/gemini-api/docs/pricing)

## Acceptance status

The next phase is an authorized Group A live retest followed by the full original benchmark. Overall 95% strict accuracy, the per-language targets, 100% live clarification, and lower live latency remain pending. Native-speaker review of response naturalness is also pending. Variant and registration-year filtering remain limited by the existing public inventory schema, and the language and monetary rules cover supported forms without claiming complete natural-language coverage.

Changed files include the assistant turn, conversation, renderer, monetary and inventory tool modules, provider and HTTP transport, public assistant endpoint, prompt, PowerShell launcher, PHP evaluation runner and report generator. Regression additions are in `tests/assistant-day-5.php`, `tests/assistant-conversation.php`, `tests/assistant-gemini.php`, and `tests/assistant-gemini-tls.cjs`.
