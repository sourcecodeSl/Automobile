# Day 8 vehicle sales advisor

The offline advisor supports guided discovery, ranked recommendations from the public inventory views, contextual comparisons and dealership handover. These interactions use the same PHP endpoint, session and React chat as inventory search. Nothing was deployed. Live customer experience acceptance is pending.

## Customer requirements and ranking

- The supported discovery prompts identify family, first vehicle, commuting, city, long-distance, business or personal use. An unknown maximum prompts for the budget and its unit. The intended use is session context. A vehicle's fitness for that use requires facts the inventory may not have.
- The Day 7 parser still owns exact LKR boundaries. Strict limits exclude a listing equal to the stated limit. The SQL fixture checks prices one cent below, equal to and one cent above a ceiling. Follow-up recommendations retain the session's validated hard filters. Explicit disjoint preference clauses do not authorize extra hard filters from the provider.
- Supported soft preferences are preferred make, lower mileage, newer year and lower listed price. The customer can combine a supported make preference with a priority by using consecutive turns. MySQL filters by the existing hard requirements and current public availability before ordering. A preferred make comes first. The chosen priority then orders by verified mileage, year or exact decimal price, with ascending listing ID as the final tie-break. Missing mileage or year sorts last within its make group. The inventory tool's existing bounded result limit applies.
- Recommendation reasons attach to the verified card ID. Each cites a returned make, mileage, year or price. When the customer gave a definite maximum, the explanation uses the originally stated maximum and exact cents. Approximate budgets omit that reason. With no eligible inventory, the assistant asks which requirement the customer would consider changing. It preserves the original constraints until the customer authorizes a change.
- First and second references and comparisons of the first two resolve against the most recent verified list. A singular reference requires one candidate. PHP re-reads the listings and applies the existing active-budget check. Comparisons reuse the grounded exact price difference and append mileage and manufacturing year differences when both values are present.
- Supported hybrid guidance describes general buying considerations without adding unverified claims to a vehicle. Supported test-drive, viewing, purchasing, finance and discount prompts offer the public dealership contact section where applicable. They do not make a booking or quote finance, a discount or a revised price. Existing privacy refusals and grounding remain active before advisory handling.
- Preference state is scoped to the existing PHP session. The existing conversation reset clears preferences and listings and retains throttling. The optional UI fields add compact per-card reasons, a localized comparison shortcut and a same-origin contact link.

## Dataset and offline scoring

`tests/fixtures/assistant-day-8.json` contains 20 cases each for English, Sinhala, Singlish and mixed language. Each row identifies the language, current message, expected intent and optional budget comparator, sort, preferred make and inherited hard constraints. Inherited state and known listing IDs cover follow-up scenarios. The PHP suite also submits a continuous discovery, clarification, preference and handover sequence and a scripted provider attack that tries to widen the budget and harden a soft make.

The score requires expected language, clarification, handover and the exact ordered vehicle projection. An independent prepared SQL query establishes eligible IDs, price, status, year and mileage. Per-card explanation checks use the returned fields. Empty, strict and inclusive boundaries, null attributes, conflicting hard and soft makes, ambiguous references and exact budget headroom are covered. The 80 cases primarily measure supported deterministic branches. Human review and live Gemini behavior are separate acceptance criteria.

| Verification | Actual outcome |
| --- | --- |
| Day 8 experience suite | 80/80, 20/20 in each language. Mean PHP reply 3.51 ms, maximum 8.74 ms. Independent SQL oracle checks 40.19 ms in total. |
| Original budget audit | 23/23 |
| SQL protection | 25/25, plus two active budget and two invented listing checks |
| Previous conversation and workflow | 90 scripted conversations, 83 Day 5 and seven Day 7 deterministic assertions, 17 evaluation workflow assertions |
| Inventory and transport | Local restricted MySQL grants, PHP HTTP failures and errors, UTF-8, cookie isolation, reset and throttling, and loopback cURL/TLS passed |
| Day 8 browser | PHP scripted mode with frontend mock disabled. Discovery, ambiguous unit, exact SQL card, reasons, comparison clarification, contact and reset passed at desktop, mobile and tablet sizes. First recommendation observed in 133 ms including test polling. |
| Browser regressions and public site | Existing direct PHP smoke, public site smoke and Chromium mock UI suite across seven viewport sizes passed |
| Production build | Passed with Vite's existing output size and Browserslist notices. Mock preview strings absent from built assets. |
| Live Gemini | No requests sent. No Gemini latency, token usage or conversational accuracy measured. |

Screenshots are local ignored artifacts at `.local-dev/assistant-day8-php-desktop.png` and `.local-dev/assistant-day8-php-mobile.png`. The local HTTP demo has one available listing. Multi-car ranking and comparison facts were verified against a separate disposable synthetic MySQL fixture. Physical devices and screen readers were outside the executed tests.

## Start and verify locally

Run each service in a separate PowerShell terminal from the repository root. Start the DB only if the isolated service is stopped.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-mysql.ps1
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8188
```

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8188'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5176 --strictPort --bypass-lock
```

```powershell
node tests/run-assistant-tools.cjs --day8
node tests/run-assistant-tools.cjs --budget-audit
node tests/run-assistant-tools.cjs --budget-protection
node tests/run-assistant-tools.cjs --conversation
& ./.local-dev/php/php.exe tests/assistant-day-5.php
& ./.local-dev/php/php.exe tests/assistant-evaluation-workflow-test.php
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_sqlite -d extension=pdo_mysql tests/assistant-inventory.php
node tests/assistant-http.cjs --conversation --gemini
node tests/assistant-http.cjs --budget
node tests/assistant-gemini-tls.cjs
node tests/assistant-frontend.cjs http://127.0.0.1:5176 --direct --day8
node tests/assistant-frontend.cjs http://127.0.0.1:5176 --direct
node tests/assistant-frontend.cjs
node .local-dev/smoke.cjs http://127.0.0.1:5176
git diff --check
```

Run `npm.cmd run build` from `front end`. The mock-browser command expects the existing Vite mock preview on port 5175. The `--gemini` option above uses a loopback simulated Gemini HTTP service.

## Evaluation and release gates

The saved November 30 Pacific-day ledger contains 341/350 requests. Nine remain, four above the reserved five. The read-only budget check did not find five-call case headroom, and project quota was not polled. Day 8 used zero requests and preserved the ledger. No upstream retry or model fallback was introduced.

Day 4 remains 61/90 strict. Day 5 v1 remains archived at 11/29 Group A cases. Day 5 v2 had no completed live rows. Advisory intent routing can materially change scores and upstream usage, so any future Group A/B/C run from this tree writes to Day 5 v3 report files and keeps the same scorer, version hash, locks, checkpoints and reserve. The 80-case experience dataset remains separate from Day 5's 60 challenges.

For an authorized smoke run, choose one realistic journey per language. Start with a normal provider-backed inventory request with an explicit budget and hard constraint, then ask a contextual preference, reference or handover question. Include a bare-number follow-up, exact boundary and unavailable fixture. With the existing five-call maximum per provider-backed turn, four such turns need a conservative 20 calls plus five reserved. Recheck the local ledger and Google project quota first. Record actual effective filters, grounded results, language, upstream usage and human review independently. For the complete customer experience suite the conservative bound is five times the number of provider-backed turns plus the reserve. Eighty single-turn provider-backed cases would allow up to 400 calls plus reserve and would require multiple permitted local quota windows. The deterministic cases normally make zero upstream calls. The 80-case live runner and naturalness review remain Day 9 work.

The advisor recognizes a bounded set of phrasing. Wider paraphrases, negative inventory constraints, soft colour or fuel ranking, and automatic suggestions about which filter to change need further verified coverage. General guidance currently covers hybrids. Per-attribute ranking latency was not separately instrumented because ranking runs inside the inventory SQL. Day 9 should expand realistic multi-turn and adversarial coverage, test platform accessibility, run the authorized live smoke, and finish the approved staging MariaDB, gateway, abuse and privacy gates before considering public enablement.
