# Fuel preference routing and failure diagnosis

## Evidence

The running loopback PHP fingerprint matched the preceding approximate-budget checkout before changes. The exact Singlish request did not have the affirmative saving words required by the old fuel extraction rule and therefore had no matching local fuel-guidance route. The sanitized Flash-Lite diagnostic matching the reported failure recorded four discovery requests, four journal reservations, 9,049 input tokens, 84 output tokens, 226 thinking tokens and 7,588 ms elapsed. PHP recorded `tool_limit`, which maps to HTTP 502. There were zero upstream rate-limit responses and zero failed transport requests. The log indicates an orchestration limit before a structured final reply. The historical record does not identify each attempted tool or the exact cap branch. The transcript supplied no request ID or response headers, so the correlation is inferred.

The earlier approximate-budget failure was a separate diagnosed `invalid_provider_response` from truncated discovery. That local budget fix remains active. This session did not make a new authentication request. The historical discovery replies show that the configured key authenticated for those requests, and the current execution shell had no key available for a test. Provider Free tier quota was unconfirmed.

## Behavior

`AssistantFuelIntent.php` composes signals about fuel, expense, reduced consumption and travel per unit, including English, Sinhala and Singlish variants. It separates measured-consumption questions from preferences and unresolved fuel-cost questions. `AssistantNeeds.php` records a confirmed preference in the existing session profile. It stays soft and retains the budget, fuel, transmission and other accepted hard filters.

`AssistantConversation.php` gives approved general guidance and re-fetches a single contextual listing if there is an authorized reference. The reply can cite its exact price and verified fuel type, distinguish those facts from actual fuel consumption, and retain the accepted travel context. It avoids repeating the unchanged card. If there is no price ceiling on a shopping request, it asks for a budget.

Unresolved compound questions remain eligible for Gemini. `GeminiProvider.php` can now request confirmation of one of two approved soft preferences. PHP validates the enum and only stores the preference after the customer confirms. The discovery prompt instructs the model to avoid unnecessary and repeated tool calls. The configured tools, limits and request reserve are unchanged. A scoped provider failure on a general fuel-cost question restores accepted state, acknowledges the incomplete comparison, provides reviewed general guidance and asks which type of help the customer wants. It does not fabricate consumption or labels. `backend/api/assistant.php` keeps the recovered failure visible in diagnostics. Future tool-limit diagnostics distinguish the exhausted round and call limits.

## Replay and verification

The exact request now gives practical Singlish guidance about comparing real fuel use on similar routes, the relevance of stop-and-go driving, and used-hybrid battery condition. With the verified Aqua already selected, it cites the listing and says actual fuel use is unverified. The response adds no hybrid-only filter, does not widen the budget and shows no duplicate card.

The multilingual tests check stored preference, language continuity, accepted hard constraints, contextual listing facts and text-only presentation independently. They also cover a simulated exhausted provider on an unresolved question, measured consumption classification and rejection of a model attempt to introduce a hard constraint as a preference. The HTTP test runs the exact wording with no Gemini key and checks zero requests and tokens.

The isolated browser and simulated provider results are not evidence of new live model quality. No new live calls were made. Complex paraphrases may still require the configured model, and actual fuel consumption and fluent-speaker naturalness remain unverified. Public deployment remains disabled.
