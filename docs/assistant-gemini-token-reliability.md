# Gemini token and recovery verification

## Incident and configuration audit

Request `465bd60c33aa148be291bbb833619de8` used Gemini 3.5 Flash-Lite. Its one discovery request returned HTTP 200 and `MAX_TOKENS`, then PHP rejected it before accepting a semantic action or running an inventory tool. The provider reported 2,730 input, 380 thinking and 16 output tokens. The provider took 2,709 ms, with 2,742 ms elapsed in PHP.

The incident implementation sent `LOW` thinking for both models and used the configured 400-token default for both discovery and finalization. On that default, 380 thinking tokens would leave approximately 20 tokens of nominal headroom for the function result. The request log does not retain the serialized payload or prove whether the private process had an environment override. The provider explicitly reported the output limit, while 2,730 input tokens were usage metadata. Per-field historical token attribution and the provider's internal reasoning allocation are unavailable. Google documents that elevated thinking can exhaust the output allowance and identifies the supported levels by model. [Gemini thinking configuration](https://ai.google.dev/gemini-api/docs/thinking) · [GenerateContent API reference](https://ai.google.dev/api/generate-content)

The current synthetic wire capture measured the base system prompt at 2,968 bytes, discovery prompt at 3,170 bytes and finalization prompt at 3,456 bytes. The initial request contains nine inventory declarations and one semantic declaration, totaling 6,289 serialized bytes in the fixture. The final schema measured 908 bytes with three available result IDs. These are byte measurements. New production input-token usage has not been measured.

## Current settings

| Model | Thinking | Discovery output cap | Finalization output cap |
| --- | --- | ---: | ---: |
| Gemini 3.5 Flash-Lite | `MINIMAL` | 384 | 256 |
| Gemini 3.8 Flash | `LOW` | 512 | 384 |

The default configured ceiling is 640. An explicit smaller value clips stage caps and any retry. Finalization uses a smaller allowance because it selects typed values and result IDs. The action-and-language contract, function signature replay, and strict inventory evidence checks remain in place. No provider output is rendered as unverified factual prose. The request sends at most three recent outcome summaries and retains accepted structured needs, listing IDs, selected vehicle and pending budget information. Stage-specific prompts omit repetitive guidance already present in the base prompt.

The adapter rejects partial function calls and partial JSON on `MAX_TOKENS`. It may make one corrective attempt across the entire turn with up to twice the initial stage cap and a hard maximum of 640. It needs at least three seconds on the same deadline, an available slot under the existing per-turn request bound, and an atomic reservation under the model and global ledgers. A denied reservation sends no request. The retry reuses the complete original stage input and keeps the configured thinking level. Authentication failures, upstream quota responses, and arbitrary malformed responses do not trigger this retry. Existing localized recovery and grounded local routes remain available.

## Holdout results

The English approximate amount was parsed correctly. The prior recommendation path appended a future route-discovery question to a standalone budget answer. The Singlish reduction also computed the correct amount but omitted its revised ceiling from the answer. Standalone budget replies now acknowledge the budget and omit unrelated questions on a successful shortlist. Relative changes explicitly state the revised ceiling. Existing exact eligibility and strict boundaries still apply, and an empty result can still ask about flexibility.

The unchanged holdout improved from 13/16 to 15/16. English, Sinhala and Singlish passed all their turns. The mixed-language browsing turn still reached the provider and remains a live test case.

## Verification

- The 13-turn Chromium, React, PHP and synthetic MySQL replay returned HTTP 200 on all turns. Four were local and nine used the scripted adapter. Loopback response time averaged 71 ms with a 56–88 ms range.
- Wire tests covered complete-only corrective retry, two charged attempts, preservation of the original input, and atomic denial when the minute allowance is spent. No real provider was contacted for these tests.
- Established quality, holdout, advisor, conversation, needs, budget protection, offline acceptance, Day 9 SQL, HTTP and request-accounting tests passed.
- The matched running loopback PHP fingerprint is `1341f7b5bcd37f267064b812446877be18e899a2b13007dbc41100ccaeee8eb7`.

The verification shell reported no API key and provider Free-tier quota was unconfirmed. The application planner showed 292 usable Flash-Lite and global requests for the Pacific day, with ten rolling-minute slots. No live calls or tokens were consumed. Live output completeness, semantic accuracy, naturalness, tool behavior and token savings remain unmeasured. Public deployment remains disabled. [Project quota verification](https://ai.google.dev/gemini-api/docs/rate-limits)

Modified runtime files are `backend/assistant/GeminiProvider.php`, `config.php`, `AssistantConversation.php` and `AssistantAdvice.php`, plus the startup diagnostics in `scripts/local-php.ps1`. The offline wire audit and recovery cases are in `tests/assistant-gemini.php`.
