# Day 9 local release candidate and verification

The subsequent frontend dependency pass resolved all five npm findings listed below. [Dependency remediation report](assistant-dependency-security-audit.md)

RC1-local is a recorded working tree for offline review. Public chat remains closed outside the loopback PHP development configuration. No deployment, commit or push was made.

## Runtime changes

- Explicit, supported customer exclusions are applied in PHP. Fuel, colour, make, model, transmission and manufacture-year floors affect searches independently of provider proposals. Positive filters and exclusions are both retained when they conflict, so the result is empty. The session keeps exclusions across ordinary provider-backed searches. An explicit removal affects only the named value. A listing with an unknown attribute cannot satisfy a hard exclusion on that attribute. The existing read-only views, bound values and current-availability checks still apply.
- Flexible fuel, colour, and supported transmission preferences affect ordering without changing eligibility. A negative fuel or colour preference can de-prioritize the known value. Matching verified preferences have equal weight. The existing price, mileage, or year order and listing ID break ties. An unknown value earns no preference match. Card explanations cite verified fields only.
- An explicit increase or decrease of a known, exact maximum uses integer cents and retains strict or inclusive semantics. A bare adjustment or unspecified prior maximum still asks for clarification. The supported relative parser currently recognizes English instructions with explicit amounts.
- The browser rejects redirects and bounds API response bytes and collection sizes before schema validation. These limits supplement existing same-origin routing, PHP session limits and server-side validation. They mitigate the assistant's exposure to oversized Zod inputs but do not remove the dependency advisory.
- The disposable browser fixture uses a loopback PHP test router and a read-only, random-name synthetic MySQL schema. The test router is under `tests/`. Vite proxies through the actual PHP endpoint with frontend mock mode off. The main local demo database was not altered.

## Verification

The pre-change working tree was clean at `abcb4f5b09163c3f84986e6183bcdd32f6325c87`. The Day 8, scripted conversation and two SQL budget suites passed together in 7.34 seconds. The existing HTTP, session, local error and simulated Gemini/TLS checks passed separately.

| Check | Outcome |
| --- | --- |
| Day 9 SQL scenarios | 120/120. English 30/30, Sinhala 30/30, Singlish 30/30 and mixed language 30/30. |
| Additional SQL checks | Relative exact cents and ambiguity, selective removal, soft vs hard conflict, exclusion persistence on ordinary inventory searches, blocked excluded details, reserved and repriced listings. |
| Previous SQL and conversation suites | 80/80 Day 8, 90/90 scripted conversations, 23/23 budget checks, 25/25 protection checks, and four bypass/ID guard checks. |
| HTTP, workflow and permissions | 83 Day 5 and seven Day 7 assertions, 17 evaluation workflow assertions, restricted MySQL reads, denied private tables and writes, origin and endpoint gates, Unicode, sessions, errors and TLS checks. |
| Multi-vehicle browser | Ranked cards and exact prices matched the SQL oracle. Comparison, pagination focus, responsive composer and response limits passed. First observed reply 154 ms, including polling. An earlier cold Vite run timed out waiting for the launcher. The final run warmed the entry module first. |
| Production build | Clean lockfile install and Vite build passed. Output `index-CmhIRXHq.js` with the existing size notice. |
| Repository | Historical checkpoint and ledger SHA-256 values matched their pre-change values. The production bundles were checked for frontend mock strings. |

The final browser-run SQL sample measured 10.09 ms mean, 14.40 ms p95 and 20.34 ms maximum on the synthetic fixture. The screenshots are `.local-dev/assistant-day9-ranking-desktop.png` and `.local-dev/assistant-day9-comparison-mobile.png`. The fixture-owner query plan estimated a scan of 34 source rows and a filesort of 10 derived candidates. The assistant reader correctly lacked the privileges to inspect that underlying plan. Production-scale plan and load measurements remain open.

`tests/fixtures/assistant-day-9.json` uses 60 prompts in two inventory contexts, including 60 actual budget-setting follow-ups. Its annotations specify intent, language, clarification, requested ranking or exclusion and effective maximum. The SQL oracle separately checks ordered IDs, exact decimal prices and availability. The extra assertions address conflict, state change and provider tool grounding. This is targeted deterministic coverage. It does not establish general multilingual naturalness, adversarial coverage or a held-out Gemini accuracy percentage.

Use a native-language reviewer to score future samples for understandable phrasing, correct register, sensible clarifications, consistent language and complete verified facts. Track factual errors separately from optional tool-argument differences. Store model, candidate fingerprint, fixture, request counts, token totals, latency and stop reason with any future live report.

## Security and release risks

The npm registry initially reset the advisory connection. A retry returned six high and five moderate reports. Compatible lockfile updates reduced the report to **two high and three moderate** affected packages. npm still recommends major upgrades for Vite/esbuild, Zod and React Router. Keep Vite and esbuild confined to local development and use the fixed same-origin app links. The assistant is client rendered and does not use React Router SSR hydration. Upgrade and rerun the security and application tests on an isolated upgrade branch before public release.

| Risk | Release treatment |
| --- | --- |
| Vite/esbuild tooling, high/moderate | Loopback-only development and never serve the dev server publicly. Upgrade the toolchain and verify the gateway. |
| Zod, high | Assistant byte and collection limits were added. The project still needs an audited dependency upgrade. |
| React Router, moderate | Assistant destinations are fixed route and listing fragments with validated IDs. Broader application routes still need migration and regression review. |
| Public ingress, abuse controls and private data | The public gate remains closed. Verify same-origin HTTPS, trusted forwarding, distributed rate and concurrency limits, view grants, secret handling, retention and redaction in the approved staging topology. |
| Staging and accessibility coverage | The fixture ran on MySQL 8.0.43. MariaDB 11.4 staging, production-sized query plans, physical mobile keyboards and manual screen-reader testing remain open. |

The inventory projection does not expose private tables. The assistant source uses React text rendering, fixed handover destinations and validated public image routes. Sanitized errors and provider traces remain limited to the existing local checks. The remaining dependency advisories and unverified staging controls preclude production readiness.

## Local commands

```powershell
node tests/run-assistant-tools.cjs --day9 --browser
node tests/run-assistant-tools.cjs --day8
node tests/run-assistant-tools.cjs --conversation
node tests/run-assistant-tools.cjs --budget-audit
node tests/run-assistant-tools.cjs --budget-protection
node tests/assistant-http.cjs --conversation --gemini
node tests/assistant-http.cjs --budget
node tests/assistant-gemini-tls.cjs
git diff --check
```

Use the Day 8 documented startup commands to run the regular public site and offline PHP backend. Run `npm.cmd run build` from `front end`. The fixture browser run starts its own PHP and Vite processes on loopback, takes screenshots and terminates its services.

Create a reproducible local manifest after building:

```powershell
node tests/assistant-rc-manifest.cjs | Set-Content -Encoding utf8 .local-dev/assistant-rc1.json
```

The manifest hashes the assistant source, public tool contract, prompt, runtime configuration source, datasets, lockfiles and built frontend assets. It contains no keys or ledger contents. The measured runtime was Node 24.18.1, npm 11.16.0, PHP 8.4.28 and MySQL 8.0.43.

## Live acceptance and benchmark integrity

The November 30 Pacific-window ledger remains at **341/350**. Nine requests remain, four above the five-request reserve. This falls below the required five-call case headroom. Google project quota and credentials were not polled in this offline run. **Zero live calls and zero upstream tokens** were consumed. The original 95% live accuracy target and any stronger-model benefit remain undetermined.

After explicit authorization and verification of both provider and local quotas, start with an English/provider-backed inventory question, then cover Sinhala, Singlish and mixed-language turns. Include a strict budget, optional fuel preference, a saved exclusion, ambiguous units, a comparison and a privacy refusal. Budget up to five requests per provider-backed turn plus five reserved. Four provider-backed turns therefore require 25 remaining requests before starting. Pause on provider errors or quota exhaustion and keep retries disabled.

The existing A/B/C evaluator uses a separate v4 namespace for this changed runtime and retains the original scorer, pacing, checkpoints, and shared ledger. Day 4 and Day 5 v1 through v3 artifacts remain separate. A full A/B/C run has a conservative 900-request ceiling including reserve, and spans multiple local quota windows. The additional Day 9 scenarios are a separate offline dataset. Compare stronger Gemini only using its independently approved model cap and a paired set of unresolved, provider-dependent cases after the Flash-Lite baseline.

```powershell
# Read-only quota plan
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All
# Existing v4 benchmark, only after authorization and sufficient quota
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -EvaluateDay5 All
```
