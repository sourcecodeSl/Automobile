# D&N Automart assistant release candidate

The candidate improves conversational advice and confirmation while keeping the existing React, PHP, MySQL and Gemini architecture. It is ready for further local evaluation. The public deployment gate stays closed.

## Diagnosis

| Customer turn | Closest archived Flash-Lite diagnostic | Historical provider usage |
| --- | --- | --- |
| Greeting and buying intent | An unnecessary brand lookup was followed by `final_decision/result_count_mismatch`, which maps to HTTP 502. The rejected response payload was unavailable. | 3 requests, 4,980 input, 34 output, 0 thinking tokens, 4,466 ms |
| Approximate LKR 9 million budget | The old local matcher missed the full statement and the old parser allowed a wider range. The provider discovery response was truncated and PHP mapped it to HTTP 502. | 1 request, 2,174 input, 16 output, 380 thinking tokens |
| Fuel-saving preference | The prior matcher missed an indirect fuel-saving expression. PHP reached its tool limit after repeated discovery and returned HTTP 502. | 4 requests, 9,049 input, 84 output, 226 thinking tokens, 7,588 ms |

The original browser turns have no request IDs, so each historical correlation is inferred. The corresponding logs recorded no upstream quota failures. The existing request IDs now appear in the browser on errors. When enabled locally, turn diagnostics also log the fingerprint, route, model when initialized, safe intent and action enums, and latency. Historical records and ledgers were preserved. The running loopback PHP fingerprint matched the checkout.

## Behavior changes

- Gemini’s existing conversation decision now supports first-car and compact-size proposals, a driving-route clarification, and explicit negotiation, unsupported and privacy actions. PHP confirms a proposed preference before updating the session. An interruption cancels the pending proposal. Known route and preference information suppresses duplicate questions.
- Short confirmations, including Sinhala script within a mixed-language conversation, retain the conversation language. Trip distance is distinct from odometer mileage. PHP remembers stated monthly distance and distinguishes city, highway and mixed driving. It asks a first-time buyer about their route when it can inform the advice.
- Approved localized guidance covers hybrid drawbacks, battery diagnostics, automatic transmissions, maintenance and first-car shopping. It explains what to check without making claims about the condition or suitability of a specific listing. Battery questions that include other requested facts remain on normal routing.
- Recognized Sinhala approximate budgets stay conservative. A supported relative budget decrease preserves the original strict comparison and operates in exact cents. For example, reducing a strict LKR 9 million ceiling by five lakhs gives a stated ceiling of LKR 8.5 million and an effective maximum of LKR 8,499,999.99.
- Simple recommendation requests can reuse the accepted profile. Cards and reasons continue to use eligible, verified listings. Changes to travel, luggage or other preferences count when assessing whether advice is repetitive. The frontend shows a reply indicator for both conversational and inventory responses.
- The existing standalone conversational route can finish with one provider request. The existing inventory replay and finalization protocol remains in use. The duplicate-effective-arguments check still terminates a non-progressing batch. Compatibility of combined replay and finalization requires live verification on both models.

## Customer examples and measured results

The reported Singlish opener now greets the customer and asks for their budget. The customer can reply “laksha 90 wage” and get eligible inventory within LKR 9 million. The synthetic browser replay also handled a follow-up about battery condition with practical diagnostic advice and no repeated card.

| Verification | Result |
| --- | --- |
| New scripted profile matrix | 120/120, 30 in each of English, Sinhala, Singlish and mixed. The matrix combines 40 authored openings with three follow-up contexts using scripted decisions. It exercises confirmation, context, interruptions, language and boundaries. It does not measure provider interpretation of those openings. |
| Separate guidance holdout | 5/5 locally with no provider transport |
| Six supplied conversations, provider unconfigured | 26/48 turns returned local replies. 22 reached the unavailable provider path. No state rollback or eligibility assertion failed. Reply counts are coverage, not answer-quality scores. |
| Existing deterministic quality and holdouts | 240/240 and 4/4 |
| Needs profile and planning | 100/100 main cases, 8/8 needs holdouts, four planning holdouts, 12 approximate-budget and 12 fuel cases |
| SQL, monetary and budget checks | 120/120 Day 9 SQL-backed cases, 25/25 budget audit cases, plus existing normalization, availability refresh and inventory tool checks |
| Integration | Scripted multilingual, Day 8, offline acceptance, HTTP, wire-format, privacy, quota accounting and Chromium/Vite/PHP/isolated MySQL passed |
| Build and dependency checks | TypeScript and Vite passed with the existing large-chunk warning. Complete and production-only npm audits each found zero vulnerabilities. |

The new scripted matrix averaged approximately 0.2 ms per PHP turn in the local harness. The four HTTP wire fixtures took one simulated provider request each. The token counters of 22 input, 3 output and 4 thinking were fixture values. All new tests sent zero external Gemini requests and consumed zero live tokens. Current live latency, tool choice, failure frequency, quality and cost are unmeasured.

Unresolved keyless turns include several first-car openings, ambiguous family fit, preference changes, negotiations and viewing requests. The six replays include examples where the assistant relied on model semantics, and no model interpretation was verified for those turns. No fluent-speaker naturalness review was performed.

## Matched live plan

Use separate fresh synthetic sessions for both models. Send the same wording, record PHP’s chosen route on each turn, and score model-routed turns separately from locally resolved ones. The held-back opening pairs in [the semantic report](assistant-semantic-conversation.md) provide language-balanced starting cases. Add the 22 unresolved keyless turns only with their preceding context and while the verified allowances cover the entire next turn. Keep each model’s result artifact distinct from this candidate’s offline runs and the archived Flash-Lite baseline.

Score intent and secondary intent, language consistency, requirement extraction, next action, clarification, tool choice and effective arguments, verified facts, budget compliance, context retention and unresolved turns separately. Record calls, tokens by type, retries, validation outcomes, latency and duplicate cards. For human review, score naturalness, warmth and practical usefulness from 1 to 5 with a fluent reviewer. A critical factual, price-boundary, privacy or security failure blocks acceptance regardless of the aggregate score.

The read-only planner reported 10 usable Flash requests and 300 usable Flash-Lite requests for the Pacific day, with 300 remaining globally after reserves. Its rolling minute snapshot showed four available Flash slots, ten Flash-Lite slots, and ten global slots. Those are application allowances from one snapshot. The key was unavailable in the verification shell and Google AI Studio Free-tier RPM, RPD and input-token headroom were unconfirmed. Live testing requires that confirmation. Public release also requires authorized live acceptance, fluent-speaker review, company privacy approval and the open production security gates.

## Modified files

- `backend/assistant/AssistantSemanticDecision.php`, `GeminiProvider.php` and `system-prompt.php` define the decision choices and guidance.
- `backend/assistant/AssistantConversation.php`, `AssistantNextAction.php`, `AssistantNeeds.php`, `AssistantTurn.php`, `AssistantAdvice.php` and `AssistantReply.php` handle confirmation, context, language, budget updates and rendering.
- `backend/api/assistant.php` records restricted runtime diagnostics. `front end/src/components/assistant/AssistantChat.tsx` updates the loading text.
- `tests/assistant-advisor.php`, `tests/fixtures/assistant-advisor-conversations.php`, `tests/fixtures/assistant-advisor-transcripts.php`, `tests/run-assistant-tools.cjs`, `tests/assistant-frontend.cjs` and `tests/assistant-rc-manifest.cjs` cover the new suite and separate fingerprint.

## PowerShell commands

At the repository root, run synthetic MySQL and then scripted PHP in separate terminals if their ports are free.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-mysql.ps1
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8188
```

In the frontend terminal:

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8188'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5176 --strictPort --bypass-lock
```

From the repository root, run offline tests and inspect application allowances:

```powershell
node tests/run-assistant-tools.cjs --advisor
node tests/run-assistant-tools.cjs --needs --browser
node tests/run-assistant-tools.cjs --quality
node tests/run-assistant-tools.cjs --quality-holdout
node tests/run-assistant-tools.cjs --budget-protection
node tests/run-assistant-tools.cjs --acceptance-offline
node tests/assistant-http.cjs --gemini
npm.cmd --prefix 'front end' run build
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model Flash
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model FlashLite
```

Once Free-tier headroom is confirmed in the existing project, use the masked key setup in the [installation guide](assistant-installation-guide.md). Stop the scripted listener before selecting one model on port 8188. Keep synthetic inventory and the same Vite settings.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlash -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlash -Port 8188
# For the matched Flash-Lite run, stop Flash and select Flash-Lite explicitly.
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```
