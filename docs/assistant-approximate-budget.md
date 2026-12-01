# Approximate budget handling and failure verification

## Root cause

The running loopback PHP endpoint initially matched the preceding conversation-planning source fingerprint. An isolated reproduction of the reported wording, `laksha 90 wage budget ekak thiyenne`, produced a PHP budget range of LKR 8,550,000 to LKR 9,450,000 under the former ±5% rule. The whole-statement local matcher returned no route, so the request was eligible for Gemini instead of the validated local inventory path.

The latest matching Flash-Lite diagnostic, at 09:07:57 UTC on December 1, records one discovery request, 2,174 input tokens, 16 output tokens, 380 thinking tokens, and a `truncated_at_token_limit` validation failure. The application recorded `invalid_provider_response`, which maps to HTTP 502 and is consistent with the generic unavailable message. The provider recorded zero rate-limit responses. The transcript has no request ID or response headers, so the original message-to-log correlation is inferred. Session reply state is written only after successful handling. A failed discovery cannot commit a budget or clear the earlier clarification.

## Correction

The price parser distinguishes approximation from an inclusive or strict limit. It accepts common spoken markers and suffixes in English, Sinhala and Singlish. An approximate amount uses the stated figure as the first search ceiling. It introduces no minimum and never expands the customer’s budget. Explicit strict terms still exclude a listing at the exact boundary by one cent. Compound requests with unrecognized additional requirements remain outside the standalone local shortcut.

The example now responds `Hari, LKR 9,000,000.00 wage. Mulin e ganata wenakan thiyena wahana balamu.` The isolated fixture lists the Aqua at LKR 8,750,000.00. A pending budget question resolves while the assistant keeps accepted family, commute, fuel, language and eligible selection context. When no available listing fits, it asks about budget flexibility and leaves the ceiling in place.

PHP preserves distinct application and provider error codes. The browser uses localized, approved copy for invalid or truncated provider replies, timeouts, throttling and generic failures. The change preserves the provider output limit, quota, safety reserve and retry behavior.

## Files

- `LkrPrice.php`, `AssistantTurn.php`, and `AssistantLocalSearch.php` parse, classify and locally route recognized statements.
- `AssistantConversation.php` and `AssistantAdvice.php` resolve the budget question, maintain the profile and explain the safe ceiling.
- `AssistantReply.php`, `backend/api/assistant.php` and the frontend `api.ts` preserve localized failure categories.
- `assistant-day-5.php`, `assistant-needs.php`, `assistant-http.cjs` and `assistant-frontend.cjs` cover normalization, boundaries, context, provider modes and browser replay.

The new behavior was tested against synthetic inventory and simulated or unavailable providers. No new live Gemini requests were sent. The historical reservation journal and billing settings were preserved.

The exact statement passed through Chromium, React, PHP and isolated MySQL after a pending family-car budget question. All 12 multilingual approximate-budget cases passed. The Flash-Lite adapter checks passed with both normal and exhausted synthetic allowances, with zero transport calls and no journal writes. The keyless HTTP path also returned zero requests and tokens for the exact statement. The 100 needs conversations, planning and extraction holdouts, 240 quality scenarios, 25 budget-protection cases, 90 scripted multilingual cases, Day 8, Day 9 browser, privacy, request-accounting and production-build regressions passed. The existing Vite chunk warning remains. The running endpoint and checkout reported the same updated PHP source fingerprint.
