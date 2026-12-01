# D&N Automart sales advisor verification

## Observed runtime and root cause

The active PHP instance wrote to the Flash-Lite runtime diagnostics. The relevant sequence contains three zero-request local turns followed by two three-request turns, both selecting `search_vehicles` with no requested fact attributes. The request journal records the corresponding six Flash-Lite reservations. The pasted exchange does not include request IDs, so exact per-message correlation is inferred from the order, timing and tool pattern. In the two provider turns, diagnostics recorded 5,113 and 5,278 input tokens, 56 and 71 output tokens, 0 and 92 thinking tokens, and 4,577 and 4,325 ms elapsed respectively.

The recognized greeting, budget query and mileage follow-up already have local handlers. The narrow deterministic search grammar did not match the office-and-family question. When Gemini selected inventory search, the PHP renderer produced a generic inventory reply from the validated results. Free-form provider prose was intentionally unavailable as a source of vehicle facts.

## Changes

- `AssistantAdvice.php` and `AssistantConversation.php` recognize bounded lifestyle requests, keep accepted monetary and vehicle constraints, and present a shortlist with grounded reasons. Unrecognized or compound requests still go through the configured provider. Explicit lifestyle recommendations returned as provider search results receive fact-based copy and a clarification.
- `AssistantReply.php` renders a focused specification as a localized sentence. It uses the current listing's exact price, mileage, engine capacity, fuel type, transmission, or manufacturing year. Approved data remains the source of facts.
- `AssistantChat.tsx` and `api.ts` respect a presentation flag while retaining internal vehicle references and the last selected listing. A focused follow-up about an already displayed unchanged vehicle remains text-only. A new recommendation, comparison, explicit details request or newly observed price can still show a card. Suggestions offer comparison or verified engine capacity where applicable and stay out of text-only answers and active clarifications.
- `assistant-http.cjs` replays the reported conversation and additional English, Sinhala and mixed-language sessions. `assistant-frontend.cjs` checks that the browser omits the repeated card after a focused question.

## Synthetic transcript outcome

The original search retains a strict budget below LKR 10,000,000. The mileage follow-up replies `Me Toyota Aqua eke mileage eka 38,000 km.` The lifestyle reply lists verified hybrid fuel type, automatic transmission, 38,000 km and LKR 1,250,000.00 below the stated ceiling. It asks about passenger count and luggage because fit cannot be verified from inventory. A repeated recommendation asks for the missing information in different wording and leaves out the unchanged card. No specific Toyota, price or mileage is built into the implementation.

The exact sequence now displays two card-bearing turns, initial search and first recommendation, in place of four in the reported exchange. The supported recommendation pattern runs through PHP and restricted MySQL without Gemini. No new live requests were sent. The existing server showed Flash-Lite activity, but this execution session had neither the key nor independent confirmation of the provider's Free tier headroom. The runtime ledger and existing live results were kept separate from the new offline evidence.

## Regression and limits

The offline quality run scored 240/240, with 144/144 direct monetary normalization checks and 168/168 verified inventory checks. The independent holdout, 25-case MySQL budget audit, 90 scripted multilingual cases, Day 8 and Day 9 suites, request-accounting regression, and TypeScript production build also passed. Recommendation relevance was checked against the stated needs, exact fixture facts and missing suitability evidence. Fluent-speaker naturalness and newly measured live routing, model accuracy and token use remain to be evaluated.

The lifestyle rules deliberately cover bounded phrasing. Other combinations still rely on the configured provider. Seating, luggage space, real-world fuel use, maintenance cost and safety remain unverified in public inventory. The assistant cannot certify suitability from the shortlist alone. Public deployment stays disabled.
