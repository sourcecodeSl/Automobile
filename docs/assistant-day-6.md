# Day 6 public website assistant

The public landing page and tax calculator share an in-memory chat widget. The assistant stays closed until opened. Conversations and drafts survive navigation between these pages, and the widget is absent from the admin area. The interface follows the site's blue, slate and Poppins design, with a floating desktop panel and a full-screen compact layout.

## Premium interface refinement

The current design uses a navy header, blue customer bubbles, cool neutral assistant surfaces, and white inventory cards. The desktop panel is up to 440 pixels wide and 700 pixels tall, with a shorter welcome state. Mobile uses the visual viewport and safe-area spacing. The site has no active public theme switcher, so the widget follows the existing light design.

Four welcome tiles cover browse, budget, comparison and hybrids. Sinhala and Singlish examples sit under **More examples**. The composer grows to four lines, keeps keyboard instructions accessible, and shows the count from 850 characters. Request states use a three-dot indicator and safe inline error messages. Compact vehicle cards use a 4:3 image area, exact prices, spec icons, an availability label, and an internal **View Vehicle** action.

The synthetic Toyota Aqua previously borrowed a local media image that did not match the vehicle. Both mock fixtures now show **Image unavailable** because neither has a verified photo. Production cards continue to use the validated image URLs supplied by PHP and fall back to the same neutral placeholder if loading fails. The small mock badge remains visible while the transcript scrolls and is excluded from production.

Updated captures are in `.local-dev/assistant-desktop-welcome.png`, `.local-dev/assistant-desktop-vehicle.png`, `.local-dev/assistant-mobile-welcome.png`, `.local-dev/assistant-mobile-vehicle.png`, `.local-dev/assistant-loading.png` and `.local-dev/assistant-error.png`. The browser suite covers the new layout, multiline composer, character limit and image fallback in addition to the original chat behavior. Mobile checks use Chromium emulation. A physical device and assistive technology were outside this pass.

The final spacing pass uses compact inline specifications and a consistent 44-pixel **View Vehicle** action. A card tries its approved cover and gallery images before showing the neutral placeholder. Replies with more than four vehicles show the first three, then reveal up to three at a time and move keyboard focus to the first newly shown listing. Smaller sets remain fully visible for comparison. Type `/many` in mock mode to try this with five synthetic vehicles. The multi-vehicle capture is `.local-dev/assistant-desktop-comparison.png`.

## Run locally with synthetic chat

Keep the isolated local MySQL instance running. From the repository root, start the local PHP service in one PowerShell terminal. The `offline` provider value leaves Gemini unavailable while enabling the read-only assistant image endpoint.

```powershell
$env:AI_ASSISTANT_ENABLED = '1'
$env:AI_PROVIDER = 'offline'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1
```

From the repository root in another PowerShell terminal, start Vite and open `http://127.0.0.1:5175/`.

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:VITE_ASSISTANT_MOCK = '1'
npm.cmd run dev -- --host 127.0.0.1 --port 5175 --strictPort
```

The banner marks mock conversations and the fixture inventory. The chat frontend does not send PHP assistant requests in this mode. The existing public website still uses its normal local listing and media endpoints. A cold local environment without PHP can show chat replies with image fallbacks, while normal website inventory requires the local API.

Use the welcome and follow-up suggestions or type a scenario:

| Input | Expected mock behavior |
|---|---|
| Show available vehicles | Two cards, including a card with omitted specifications and a missing image |
| What Toyota cars are available? | One card with exact price and mileage |
| Compare two vehicles or `/compare` | Grounded comparison reply and stacked cards |
| දැනට තියෙන වාහන මොනවාද? | Sinhala reply |
| Automatic car ekak thiyenawada? | Singlish reply |
| available car එකක් තියෙනවද? | Mixed reply |
| `/clarify`, `/empty`, `/unsupported`, `/private` | Clarification, empty result, unsupported reply, or refusal |
| `/slow`, `/timeout`, `/network`, `/unavailable`, `/malformed` | Pending, timeout, network failure, unavailable service, or invalid reply |
| `/rate` | A rate limit with a countdown and manual retry |
| `/expired` | Session reset notice and a fresh transcript |

## Components and contracts

- `front end/src/components/assistant/AssistantChat.tsx` owns the open state, draft, transcript, pending operation, safe errors and rate-limit wait. It uses Unicode code-point counts, Enter and Shift+Enter handling, and IME composition guards. Minimize and close retain the in-memory conversation. The widget aborts pending work on unmount and never resubmits on reopen. A new conversation clears the visible history only after the adapter confirms the reset.
- `VehicleCard.tsx` renders validated available vehicles. It formats LKR as a decimal string, omits missing fields, and uses an image fallback when needed. The card constructs its details link from the public numerical ID. `Landing.tsx` resolves it through the existing public listing endpoint and opens the existing details overlay only for a currently available match. The mock-only preview resolves synthetic IDs locally. The API sends no structured comparison discriminator, so comparison replies keep the server's grounded text and accompanying cards.
- `api.ts` adapts same-origin `POST /backend/api/assistant.php` with session cookies, validates reviewed fields with Zod, limits media URLs to the approved assistant image endpoint, and handles safe server errors and Retry-After. It sends only `{ message }` for chat and `{ action: 'reset' }` for reset. React renders messages as text. The frontend keeps conversation text in memory and leaves session identifiers in the server-managed HttpOnly cookie. The frontend has no provider key.
- `backend/api/assistant.php` accepts the optional JSON reset operation, clears only assistant context for the current session, and responds with HTTP 204. It preserves the existing per-session request counter and local access checks. Reset does not construct or call a provider. The normal chat JSON response is unchanged. The optional `X-Assistant-Session-Reset: expired` header lets the UI distinguish an expired prior conversation.
- `mock.ts` uses the same reply validation and client interface with synthetic data. The dynamic import requires both Vite development mode and the explicit mock flag, so a production build excludes mock fixtures even if the flag is set.
- `App.tsx` mounts the widget beside the routes to preserve state through public navigation. `chat.css` handles safe-area insets, compact screen and keyboard sizing, focus styles and reduced motion. The compact dialog keeps keyboard focus within its controls. Desktop leaves the public page reachable. Both support Escape and return focus to the launcher.

## Verified checks

```powershell
node tests/assistant-frontend.cjs http://127.0.0.1:5175
node tests/assistant-http.cjs --conversation --gemini
node tests/run-assistant-tools.cjs --conversation
node .local-dev/smoke.cjs http://127.0.0.1:5175
git diff --check
```

The Chromium suite covers launcher and focus behavior, reset and navigation, all four language presentations, IME submission guards, recommendations and comparisons, safe URLs and text, malformed replies, loading, rate limits and retry, and responsive geometry at 320, 375, 390, 768, 1024 and 1440 pixels plus mobile landscape. It blocks the assistant POST and Gemini URLs at the browser level and fails if either is attempted in mock mode. Set `ASSISTANT_TEST_CHROME` if a Chromium executable is installed elsewhere.

The PHP suites exercise session isolation and expiry, reset without rate-limit bypass, Unicode, inventory filtering, restricted MySQL access and mocked Gemini responses. The public smoke covers listing, image and public API loading. The admin login route was checked in Chromium. Full authenticated administration workflows and physical mobile keyboards were outside these checks.

The Chromium suite, assistant HTTP and MySQL regressions, website smoke, production build and Git diff check passed. The production bundle was built with the mock flag set and contained no mock markers or fixtures. Screenshots are stored as `.local-dev/assistant-desktop.png` and `.local-dev/assistant-mobile.png`. The ledger and Day 5 artifacts matched their pre-test hashes. Day 6 sent zero live Gemini requests.

## Day 7 integration

After authorization, stop the offline PHP instance and use the existing launcher from the private terminal holding the configured key.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite
```

In the separate frontend terminal, from `front end`, restart Vite with mock mode unset.

```powershell
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
$env:AUTOMOBILE_LOCAL_API = '1'
npm.cmd run dev -- --host 127.0.0.1 --port 5175 --strictPort
```

Verify the remaining quota before sending any chat message. This uses the unchanged local synthetic-only provider protections. Public deployment requires an approved server-side deployment configuration because the current chat API enforces local-only access. Day 5 live evaluation and its accuracy target remain separate.
