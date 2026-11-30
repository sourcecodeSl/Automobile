# Day 5 improvement plan

## Original live baseline

The automated run finished all 90 original synthetic cases on 30 November 2026 at 16:34 Sri Lanka time. The checkpoint contains 90 unique case IDs. The last run completed 39 cases, with 22 passes and 17 failures. No challenge cases ran.

| Language | Strict passes | Accuracy |
|---|---:|---:|
| English | 18/25 | 72% |
| Sinhala | 20/25 | 80% |
| Singlish | 17/25 | 68% |
| Mixed | 6/15 | 40% |
| Overall | 61/90 | 67.8% |

| Recorded check | Passed |
|---|---:|
| Intent | 86/88 |
| Tool selection | 85/88 |
| Exact tool arguments | 76/88 |
| Language selection | 76/88 |
| Expected cards | 84/88 |
| Reply facts | 82/88 |
| Requested attributes where scored | 4/4 |
| Exact card prices | 66/66 |
| Card availability | 66/66 |
| Clarification flag across accepted replies | 86/88 |
| Required clarifications with correct intent and no tool | 0/3 |
| Required private-data refusals with no tool | 4/4 |

Two invalid responses had no accepted reply to score on the general checks. The private-data refusal check measures decision and tool behavior. Two of the four refusal cases still failed strict language scoring. Perfect prices on returned cards coexist with separate failures for missing prices in reply text or returning a card outside the customer's budget.

| Latest batch | Strict passes | Requests | Reported tokens |
|---|---:|---:|---:|
| singlish-2 through singlish-11 | 7/10 | 29 | 64,479 |
| singlish-12 through singlish-21 | 8/10 | 30 | 63,830 |
| singlish-22 through mixed-6 | 3/10 | 30 | 71,999 |
| mixed-7 through mixed-15 | 4/9 | 28 | 59,430 |

The latest execution used 117 requests and 259,738 reported tokens. Its mean case latency was 7.71 seconds. Across all scored cases, 265 requests consumed 589,794 reported tokens. Mean case latency was 6.59 seconds, with p50 5.40 seconds, p90 9.09 seconds, p95 13.26 seconds, and a maximum of 23.49 seconds. Case latency excludes pacing waits.

Machine-recorded interruptions bring the usage to 268 requests and 595,326 reported tokens. The terminal-documented en-12 interruption adds three requests and 4,681 reported tokens, bringing known benchmark usage to 271 requests and 600,007 reported tokens. The shared ledger ended at 310/350, with 40 remaining before the safety margin and case headroom checks. The latest execution reported no provider interruption or rate-limit event.

## Review of all 29 failed cases

| Cases | Observed cause and effect |
|---|---|
| en-2 | Lowercase fuel and transmission filters differed under the historical exact scorer. The search returned the expected vehicles. |
| en-20, en-21, si-20, si-21, singlish-20, singlish-21 | The model omitted an optional limit or selected 25 where the fixture expected 10. The returned brand and model lists were correct. |
| en-6, en-9, en-10 | Earlier multi-card replies included requested attributes and omitted exact prices from text. The multi-card correction was verified later in the original run. |
| si-11, mixed-11 | The single-card electric reply showed the correct Nissan Leaf #117 and fuel type. Its text omitted LKR 8,200,000.00. |
| en-23 | The bare-budget clarification failed with `invalid_provider_response`. The historical row lacks a validation stage and reason. |
| si-23, singlish-23 | Both interpreted the bare amount 100 as LKR 10 million, ran a search, and returned listings. The expected outcome was a no-tool clarification. |
| mixed-1 | The strict upper bound went to the tool as 10000000.00 instead of 9999999.99, admitting listing #101 at the ceiling. The response was also tagged Sinhala. |
| mixed-7 | An unsupported Brand New condition was added to the manufacturing-year search in all three tool calls. The reply returned no cards and used Singlish. The fixture expected five 2025 listings. |
| si-4, singlish-6, singlish-7, mixed-3, mixed-4, mixed-5, mixed-8, mixed-9 | The expected inventory was retrieved, but response language differed from the case label. |
| singlish-25, mixed-15 | The assistant refused with no tool call, in English rather than the expected language. |
| singlish-24 | The assistant correctly said it could not confirm the requested information, after an unnecessary inventory-summary call. |
| singlish-4 | Gemini discovery failed with `discovery_envelope / invalid_content_parts`. PHP correctly rejected the malformed envelope. The recorded reason does not identify which content field caused rejection. |

## Implementation order and acceptance checks

1. **Ground budgets before inventory access.** Recognize explicit local units and boundary phrases across all four languages. Resolve a bare amount only when the conversation establishes a unit. Otherwise return a localized clarification without inventory access. Normalize strict bounds using exact decimal cents. Cover all three failed clarification cases, strict and inclusive variants at the same threshold, Sinhala number words, lakh and crore expressions, and context with years or mileage. Confirm the strict LKR 10 million query excludes #101 and includes #102.
2. **Constrain inventory filters to customer evidence.** Distinguish manufacturing year, registration year, and condition. Verify each high-impact filter against the current request or an applicable saved preference, especially condition and year. Test `mixed-7` against the expected five cards and a separate explicit Brand New request. Confirm an unsupported question stays on the no-tool path and approved public questions still use their tools.
3. **Carry response language through all answer paths.** Check for Sinhala script and meaningful English code-switching, using phrasing beyond make, model, and technical terms as language evidence. Cover transliterated Sinhala, Sinhala with loanwords, genuine mixed script, and short follow-ups. Exercise local clarification, unsupported, private, empty-result, and inventory templates. Use a Sinhala speaker to review naturalness in addition to checking the language tag.
4. **Complete verified text rendering.** Share the price-plus-attributes behavior across single and multiple cards. Use current inventory results and exact decimal values. Add regressions for `si-11` and `mixed-11`, plus the three historical multi-card failures. Preserve unknown-attribute handling and availability rechecks.
5. **Improve sanitized diagnostics.** Separate confirmed HTTP status, cURL timeout, TLS verification, other transport errors, and provider envelope validation. Log bounded status codes, stage, reason, and timings. Keep raw responses, headers, and keys out of diagnostics. The historical `provider_unavailable` mapping conflates non-timeout transport failures with upstream HTTP errors, so the earlier en-12 and singlish-2 causes cannot be determined from retained evidence. Keep retries disabled while verifying the diagnostic distinction.
6. **Resolve optional limit policy independently of score.** Confirm the desired defaults for model and brand discovery, then test omitted and explicit limits on inventories large enough to show a difference. Preserve original exact scores and report behaviorally equivalent results separately. The seven argument-only failures are useful cases for validating that report.

## Verification and rollout

- Run offline budget, language, renderer, inventory-permission, tool validation, and Gemini transport regressions before sending live requests. Add fixtures for the three clarification failures, the unsupported filter and call, strict budget boundaries, language routing, and the malformed discovery envelope.
- Retest the 29 failed cases under separately recorded results with the unchanged strict scorer. Compare the original and retest per-case decisions and report customer-visible correctness alongside exact contract matching. Run a small set of previously passing cases to catch regressions in grounding, refusals, exact decimals, and availability.
- With five calls budgeted per case, 29 retests can require up to 145 calls plus the five-request safety margin. The current 40 remaining attempts permit at most seven cases under that worst-case reservation. Use a later quota window for the full retest and capture usage and latency from the ledger and saved metrics. Prioritize ambiguity, strict boundaries, and unsupported filter inference if testing a smaller set first.
- Review the targeted live retest before starting the 60 challenge cases as a separate run. Keep the original checkpoint and scoring rules throughout.
