# Availability and alternative-search verification

## Manual incident

The closest log for the Honda Fit failure is request `8c994956566362ef9c9ff295ee321a3a`, recorded at 6:13:07 p.m. Sri Lanka time on December 1, 2026. The original customer report did not provide a request ID. The matching sequence is inferred. The historical log did not retain the session, exact customer message, accepted filters, second tool arguments or selected listing.

The logged release was `cfc5d82262d3c417d456b0abec5b0b8191613d8597f8f5b955e939e7cd9bced6`, with Flash-Lite and HTTP 200 upstream. Gemini's last candidate ended with `STOP`. PHP rejected the repeated effective lookup at `tool_orchestration/repeated_effective_arguments` and returned HTTP 502 `tool_limit`. There was no completed semantic action. The log records a search tool, two provider requests, 4,518 input tokens, 38 output tokens, zero thinking tokens and 3,988 ms for the PHP turn. It records no timeout, truncation or provider rate limit.

The preceding potential match, `05aede73bc3e1eed5af0e1237ae79543`, reached the provider inventory renderer after a search. Its proposed make is redacted. It recorded three requests, 5,289 input and 104 output tokens, zero thinking and 5,388 ms total. The log alone cannot establish whether a prior Toyota filter was applied to the Honda request. On the current one-row synthetic public view there is no available Honda Fit.

Earlier failures retain their original evidence. [Browse validation](assistant-incident-71711a34.md) · [Fuel economy truncation](assistant-fuel-economy-incident.md) · [Memory](assistant-conversation-memory-incident.md) · [Token management](assistant-gemini-token-reliability.md)

## Correction

Clear named availability questions now resolve to an exact make/model query against the existing public read-only view. This route distinguishes one listing, multiple listings and no available match. An absent public row leaves the exact status unverified. Reserved and sold rows are omitted by design. No access was added to recover or expose their private states.

Recognized alternative queries are temporary. They apply the accepted ceiling, other hard filters and exclusions. An existing fixed make conflict produces a clarification. An empty alternative search leaves the selected vehicle and accepted filters intact. When the customer returns to a previously discussed model, PHP checks the authorized session reference and refreshes it before naming a price or availability. A provider-finalized empty search retains the prior reference, but existing filters still determine whether it can be used. Unfamiliar requests remain on the validated provider path. No model settings, tool limits, ledger rules or token caps changed.

## Browser replay and regressions

The exact 16-turn transcript ran through Chromium, React, PHP and the isolated synthetic inventory. Each turn received HTTP 200. The four incident and recovery turns below ran locally with no scripted decisions.

| Turn | Actual corrected reply |
| --- | --- |
| Alternative Honda | Danata oyage filters walata match wena available Honda ekak hambune naha. |
| Honda Fit availability | Public listings wala available Honda Fit ekak hambune naha. Dan status eka confirm karanna ba. |
| Previous Aqua | Toyota Aqua eka LKR 8,750,000.00. Listing eke Hybrid, Automatic, 38,000 km kiyala thiyenawa. |
| Aqua availability | Public inventory eke Toyota Aqua ekak danata available kiyala thiyenawa. |

The complete captured responses, status codes and request IDs are in `.local-dev/availability-browser.log`. The fixture used scripted choices for model-dependent turns. It showed only the eligible synthetic Aqua in the two-brand browsing turn. That fixture is evidence for renderer grounding, not for Gemini's ability to interpret a two-brand request.

The SQL-backed case checks cover single and multiple matching listings, a sold fixture, a reserved fixture and an unknown model, budget limits on alternatives, and refreshing prior context. Older SQL and HTTP tests cover freshness, exact boundary prices, missing specifications/media, unavailable infrastructure and request protection. Advisor, needs, conversation, 240 quality cases, both existing holdout suites, budget, offline acceptance, Day 9, Gemini wire and ledger checks passed.

The same 131-turn keyless evaluation rose from 61 to 64 strict passes. Partial passes stayed at 10, provider-disabled failures fell from 60 to 57, and 99/99 returned cards matched MySQL. Memory remained 19/19, selected budget checkpoints 13/16, and the independent holdout 9/16. There were zero classified critical failures in this capture. Mean local HTTP latency was 38.3 ms, median 38.4 ms and p95 52.8 ms. [Candidate transcripts](assistant-conversation-evaluation-availability.md) · [Remaining cases](assistant-conversation-failure-report-availability.md)

## Live acceptance

The updated fingerprint is `ec0ed6c84cb69e8da640de8dea7bc068f2d77fec451116722b5986f0718e2c25`. The read-only preflight matched it and confirmed the synthetic public inventory. The local planner showed 272 daily requests and ten rolling-minute slots available. The evaluation shell had no key and Google project headroom was unconfirmed. This implementation pass sent **zero live calls or tokens**. The archived manual turn is incident evidence, not a corrected-release acceptance run. Actual live accuracy, naturalness, privacy approval and production security gates remain open. Public deployment stays disabled.

Runtime changes are confined to `AssistantLocalSearch.php`, `AssistantConversation.php`, `AssistantAdvice.php` and `AssistantTurn.php`. Test changes cover the advisor suite, isolated evaluation and live runners, the browser harness, its fixture router and the new replay fixture.

## PowerShell

```powershell
node tests/run-assistant-tools.cjs --advisor
node tests/run-assistant-tools.cjs --availability-browser
node tests/run-assistant-tools.cjs --conversation-evaluation --availability-candidate
node tests/assistant-conversation-evaluation-report.cjs --availability-candidate
node tests/assistant-live-conversation-evaluation.cjs --availability-candidate
```

After privately confirming the existing key and Google project quota, stop the old foreground listener and run these from the private backend terminal:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```

Use the [live acceptance quota settings](assistant-live-conversation-evaluation.md) in the evaluation terminal. Start with C3, then choose A16 after C3 completes and quota is reconfirmed. Add `--restart-incomplete` to archive and redo an interrupted conversation. Use `--availability-candidate` on both initial and resumed runs. Do not reuse a result file from a different fingerprint.

```powershell
$env:AI_LIVE_CONVERSATION = 'C3'
node tests/assistant-live-conversation-evaluation.cjs --availability-candidate --execute
# After C3 completes and headroom is reconfirmed:
$env:AI_LIVE_CONVERSATION = 'A16'
node tests/assistant-live-conversation-evaluation.cjs --availability-candidate --execute
```
