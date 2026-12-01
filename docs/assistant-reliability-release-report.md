# D&N Automart conversation reliability verification

## Runtime incidents

The exact log for `465bd60c33aa148be291bbb833619de8` identifies Gemini 3.5 Flash-Lite and fingerprint `38a4c4cba288678e5f9f60d904c9628e1453c279810f44f993380e41d8ea24f6`. The upstream response was HTTP 200 with `MAX_TOKENS`. PHP rejected the envelope under `discovery_envelope/truncated_at_token_limit` and mapped it to HTTP 502. No semantic action or inventory tool was accepted. The log has no selected vehicle or effective tool arguments. The turn used one Gemini request with 2,730 input, 16 output and 380 thinking tokens. Gemini took 2,709 ms and PHP took 2,742 ms total. [Fuel-economy incident report](assistant-fuel-economy-incident.md)

The earlier request `71711a341bab3900f92396cef79ddd6d` reached PHP semantic validation and failed `invalid_action_contract`. The rejected field was unavailable in the log. This release keeps the simplified action-and-language contract that addressed the conflicting fields. [Browse incident report](assistant-incident-71711a34.md)

## Changes

- Provider-backed follow-ups no longer reconstruct the whole session. An unrelated reply keeps the authorized selection, accepted requirements and pending budget question. A real shortlist replacement or ineligible reference clears the selection. Only server-owned outcome metadata is retained from earlier free-text history for subsequent provider calls.
- PHP now supplies the selected listing ID to the provider only when it belongs to the current shortlist. An allowlisted recommendation-explanation action reuses the existing PHP renderer and refreshes the listing. A repeat explanation is shorter and can still cite verified price and transmission relevance.
- Negotiation explains that the proposed price needs dealership confirmation. Viewing requests use the existing arrangement path. Both can attach the verified selected vehicle to a reviewable draft. A negotiation amount does not replace the saved search ceiling. Browsing copy describes current inventory without implying personal suitability.
- The prompt distinguishes approved general guidance from an unknown attribute of the selected car and places response-format instructions in the relevant provider stage. It does not add a local matcher for the supplied transcript. Recognized fuel economy still uses the deterministic, grounded missing-information reply.
- Existing tool deduplication, fail-closed response validation and global and per-model budgets remain in place. Failure logs now include the application HTTP status under the same request ID. No automatic retry was added. A discovery retry would cost another reservation, and live evidence that a corrective retry helps on either model is still missing.

## Supplied 13-turn browser replay

The exact transcript ran through Chromium, React, PHP and isolated synthetic MySQL. All 13 turns returned HTTP 200. Four turns resolved locally and nine used the scripted provider. There were no live requests or tokens and no customer inquiry was submitted. The browsing and budget turns displayed the eligible Aqua. Later factual, advice and negotiation turns did not repeat its card. Reviewable inquiry prefilling retained the Aqua.

Before this release, repeating the recommendation question produced the same paragraph, and the price negotiation got viewing-appointment language. The updated transcript gives a shorter explanation with the verified LKR 8,750,000 listing price and automatic-transmission relevance, then tells the customer an offer can be sent through the inquiry and requires dealership confirmation. The exact fuel question still replies “Toyota Aqua eke actual fuel economy eka (km/L) listing eken confirm karanna ba,” followed by advice to compare measured use on a similar route. It gives no numerical km/L claim.

The harness records per-turn HTTP status, request ID, routing markers, rendered card counts, reply text and loopback latency in `.local-dev/reliability-replay-final.log`. The final run averaged 65 ms, with a range of 48–79 ms. These timings include local browser and PHP processing. The running loopback fingerprint matched the checked-out source at `093f0d9244565b9228f020752e2fba77843282f1a311a7301577da81aaa93070`.

## Evaluation and remaining failures

The separate keyless holdout contains four multilingual conversations and 16 turns. Thirteen met the authored answer and next-action checks: English 4/5, Sinhala 4/4, Singlish 3/4 and mixed 2/3. The English approximate-budget turn added a route question after listing options. The Singlish budget reduction updated the ceiling but did not state the expected amount in the reply. The mixed greeting with a browsing request reached the unconfigured provider. The holdout kept these results visible and made ineligible listings a hard failure. None appeared.

The established 240 quality cases, four quality holdouts, 120 scripted profile conversations and 120 SQL-backed cases passed. The needs, monetary and fuel cases, budget protection, Day 8 and Day 9, inventory, privacy, wire, accounting, HTTP and browser checks passed. The build passed with the existing Vite large-chunk warning and both dependency audits reported zero vulnerabilities. The supplied browser harness does not assess model intent recognition. Fluent-speaker friendliness and naturalness remain unscored.

The model budget planner showed 292 Flash-Lite and 10 Flash requests left for the Pacific day after reserves, with 292 remaining globally. Rolling-minute headroom was ten for Flash-Lite, four for Flash and ten globally. The verification shell reported no key. The project’s Free-tier daily, minute and input-token headroom was unconfirmed. No Gemini calls were made in this run. Matched live semantic accuracy, token use, latency and retry outcomes remain unmeasured. Deployment remains disabled pending authorized live acceptance, fluent-speaker review, privacy approval and the outstanding production security checks.

## Files and commands

Runtime edits are in `backend/assistant/AssistantConversation.php`, `AssistantSemanticDecision.php`, `AssistantAdvice.php`, `AssistantReply.php`, `system-prompt.php` and `backend/api/assistant.php`. Tests and fixtures are in `tests/assistant-conversation.php`, `assistant-advisor.php`, `assistant-frontend.cjs`, `assistant-day-9-browser.cjs`, `assistant-integration-router.php`, `run-assistant-tools.cjs` and `tests/fixtures/assistant-reliability-*`.

From the repository root, run offline verification:

```powershell
node tests/run-assistant-tools.cjs --reliability-browser
node tests/run-assistant-tools.cjs --advisor
node tests/run-assistant-tools.cjs --conversation
node tests/run-assistant-tools.cjs --quality
node tests/run-assistant-tools.cjs --quality-holdout
node tests/run-assistant-tools.cjs --day9
node tests/run-assistant-tools.cjs --budget-protection
node tests/run-assistant-tools.cjs --acceptance-offline
node tests/assistant-http.cjs --gemini
npm.cmd --prefix 'front end' run build
```

For a local, keyless restart, stop the foreground PHP server before binding the same port. Start each service in its own terminal.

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

For a live verification restart, first confirm the existing project’s Free-tier allowance. In the private backend terminal holding the existing key, stop the scripted listener and select a single profile.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model FlashLite
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```

Use `-Day5Model Flash` and `-GeminiFlash` for the matched Flash run after stopping Flash-Lite. Keep separate sessions and result records. Count a turn toward model evaluation only if its request ID records a reached Gemini provider and a nonzero request count. The exact recognized km/L question remains a zero-call local regression. Use the unfamiliar recommendation, negotiation and inspection turns as matched provider-dependent checks if both quotas permit.
