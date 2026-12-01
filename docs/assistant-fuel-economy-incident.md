# Fuel-economy incident 465bd60c33aa148be291bbb833619de8

## Original request

The exact request logged at 4:34:27 p.m. Sri Lanka time on December 1, 2026 used Gemini `gemini-3.5-flash-lite` with PHP fingerprint `38a4c4cba288678e5f9f60d904c9628e1453c279810f44f993380e41d8ea24f6`.

| Signal | Evidence |
| --- | --- |
| Upstream result | HTTP 200, finish reason `MAX_TOKENS` |
| Parsing and validation | The response envelope decoded. PHP rejected the finish reason at `discovery_envelope/truncated_at_token_limit` before parsing a usable semantic action, function-call arguments or final JSON. |
| Backend result | `invalid_provider_response`, which maps to HTTP 502. The original browser response headers were not retained. |
| Action, tools and arguments | No accepted action. Zero inventory tools executed and no effective arguments. The one tool-enabled request carried declarations. The model’s incomplete output was not logged. |
| Context | The customer referred to the previously discussed vehicle. The incident log did not retain session state or the selected listing, so the historical selection cannot be identified. Nearby successful listing and fuel-preference turns cannot be tied to the incident’s session from these logs. |
| Provider usage | One request, 2,730 input, 16 output and 380 thinking tokens, 3,126 total. Zero rate-limit responses. |
| Latency | 2,709 ms provider, 2,742 ms total PHP turn. |

The immediate cause was discovery truncation. The application also lacked a reliable answer path for a contextual distance-per-litre question when measured fuel economy was unavailable. The existing fuel-preference and odometer handlers deal with different concepts. PHP still rejects genuinely truncated provider responses. Token, thinking, tool and request limits were left as configured.

## Correction

A shared vehicle-information flow categorizes direct contextual questions by attribute and uses the authorized selected listing or sole listing. PHP refreshes that listing through the existing read-only details tool and applies saved filters, budget and exclusions. An ambiguous or ineligible reference prompts clarification. The flow preserves the accepted trip distance and fuel preferences without interpreting them as vehicle facts.

An allowlisted category selects localized limitation text and a practical next step for fuel economy, battery health, boot and seating capacity, maintenance costs, service and accident history, safety equipment, resale value, tank capacity and warranty. These attributes are absent from the verified public inventory. Verified price, odometer mileage and other supported fields continue through the existing verified renderer. The model can route unfamiliar phrasing through one optional attribute enum on the existing action-and-language contract. PHP determines which listing can be used. The provider supplies no facts or vehicle IDs on that path.

## Replayed response

The HTTP replay asked the exact question after selecting the synthetic Toyota Aqua in the same session. It returned HTTP 200 in Singlish, with no repeated card, no km/L figure and zero Gemini requests or tokens.

> Toyota Aqua eke actual fuel economy eka (km/L) listing eken confirm karanna ba. Oya yana parawal wage route ekaka mana balapu fuel use eka compare karanna.

The 17 SQL-backed information cases include all six supplied variations, the original question and each other attribute category. Two additional tests cover ambiguous references and a selection outside the current budget. A mocked native Gemini action exercises unfamiliar wording and returns the same grounded response in one simulated request. The view’s missing attributes remain unknown.

## Live verification status

The read-only planner showed 292 Flash-Lite requests and 292 global requests remaining after reserves, plus ten available rolling-minute slots. This verification shell had no Gemini key and the Google project’s Free-tier request and token headroom was unconfirmed. No new live Gemini requests were sent. A replay on an authorized, quota-confirmed Flash-Lite backend should retain the normal local route for recognized questions. Provider behavior for questions sent to Gemini remains unverified by this run.

The updated PHP fingerprint matched the running loopback endpoint. Changed runtime files are `AssistantVehicleInformation.php`, `AssistantConversation.php`, `AssistantSemanticDecision.php` and `AssistantTurn.php` under `backend/assistant`. Regression coverage changed in `tests/assistant-advisor.php`, `tests/assistant-http.cjs` and `tests/assistant-frontend.cjs`.
