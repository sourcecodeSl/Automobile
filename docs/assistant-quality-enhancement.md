# D&N Automart assistant quality review

## Pipeline and changes

The React chat posts one message to the existing same-origin PHP endpoint. PHP enforces loopback deployment, request bounds, session cookies, expiry and rate limits. The session supplies accepted filters, previous listing IDs, language and the last selected vehicle. The browser cannot provide trusted conversation history.

The original scripted demo relied on provider guessing even for clear searches. The monetary parser missed forms including `laksa`, and a reply without a reliable language hint could adopt the provider's default language. Grounded copy exposed internal IDs and ungrouped decimal prices. The React preview uses synthetic records and simulated errors for UI testing. It is separate from the scripted PHP provider, which reads the isolated MySQL fixture, and from either live Gemini profile.

PHP now routes recognized whole-message searches, simple filters, direct questions about an unambiguous previous listing, and basic comparison and alternative requests through existing inventory tools. The deterministic search path uses the same argument validation, server-resolved budget, read-only tool calls, result checks and fresh rendering as provider-backed search. Conflicting or unrecognized inputs fall through to the configured provider or a supported clarification. The Gemini adapter is instantiated when a turn actually requires it.

The language pipeline distinguishes English, Sinhala, transliterated Singlish and Sinhala-script code-switching. Short acknowledgements and unit replies preserve established language. Grounded messages use localized templates, grouped exact LKR prices, mileage and engine dimensions, and vehicle names. Direct attribute questions put that fact first. Existing cards and photos remain sourced from inventory. The chat presents a normal assistant label and localized contextual actions. PHP localizes in-session provider failures and throttling.

The price parser uses integer cents and decimal strings. It recognizes lakh spellings, million abbreviations, crore, currency and common unit placement, including shared-unit Singlish ranges. Strict boundaries are one cent inside the stated price. A unitless budget with no established unit triggers clarification. An approximate amount uses the stated figure as the initial inclusive search ceiling. The assistant asks about budget flexibility when no options qualify. A plain or maximum budget has no implicit minimum. Foreign amounts require clarification. The backend retains unrelated validated filters and rejects provider-proposed price or listing-ID changes that customer text does not authorize.

Existing recommendation ranking continues to use available public rows, hard filters and requested preferences for price, year and mileage. Family use can prompt for budget or relevant features. Seating, safety ratings, fuel consumption and luggage capacity are outside the verified schema. Displayed vehicles are rechecked for availability and price. Dealer financing, discounts, import charges, and booking requests require dealership confirmation. No booking or payment transaction was introduced.

## Evaluation

The [quality fixture](../tests/fixtures/assistant-quality.php) contains 240 annotated cases, 60 per language. It includes boundary values, exact prices, multi-turn prompts, language continuity, clarification, refused private requests, comparisons and simulated outages. The [separate holdout](../tests/fixtures/assistant-quality-holdout.php) contains four boundary checks. The scorer derives eligible IDs independently from fixture status, prices and filter fields, checks response facts against fixture records, and uses disposable MySQL for actual retrieval. Existing Day 8 and 9 suites cover advanced ranking, exclusions, fresh repricing and status changes. These suites test selected behaviors and do not establish a population-wide accuracy estimate.

Naturalness needs human review. Use a 1–5 rubric on fluency, relevance, conciseness, professionalism and language appropriateness. A score of 1 means significant problems, 3 means usable with specific edits, and 5 means natural and correct without edits. Review each language with fluent speakers and record examples and reviewer disagreement. No human naturalness score was collected.

| Language | Strict cases | Verified inventory cases | PHP mean / median / p95 / max |
| --- | ---: | ---: | ---: |
| English | 59/60 | 42/42 | 8.27 / 6.84 / 21.33 / 22.78 ms |
| Sinhala | 60/60 | 42/42 | 8.22 / 6.84 / 20.22 / 23.32 ms |
| Singlish | 60/60 | 42/42 | 10.82 / 8.05 / 27.97 / 30.33 ms |
| Mixed | 60/60 | 42/42 | 11.36 / 8.87 / 29.09 / 32.47 ms |

All four holdout cases passed. The one strict mismatch was an English question about import handling fees. PHP returned the intended safe unsupported-business reply before reaching the simulated quota error. The suite completed 260 messages, reached the simulated provider seven times for fault cases, and sent no external AI requests. Separately, the existing scripted multilingual suite passed 90/90, Day 8 passed 80/80, Day 9 passed 120/120, and the authoritative MySQL budget audit passed 25/25. The offline Gemini wire and TLS suites covered function selection, signed tool replay, structured replies and transport boundaries. Live raw argument, naturalness and token metrics remain open.

The latest run passed 144/144 direct monetary normalization checks, 166/166 annotated budget boundaries, 168/168 eligible-inventory and verified-card checks, 20/20 context checks, and 12/12 privacy refusal checks. The evaluation prints the annotated expected IDs, outcome and criterion results per scenario.

The Chromium checks exercised the real Vite adapter against scripted PHP and restricted MySQL, including mobile and tablet layouts, exact prices, localized errors, comparison cards, pagination, and keyboard focus. The frontend production build and TypeScript check passed. The npm advisory scan returned zero findings at verification time.

## Loopback conversation examples

The original \`laksa 100 ta adu wahana monada thiyenne\` asked for a budget that was already present and then returned an English line with an internal ID after the customer repeated it. The new first reply was \`Oyata galapena available wahana mewa.\` followed by \`Toyota Aqua — LKR 8,750,000.00\`. The reserved Honda Fit was excluded. In a separate session, \`Mage budget eka 100\` requested clarification and \`laksha 100\` resolved it in Singlish.

The requested A–D dialogues were replayed through the real Vite proxy and offline PHP/MySQL. The Singlish and mixed mileage questions returned the verified 38,000 km. A test-drive request and a price-negotiation request led to the dealership handover. A request for other options after selecting the only eligible Toyota returned no alternative. The requested comparison also returned no alternative when only one eligible vehicle remained.

The main system prompt source shrank from 5,139 bytes to 2,745 bytes. This is a source-size measurement, separate from billable input-token savings. Deterministic turns use zero live calls and zero model tokens. A straightforward Gemini-backed search can still take three requests under the existing discovery, tool replay and structured final protocol. Per-model request and token savings need a paired live run.

For a future paired evaluation, use the same frozen multi-language questions, SQL fixture, scorer and sample order for both model profiles. Confirm the existing project's Free tier and current model RPM, RPD and TPM first. Review the separate model and shared planner headroom after the five-request reserve. Test only synthetic inventory and cap the batch at the lesser verified provider and local allowance. The existing Day 5 conservative evaluator requires a five-call minute. Use separately paced chat turns for Flash's four-RPM profile until a compatible batch design is reviewed. Capture actual tool calls, raw and effective arguments, price/availability checks, input, output and thinking tokens, and request counts for each message. Keep model result files and historical results intact.

## Local commands

Run from the repository root. Keep the existing isolated MySQL instance running, or start it in a separate PowerShell window.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-mysql.ps1
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8188
```

In a separate terminal start the real frontend adapter.

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8188'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5176 --strictPort --bypass-lock
```

```powershell
node tests/run-assistant-tools.cjs --quality
node tests/run-assistant-tools.cjs --quality-holdout
node tests/run-assistant-tools.cjs --conversation
node tests/run-assistant-tools.cjs --day8
node tests/run-assistant-tools.cjs --day9 --browser
node tests/run-assistant-tools.cjs --budget-protection
node tests/assistant-http.cjs --budget
node tests/assistant-http.cjs --gemini
& ./.local-dev/php/php.exe -n tests/assistant-gemini-budget.php
node tests/assistant-rc-manifest.cjs
```

The [installation guide](assistant-installation-guide.md) covers explicit Flash and Flash-Lite startup and the shared request ledger. Production remains gated on company security and privacy approval, confirmed staging database access, authorized live acceptance, and review by fluent speakers.
