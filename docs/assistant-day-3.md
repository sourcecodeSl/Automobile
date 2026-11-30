# D&N Automart Day 3 conversation backend

Day 3 adds the provider contract, bounded conversation flow, and server-rendered replies for the nine existing inventory tools. The test router exercises the chat endpoint with a scripted mock and real read-only MySQL queries against synthetic stock. A normal server still returns `501 chat_not_implemented` when enabled. No approved provider, model or credential is configured in the inspected environment.

## Architecture and grounding

1. The PHP endpoint validates the method, feature flag, content type, 8 KiB body cap, UTF-8 JSON, and the configured message length. It accepts a single `message` field.
2. The endpoint opens a cookie-isolated, server-side session. It passes bounded conversation context to the provider along with the system prompt and nine approved tool schemas. Browser-supplied history, filters, roles, and tool data are rejected.
3. The provider returns a normalized tool batch or final decision. The orchestrator validates shape and limits, merges missing search constraints with the previous search, applies explicit filter updates, and normalizes LKR expressions with `LkrPrice`. The existing registry validates each call and executes fixed PDO queries.
4. PHP sends the approved tool results back to the provider. The provider selects results by opaque call IDs that PHP issued for the current request. PHP freshly executes the selected calls before responding. The output renderer builds the localized text and vehicle cards from those fresh results. A changed or disappeared listing cannot be recovered from conversation history.

The system prompt covers English, Sinhala, Singlish, mixed-language questions, common spelling and transliteration, Sri Lankan money units, follow-up filters, clarification, verified stock, and privacy boundaries. PHP accepts a final decision with only language, intent kind, and result IDs. Any provider-supplied free text, price, vehicle object or listing ID in that decision is rejected. Factual text uses fixed localized templates and verified public fields. Model decisions can still choose the wrong intent, language, or filters, which requires live evaluation.

Vehicle cards retain the existing public schema, including exact two-decimal prices, null specs, and numeric media URLs. Tool results and listed descriptions are not interchangeable. Only structured public fields are used. A missing listing is unavailable through the public view, and recorded availability does not establish physical location or delivery timing. Render message and listing strings as plain text in the future frontend.

## Provider adapter and configuration

Implement `AssistantProvider::complete(array $request, int $remainingMs, int $maxOutputTokens): array` for a company-approved provider. The request contains the current message, system prompt, server history, selected IDs, search filters, tool definitions and prior tool rounds. A tool batch has `type: "tools"`, `calls: [{name, arguments}]`, and optionally `dropFilters` for explicit user changes in the first round. A final decision has `type: "final"`, `language`, `kind`, and `resultIds`. Kind is one of `inventory`, `greeting`, `clarify_budget`, `clarify_vehicle`, `clarify_preferences`, `unsupported`, or `private`. A non-inventory decision must use an empty result-ID array.

To connect a live provider later, register an explicit server-side factory for the approved adapter and replace the current local-test-only adapter gate with that factory. Confirm the approved upstream endpoint and API format, then supply its adapter identifier in `AI_PROVIDER`, the approved model ID in `AI_MODEL`, and its key in `AI_API_KEY` through the PHP process secret store. Never use Vite environment variables or return credentials to the browser. Setting these variables alone cannot turn on a live adapter in Day 3. The test mock is loaded only by `tests/assistant-mock-router.php`.

| Setting | Default and role |
|---|---|
| `AI_ASSISTANT_ENABLED` | `0`. Set to `1` only for an approved environment with a functional adapter. |
| `AI_PROVIDER`, `AI_MODEL`, `AI_API_KEY` | Blank. Reserved for explicit live adapter wiring. |
| `AI_REQUEST_TIMEOUT` | 8 seconds. The orchestrator passes remaining milliseconds to every provider call and checks the deadline before and after external operations. |
| `AI_MAX_INPUT_LENGTH` | 1,000 Unicode code points, in addition to the 8 KiB transport body limit. |
| `AI_MAX_CONVERSATION_TURNS` | 6 prior user turns, with a separate 12,000-byte JSON history cap. |
| `AI_MAX_TOOL_RESULTS` | 5 listings by default, with the existing hard ceiling of 25. |
| `AI_MAX_OUTPUT_TOKENS` | 400 tokens per provider reply. The live adapter must set the upstream token cap. |
| `AI_SESSION_REQUESTS_PER_MINUTE` | 10 accepted attempts per session per rolling minute. |

The adapter must use HTTPS with certificate verification, fixed approved egress, and a transport timeout no greater than the remaining budget. Bound upstream input and output tokens and bytes, map authentication, timeout, throttling, outage and invalid payloads to safe errors, and avoid retries that can exceed the budget. The PHP orchestration allows four provider rounds, six requested tool calls and up to three final refreshes. It bounds accumulated tool data to 64 KiB and normalized provider replies to 8 KiB. The PHP checks cannot interrupt a blocking adapter, PDO call, or session lock. Configure database, worker, and gateway timeouts before public release.

## Conversation context and rate controls

The endpoint uses a dedicated strict-mode HttpOnly and SameSite=Lax session cookie scoped to the chat path. The cookie is Secure when PHP sees HTTPS. Prior user turns, search filters, and verified listing IDs are kept in the server-side session. Idle context expires after 15 minutes, and failed requests do not update it. IDs are references for a fresh tool call.

Session throttling returns HTTP 429 with Retry-After. A visitor can start a new session, so gateway limits and direct-origin protection remain mandatory. Configure a dedicated short-lived session store and expiration or cleanup for old session files. Verify HTTPS detection behind the deployment proxy, worker limits, global provider spend quotas, and redaction policy for shopper-supplied personal data. Logs emitted here contain request IDs and safe error categories. There is no provider traffic in the verified environment.

## HTTP contract and examples

`POST /backend/api/assistant.php` accepts `Content-Type: application/json`. For a follow-up the browser retains the session cookie. The request schema remains the same in each language.

```json
{"message":"Show me Toyotas."}
```

```json
{"message":"දැනට තියෙන වාහන මොනවාද?"}
```

```json
{"message":"Danata thiyena cars monawada?"}
```

A successful response has `requestId`, `message`, `language` (en, si, singlish or mixed), `vehicles`, and `clarificationRequired`. For example, the mixed-language mock asks a new visitor to identify a listing before answering a mileage follow-up.

```json
{"requestId":"00000000000000000000000000000000","message":"Check කරන්න ඕන මොන listing එකද?","language":"mixed","vehicles":[],"clarificationRequired":true}
```

Errors keep the Day 1 shape with `error.code`, `error.message`, and `requestId`. Disabled and simulated upstream authentication, throttling or outage return 503. Missing live adapter returns 501. Provider timeout returns 504, malformed responses and tool errors return 502, and session limit returns 429. The request ID is also in `X-Request-Id`.

## Evaluation and testing

The mock evaluation executes all 90 existing questions using pre-annotated expected provider decisions. It checks tool selection and arguments as they pass through the orchestration, real fixture IDs, required price facts, response language markers, and clarification or refusal shape. It is a test of orchestration and rendering. Scripted tool selection and refusal decisions cannot measure model understanding or robustness.

From the checkout root with the local stack running:

```powershell
node tests/run-assistant-tools.cjs --conversation
node tests/assistant-http.cjs --conversation
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_mysql -d extension=pdo_sqlite tests/assistant-inventory.php
node .local-dev/smoke.cjs http://127.0.0.1:5173
Push-Location 'front end'
npm.cmd run build
Pop-Location
```

Before public release, rerun all 90 cases against the approved live adapter and report language, intent, call and argument accuracy, price and claim grounding, clarification and refusals by language. Validate prompt-injection resistance with real adversarial conversations, verify staging MariaDB grants and query timeouts, and confirm gateway controls and temporary context retention.
