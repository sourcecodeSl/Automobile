# D&N Automart personalized advisory

## Runtime investigation

Sanitized Flash-Lite logs and reservation timestamps show the following sequence, consistent with the supplied exchange. The transcript has no request IDs, so its correlation with individual log records is inferred.

| Turn | Observed provider pattern | Application gap |
| --- | --- | --- |
| Family and budget | Three requests, an inventory search, 5,216 input tokens | The budget was resolved. Family details were absent from accepted session state, and the renderer presented inventory matches. |
| Daily distance | Three requests, an inventory search, 5,158 input tokens | The prior budget was retained. Daily travel distance was absent from accepted session state and recommendation reasoning. |
| Petrol cost | Three requests, an inventory search, 5,051 input tokens | The response surface could present listings or a generic unsupported referral. It had no approved general guidance on fuel-use tradeoffs. |
| Why Aqua | One successful discovery request, 2,146 input tokens, then `provider_rate_limited` | The question went through the provider instead of resolving the existing shortlist. The application's minute guard stopped additional requests. |

The final correlated turn logged zero upstream rate-limit responses and zero failed transport requests. The journal shows ten reservations within the preceding rolling minute. The application maps `provider_rate_limited` to HTTP 503. Historical response headers were unavailable for independent confirmation. The evidence points to the local minute guard. The historical logs did not include a source fingerprint, so the precise release and whether every prior sales-advisor change was loaded cannot be established retrospectively. The new loopback-only response header verifies current PHP source identity without making a Gemini call.

## Advisory behavior

The session now keeps accepted family size separate from an explicit seating requirement, along with daily distance and approximation, fuel and maintenance preferences, luggage and comfort considerations, driving environment, existing validated filters, budget, selected language and recommendation IDs. Known passenger counts are not asked again. Recognized personal context is represented as typed fields when passed to the provider instead of being repeated verbatim in stored provider history. Session isolation and expiry are unchanged.

Customer needs, verified inventory facts, and general automotive guidance have separate sources. The assistant explains listing facts retrieved through existing MySQL tools. General guidance is selected from approved fuel, family and used-vehicle advice. Gemini may propose an approved topic in its structured decision. PHP validates that decision and renders only the approved guidance. Model proposals cannot set accepted budget bounds, invent a listing reference, or introduce unverified prose or claims. More complex compound queries still use the configured provider.

The reported synthetic sequence now shortlists the Aqua within the **inclusive** LKR 10 million ceiling, recalls a family of four and the approximately 60 km daily trip, and explains general fuel-use tradeoffs without a dealership referral. The final English question re-fetches the selected Aqua and explains the LKR 1,250,000 headroom, hybrid drivetrain, automatic transmission and verified 38,000 km. It acknowledges that actual fuel consumption, seating, luggage and maintenance costs remain unverified. The guidance and explanation are text-only. No model or price is embedded in the advisory logic.

## Evidence and limits

The earlier 240-case suite remains useful for money, inventory and routing. It did not require a long-lived needs profile and tested only a small number of personalized explanations. The new suite crosses five household formulations and five commute formulations in each of four language groups for 100 independent sessions and 400 turns. It scores profile extraction, eligibility, context, relevance, language and presentation independently. Eight separate extraction holdout cases include mixed-language input and ambiguous distances. These tests measure supported behavior and are not a naturalness assessment by fluent speakers.

The browser replay exercises Chromium, the real Vite adapter, PHP and the restricted demo database, and compares the response's source fingerprint with the checkout. The fixture asserts zero external requests. The updated provider guidance schema was validated with a simulated provider. No new live Gemini requests were made because this execution session did not have the existing key or independently confirmed project Free tier headroom. New live token consumption, broad semantic generalization and fluent-speaker naturalness remain unverified. Production remains closed.

The new suite passed **100/100** (25 per language), with **8/8** extraction holdouts and zero provider attempts. The latest observed average PHP turn time was about 1.3 ms in the isolated fixture. The full browser replay passed with the exact customer messages, and the current running loopback PHP endpoint returned the same source fingerprint as the checkout. The existing 240-case and four-case holdout suites, 144 monetary and 168 inventory checks, 90 scripted cases, 25 budget-protection cases, Day 8, Day 9, Chromium regression, HTTP privacy and provider simulation, request accounting, TypeScript and Vite build passed. This is scripted and offline evidence. The unchanged Vite large-chunk warning still appears.

## Restart and test

Keep the isolated MySQL instance running. To preview alongside an existing server, run from the repository root:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8189
```

In a separate terminal from the repository root:

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8189'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5177 --strictPort --bypass-lock
```

```powershell
node tests/run-assistant-tools.cjs --needs --browser
node tests/run-assistant-tools.cjs --quality
node tests/run-assistant-tools.cjs --quality-holdout
node tests/run-assistant-tools.cjs --conversation
node tests/run-assistant-tools.cjs --budget-protection
node tests/run-assistant-tools.cjs --day8
node tests/run-assistant-tools.cjs --day9 --browser
node tests/assistant-http.cjs --budget
node tests/assistant-http.cjs --gemini
& ./.local-dev/php/php.exe -n tests/assistant-gemini-budget.php
npm.cmd --prefix 'front end' run build
```
