# Gemini conversation incident 71711a341bab3900f92396cef79ddd6d

## What happened

The exact request arrived at 4:25:58 p.m. Sri Lanka time on December 1, 2026. The saved logs show the following.

| Signal | Recorded or derived result |
| --- | --- |
| Release fingerprint | `4b12d734e302e4f900f78c1b8ccd89812b91bcbd846df22d61bab7cc629e97e5` |
| Provider | Gemini `gemini-3.5-flash-lite` |
| Authentication | The running adapter obtained a successful Gemini response, so a working key was present for this turn. The current verification shell reports `keyPresent: false`. |
| HTTP | The logged failure maps to HTTP 502 in PHP. The original browser response headers were unavailable. Successful upstream HTTP 200 is implied by the fact that the adapter reached argument validation. |
| Language, intent and proposed fields | No final intent or action committed. The accepted language and raw proposal were not recorded. The English error copy does not establish the customer's detected or proposed language. |
| Path | One discovery request with native function declarations. PHP reached the no-inventory `resolve_conversation` validator. |
| Tool calls and effective arguments | Zero inventory tools. No effective inventory arguments. The logged `toolRequests: 1` counts a provider request with tool declarations enabled. |
| Provider finish reason | `STOP` is implied by the adapter, which rejects every other reason before this stage. The literal field was not logged. |
| Parsing | The upstream JSON envelope and native function-call object parsed. No separate structured JSON finalization was issued. |
| Validation and error | `semantic_decision/invalid_action_contract` mapped to `invalid_provider_response`. That check covered the allowed keys, primary intent and action pairing, language, clarification flag, inventory flag and secondary-intents shape. The individual failing member and submitted values cannot be recovered. |
| Usage | 1 request, 2,781 input tokens, 51 output, 273 thinking, 3,105 total, zero upstream failures or rate limits. |
| Timing | 2,835 ms upstream, 2,880 ms total PHP turn. |

The confirmed problem was at the acceptance boundary between Gemini and PHP. The old function declaration allowed intent, action and flags to be generated independently, while PHP required them to agree. The evidence does not distinguish a missing field, an unsupported action or intent, or an inconsistent combination. It does rule out truncation, authentication, quota and missing inventory evidence for this turn.

## Correction

The native conversation function now requires only an allowlisted action and language. Greeting and guidance topic are optional, with strict validation. PHP derives the internal intent and flags. A browse offer can respond without inventory results. A request to see actual listings can still take the verified search path, and listing claims continue to require current MySQL evidence. The exact incident sentence was added only to the transport test.

The adapter retains the same Gemini endpoint, `LOW` thinking setting, default 400 output-token cap, three discovery tool rounds and six inventory-call cap. Conversation can complete in one native function call. Inventory replay still uses the existing finalization schema with exact issued result IDs. The duplicate-tool guard, reservations, global budget, request margins and provider authentication handling are unchanged. The live incident accepted the original function on the wire, so there is no evidence that raising limits or replacing structured inventory finalization would help this error. Google documents the two API mechanisms separately. [Function calling](https://ai.google.dev/gemini-api/docs/function-calling) · [Structured outputs](https://ai.google.dev/gemini-api/docs/structured-output) · [Thinking](https://ai.google.dev/gemini-api/docs/thinking)

For future incidents, locally restricted diagnostics distinguish wire rejection reasons and log sanitized language, upstream HTTP status and finish reason. Raw arguments remain private. The customer sees “I couldn’t finish that reply. Could you try again?” for an English response-validation failure and retains the secondary request ID. Existing localized copy applies when the language is known.

## Before and after

The live customer saw “The vehicle assistant could not verify its response.” The corrected offline transport replay passed through the Gemini adapter, PHP and the isolated MySQL HTTP fixture with HTTP 200, zero inventory tool calls and one simulated Gemini request. Fixture request ID `10bdd9d7dd2907f053611f92278e858b`.

> Hi! Ow, danata thiyena cars pennanna puluwan. Okkoma balamu da, nathnam model ekak hari budget ekak hari anuwa balamu da?

The HTTP fixtures covered an unseen browse request plus four other conversational decisions. Malformed native arguments produced a precise validation reason, friendly copy and a correlation ID without being logged. PHP wire, inventory grounding, budget preservation, request ledger, advisor and offline regression suites passed.

## Live verification and restart

No new live requests or tokens were consumed. The read-only local planner reported 297 Flash-Lite requests remaining for the Pacific day and 297 globally after reserves, with ten rolling minute slots in both ledgers. Google project Free-tier status and active requests-per-minute, requests-per-day and input-token headroom could not be confirmed. Check the existing project before replaying the exact message and the seven supplied variations in fresh synthetic sessions. A qualifying replay must record `route: gemini` and a nonzero count for that request ID. [Google project rate limits](https://ai.google.dev/gemini-api/docs/rate-limits) · [AI Studio quota dashboard](https://aistudio.google.com/rate-limit?timeRange=last-28-days)

From the repo root, in the private backend terminal holding the existing key, stop the old PHP listener with Ctrl+C before restarting. The configuration check is offline. The live replay remains gated on confirmed quota.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model FlashLite
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```

If the frontend is already connected to port 8188, keep it running. To start it in a separate terminal from the repository root:

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8188'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5176 --strictPort --bypass-lock
```

Modified files are `backend/assistant/AssistantSemanticDecision.php`, `GeminiProvider.php`, `AssistantConversation.php`, `AssistantAdvice.php`, `AssistantReply.php`, `backend/api/assistant.php`, `tests/assistant-gemini.php` and `tests/assistant-http.cjs`. The running loopback PHP fingerprint matched the updated checkout `38a4c4cba288678e5f9f60d904c9628e1453c279810f44f993380e41d8ea24f6`. Live improvements remain unmeasured.
