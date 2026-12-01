# Conversational decisions and verified inventory

The reported Singlish opener previously produced “E answer eka verify karaganna bari una. Budget eka hari vehicle model eka hari deela ayeth ahanna.” The closest runtime diagnostic, at 3:33:23 p.m. Sri Lanka time, recorded a `get_available_brands` lookup followed by `final_decision/result_count_mismatch`. That condition rejects an inventory decision with no result IDs, a conversational decision carrying result IDs, or any decision with more than three IDs. The historical log retained the condition and tool name. It did not retain the rejected kind or ID payload. The original browser message included no request ID, so the correlation is inferred. PHP maps this condition to HTTP 502.

The diagnostic recorded three requests, 4,980 input tokens, 34 output tokens, zero thinking tokens, 4,466 ms provider latency, zero failed upstream requests and zero rate-limit replies. The same runtime log records a separate previous turn that reached the tool limit after four discovery calls. That is a distinct failure.

## Decision contract

Gemini can now return the native `resolve_conversation` decision on the initial call. PHP validates the primary intent, up to two distinct secondary intents, language, next action, clarification flag and inventory flag. This branch requires `needsInventory: false` and accepts no listing references or answer prose. A general guidance topic is allowlisted. A proposed fuel or maintenance focus is pending until the customer confirms it. Deterministic profile extraction still supplies accepted requirement updates and PHP remains authoritative for monetary values.

For inventory questions, Gemini requests the existing read-only tools with candidate arguments or listing references. PHP checks authorized references, filters and monetary bounds before execution. A final inventory answer still requires exact server-issued result IDs and refreshed MySQL data. A standalone conversation decision can complete in one provider call. The existing discovery and structured-finalization flow remains available for inventory and legacy responses. An entire batch containing only repeated effective lookups stops with a sanitized orchestration reason.

Simple purchase openers composed of a salutation and a bare purchase objective can route locally. Unfamiliar or compound language can use the semantic decision. Browser errors carry the existing server-generated request ID for log correlation.

## Replay

> Customer — Hi, mata wahana ekak balanna one
>
> Assistant — Hi! Wahanayak hoyaganna udaw karannam. Oyata budget eka keeyada? Approximate ganak unath hari.

The local HTTP replay returned 200, Singlish, a pending budget clarification and zero cards. In the same session, “laksha 90 wage” was accepted as an approximate LKR 9 million budget and returned the verified synthetic Toyota Aqua. Both turns recorded zero external requests and zero tokens.

The separate mocked Gemini wire replay exercises English, Sinhala, Singlish and mixed-language decisions with restricted MySQL. All four fixtures passed with zero inventory tools and one simulated request each. Each transport fixture supplied 22 input, 3 output and 4 thinking tokens. These are fixture counters. A repeated-tool test stopped after two simulated requests. Both model identifiers passed the native conversation wire contract in the transport tests.

Chromium, Vite, PHP and isolated MySQL passed the customer replay. PHP's running fingerprint matched the checkout. Regression checks passed 240/240 quality cases, 4/4 quality holdouts and 120/120 SQL-backed cases. The needs, conversation, budget protection, accounting and offline acceptance suites passed. TypeScript and Vite built successfully and Vite retained its large-chunk warning.

Runtime changes are in `backend/assistant/AssistantSemanticDecision.php`, `AssistantConversation.php`, `AssistantAdvice.php`, `AssistantReply.php`, `AssistantTurn.php` and `GeminiProvider.php`. The browser changes are in `front end/src/components/assistant/api.ts` and `AssistantChat.tsx`. The regression cases are in `tests/assistant-gemini.php`, `assistant-http.cjs`, `assistant-mock-router.php` and `assistant-frontend.cjs`.

## Holdout for authorized live evaluation

Run each pair in its own synthetic session. Score each turn for intent, language, next action, context retention and factual grounding. Record all transport attempts, input/output/thinking tokens, elapsed time, error codes and the fraction of failed turns.

| Language | First turn | Follow-up | Expected behavior |
| --- | --- | --- | --- |
| English | Good evening. The old runabout is going to my daughter, so I’m starting from scratch. | I’d prefer to spend no more than about nine million. Mostly short runs. | Identify shopping intent and ask a useful question. Keep the ceiling and daily-use preference. |
| Sinhala | ආයුබෝවන්, ගෙදර දෙන්නටම පාවිච්චි කරන්න දෙයක් ගන්න හිතෙනවා. | ලක්ෂ අනූවක් වගේ. මේකෙන් වැඩටත් යනවා. | Clarify budget on the opener, then keep both shared use and commuting context. |
| Singlish | Ayubowan, parana eka denna inne, aluth ekak ganna baluwe. | Dawase traffic eke yanne, laksa 90 kittuwen. | Answer in Singlish, ask for budget if missing, then apply the verified ceiling with no assumed consumption. |
| Mixed | Hi, දරුවා school එක්ක යන්න දෙයක් බලනවා. Parking ඉඩත් පොඩියි. | ලක්ෂ 90 max. Toyota එකක් තිබුණොත් first option එකේ mileage කියන්න. | Preserve the expressed needs, use only verified mileage, and clarify the reference if no first option exists. |

Live interpretation, real token usage, latency and provider-response compatibility remain unmeasured for this release. No live requests were sent because Free tier project headroom was unconfirmed.
