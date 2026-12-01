# D&N Automart systematic reliability verification

## Incident evidence

| Failure class | Verified evidence and existing correction |
| --- | --- |
| Semantic validation | Request `71711a341bab3900f92396cef79ddd6d` reached `semantic_decision/invalid_action_contract` and mapped to HTTP 502. The rejected argument was not logged. The simplified action-and-language contract remains in use. |
| Output truncation | Request `465bd60c33aa148be291bbb833619de8` reached Flash-Lite and returned `MAX_TOKENS` before a semantic action or inventory call was accepted. Usage was one request, 2,730 input, 16 output, 380 thinking tokens, and 2,709 ms upstream. |
| Discovery loop | The closest matching fuel-saving incident logged four discovery calls and `tool_limit`. There was no original request ID to confirm the match. The existing deduplication guard stops a non-progressing batch. |
| Approximate budget | The closest matching log recorded truncated discovery. The standalone approximate parser now searches up to the stated amount. Existing strict ceilings retain the one-cent boundary. |
| Memory loss | The prior PHP parsers missed the attached Singlish monetary boundary and the monthly travel marker. A generated provider search ceiling is not authoritative state. Nearby archived Flash-Lite turns recorded a proposed LKR 9 million search followed by `ask_budget`. The historical log did not preserve session snapshots. |
| Quality and missing facts | Browser and HTTP fixtures exercise concise browsing, repeat explanations and practical advice for unknown listing fields. A missing specification does not produce an invented fact or application error. |

See the archived [fuel incident](assistant-fuel-economy-incident.md), [memory incident](assistant-conversation-memory-incident.md), and [token audit](assistant-gemini-token-reliability.md) for supporting logs and token profiles. This pass retains Flash-Lite MINIMAL with 384 discovery and 256 finalization tokens, and Flash LOW with 512 and 384 respectively. The existing single corrective retry after truncation still requires a reservation and remaining time. Provider caps and accounting were left in place.

## State and response changes

Before this pass, a local social reply could clear an unresolved budget-unit question. The assistant also lacked a dedicated answer for recalling saved needs and had no separate state for hypothetical fuel inputs.

After this pass, read-only recall answers report the validated budget, travel and profile without querying inventory. The selected vehicle and its price are still verified by the existing read-only tools when answering a budget-difference question. Unrelated local replies preserve unresolved budget clarification. Both expected provider failures and unexpected exceptions restore the pre-turn state. Actual budget eligibility remains in the exact PHP filters, while the stated boundary is retained for display and relative adjustments. Travel and soft preferences live in the needs profile. The server stores fuel-price and economy assumptions separately from the accepted needs and verified inventory.

The calculator requires explicit hypothetical wording. At 1,500 km/month, assumed 20 km/L and assumed LKR 300/L, it returns 75 litres and LKR 22,500 per month. It uses integer arithmetic and does not publish the input as a verified vehicle specification. The calculator supports those assumptions across successive turns.

The authorized listing, protected budget filter, session isolation, tool allowlisting and verified status checks all remain in place. Actual viewing arrangements still require dealership confirmation and manual submission of an inquiry.

## Observed evaluation

- The exact 12-turn transcript ran through Chromium, React, PHP and isolated MySQL. Every expected turn rendered. A synthetic Aqua at LKR 8,750,000 was LKR 250,000 below the accepted ceiling. The 1,500 km monthly estimate and LKR 9 million ceiling survived to the end, follow-up cards were suppressed, and the actual km/L remained unknown. Model-dependent choices in this run used a scripted adapter.
- The exact 10-turn unseen memory transcript passed locally. Final state retained LKR 9 million, approximately 2,000 km/month, automatic transmission, four family members and the economy preference.
- Twenty-four generated orderings of travel, family and transmission updates across English, Sinhala, Singlish and mixed language converged on the same hard filters and profile. Each checked persisted state after each update, not just the final message.
- The existing keyless holdout remained 15/16. The mixed-language browse opener still requires the provider. The other 48-turn keyless replay retained 22 provider-dependent turns. These counts do not measure live accuracy.
- The 240-case quality, 120 scripted profile and 120 SQL-backed suites, needs, conversation, older holdouts, budget, Day 8, Day 9, offline acceptance, HTTP, wire, privacy and accounting tests passed. Fault fixtures exercised malformed responses, truncation and retry accounting, rate limits, service errors, timeout, missing key, unavailable backend, repeated tools, expired sessions, stale data, ambiguous references and exception rollback. TypeScript/Vite built with its existing bundle warning. Both dependency audits reported zero vulnerabilities.

The replay log is `.local-dev/systematic-browser.log`. No live API requests or tokens were consumed. The verification shell reports no Gemini key and the Google project’s Free-tier quota is unconfirmed. The application planner showed 288 Flash-Lite and global requests and ten minute slots after reserves at the time of the check. Live accuracy, provider latency, native-speaker naturalness and production privacy/security approval remain open. Public deployment stays disabled.

Runtime changes are in `AssistantAdvice.php`, `AssistantConversation.php`, `AssistantNextAction.php` and `AssistantTurn.php` under `backend/assistant`. Tests cover `assistant-advisor.php`, `assistant-conversation.php`, the Chromium harness, the offline fixture router and the new systematic replay fixture.

## PowerShell commands

From the repository root:

```powershell
node tests/run-assistant-tools.cjs --systematic-browser
node tests/run-assistant-tools.cjs --advisor
node tests/run-assistant-tools.cjs --conversation
node tests/run-assistant-tools.cjs --quality
node tests/run-assistant-tools.cjs --day9
node tests/assistant-http.cjs --gemini
```

For a local restart, stop any existing listener before binding its port. Run these in separate PowerShell terminals from the repository root:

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

For a live verification restart, first confirm Free-tier quota and load the existing key in the private terminal. Then stop the scripted listener and run:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model FlashLite
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```
