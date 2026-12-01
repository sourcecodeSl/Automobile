# D&N Automart conversation planning

## Runtime investigation

The active loopback listener returned the preceding advisory release's source fingerprint before changes. Sanitized diagnostics came from the Gemini 3.5 Flash-Lite runtime. The reported transcript lacked request IDs, so correlation to the historical log is based on the sequence and timestamps. The exact source fingerprint of those historical turns was not recorded.

| Reported turn | Matching log pattern | Root cause |
| --- | --- | --- |
| Greeting | Local, zero requests | Expected greeting route. |
| Family request and repeat | Three Gemini requests and public search on each turn | The prior needs branch required an accepted budget to apply personalized routing. It could therefore send a family request to the model, which selected search before the customer supplied a ceiling. Generic guidance and inventory templates could both omit budget discovery. |
| Daily-distance update | Three Gemini requests and public search | The earlier dispatch could search or recommend instead of acknowledging a commute update. |
| Why this car | Local, zero requests | The contextual explanation had appropriate data and repeated the vehicle name once per verified fact. |
| Luggage suitability | Three Gemini requests and a listing-details lookup | The system had no approved action for a listing-specific question about an unverified specification. Generic family guidance could replace a direct answer. |
| Test drive | Local, zero requests | The handover response carried no verified listing into the inquiry. |

The matched window recorded 12 Gemini requests, 21,286 input tokens, 190 output tokens and 829 thinking tokens. These are historical observations, separate from new offline measurements.

## Changes and customer outcome

- `AssistantNextAction.php` distinguishes direct suitability, dealership arrangements, budget discovery, preference updates and shortlist requests. It uses accepted session state and bounded intent signals. Browsing, comparisons and uncertain compound requests retain their existing tool or provider paths.
- `AssistantConversation.php` asks for a budget when needed, retains approximate daily distance separately from odometer mileage, and acknowledges profile changes without automatically rendering a new card. The planner uses fresh authorized details for luggage questions and inquiry references. `AssistantNeeds.php` recognizes luggage and requested child seats. Existing exact price and eligibility guards still apply.
- `AssistantAdvice.php`, `AssistantReply.php` and `GeminiProvider.php` use localized next-action copy, a single grounded vehicle summary and a validated handover decision. Complex semantic requests can still go to the configured provider. PHP determines accepted requirements and verified facts, and approved general guidance stays separate from listing data.
- `AssistantChat.tsx`, `api.ts` and `Landing.tsx` link to the dealership contact form. The page rechecks that a referenced public listing is available before prefilling a reviewable draft with the listing title and year. A typed draft is preserved. The page shows the dealership phone and email. Sending an inquiry requires the customer's existing submit action.

In the exact replay, the first family request asked for an approximate budget. Repeating it kept the budget question open. The 60 km update acknowledged the commute and its relevance to running costs. With no recommendation or listing reference established, the explanation and luggage turns asked which vehicle the customer meant. The test-drive turn offered the contact form without promising a booking. In the continuation, an explicit LKR 10 million budget produced the verified Aqua shortlist, the luggage question received a direct statement that the Aqua's boot capacity is unverified, and the contact link prefilled a reviewable Aqua inquiry. There was no duplicate card for the luggage response.

## Verification

The new [planning holdout](../tests/fixtures/assistant-planning-holdout.php) checks complete conversation progression in English, Sinhala, Singlish and mixed language. It fails on early inventory, missing budget clarification, irrelevant general luggage guidance, incorrect listing references or missing handover context. The existing 100 needs conversations now require an explicit recommendation request and score an ordinary daily-distance update as text-only. The eight distinct extraction holdouts remain separate.

The replay passed through Chromium, Vite, scripted PHP and isolated MySQL. The contact form showed the Aqua draft and the browser recorded zero lead requests. The 4/4 planning holdouts, 100/100 needs conversations and 8/8 extraction holdouts passed with zero provider attempts. Retesting passed 240/240 quality cases, the original four holdout cases, 144 monetary and 168 inventory checks, the 90 scripted multilingual cases, 25 budget-protection cases, Day 8, Day 9 browser and inventory freshness, request accounting, TypeScript and the Vite build. The existing large-chunk warning remains.

No new live Gemini requests were made. Gemini credentials and confirmed Free tier headroom were unavailable in this execution session. Browser and simulated provider observations are separate from historical live activity. Fluent-speaker naturalness and live semantic quality remain unverified. Public deployment stays disabled.

## Restart and verify

With isolated MySQL already running, start a separate offline PHP terminal from the repository root:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8189
```

In a second terminal:

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8189'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5177 --strictPort --bypass-lock
```

From the repository root:

```powershell
node tests/run-assistant-tools.cjs --needs --browser
node tests/run-assistant-tools.cjs --day9 --browser
node tests/run-assistant-tools.cjs --quality
node tests/run-assistant-tools.cjs --quality-holdout
node tests/run-assistant-tools.cjs --budget-protection
node tests/assistant-http.cjs --budget
npm.cmd --prefix 'front end' run build
curl.exe -s -I http://127.0.0.1:5177/backend/api/assistant.php
```

The HEAD request intentionally returns 405 and includes the local PHP source fingerprint.
