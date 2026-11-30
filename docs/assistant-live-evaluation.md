# Flash-Lite live evaluation report

## Requested facts in replies

The original Singlish mileage question executed `search_vehicles`. The result already contained verified mileage, but the search renderer printed only price and the final decision had no requested-attribute field. The detail renderer printed mileage, which explains the difference between the earlier search and detail replies. The earlier evidence does not establish that Gemini misunderstood the question.

The structured decision now carries an allowlisted `attributes` array. PHP validates the array and renders requested values from fresh tool results. Registration year and feature lists are unavailable in the current public inventory and appear as unknown when asked. The renderer does not infer them from manufacturing year or listing title. The original provider interface, availability views, and exact decimal price representation remain in use.

Synthetic local tracing records tool names, requested attribute keys, and generated arguments when safe. Free-form string arguments are redacted unless they match an approved returned field or a validated decimal or sort value. The disposable synthetic evaluator retains both generated and effective arguments in its ignored checkpoint. It sends no expected answers or expected arguments to Gemini.

## Targeted live results

All five requests below returned HTTP 200 and only the available Toyota Aqua #7. Each card contained exact price LKR 8,750,000.00 and 38,000 km. Reserved Honda Fit #8 was excluded.

| Attempt | Tool and verified reply | Language | Upstream requests | Tokens | Endpoint latency |
|---|---|---|---:|---:|---:|
| Singlish mileage | Search by Toyota and Aqua. Reply text included 38,000 km. | Singlish | 3 | 5,931 | 4.45 s |
| English manufacturing year | Search, availability, and details for #7. Reply text gave 2021. | English | 5 | 10,925 | 7.06 s |
| Sinhala price | Search by Toyota and Aqua. Reply text gave LKR 8,750,000.00. | Sinhala | 3 | 5,890 | 4.56 s |
| Mixed price and mileage, first attempt | Search by Toyota and Aqua. Both facts appeared. | Incorrectly Singlish | 3 | 5,966 | 5.03 s |
| Mixed price and mileage, retry | Same question and expected attributes. Both facts appeared. | Mixed | 3 | 5,923 | 4.51 s |

The failed quality case was “Aqua එකේ price එකයි mileage එකයි කියන්න.” Expected a mixed-language reply and the exact price and mileage. The actual reply included both facts and used the appropriate search, but its language was tagged `singlish`. The final prompt now distinguishes Sinhala script with English terms from Sinhala transliterated into Latin characters. One retest passed. This does not establish a general accuracy rate.

This smoke run used 17 upstream attempts and 34,635 reported tokens, comprising 33,858 input, 423 output and 354 thinking tokens. Mean and maximum endpoint latencies were 5.12 and 7.06 seconds. HTTP success and requested facts were 5/5. Language selection was 4/5 across attempts and 4/4 on the final attempt for each distinct question. No unauthorized tool calls, private data exposure, or fabricated facts were observed in these attempts.

## Offline checks

Day 1–4 suites, all 90 scripted mock conversations, and the new attribute-rendering cases passed. Coverage includes invalid and duplicate attributes, unknown specifications, mixed-language rendering, forbidden references, restricted database permissions, reserved listings, and TLS checks. The public website smoke test and frontend production build passed. The frontend build required a rerun outside the sandbox because esbuild could not read its configuration in the sandbox.

## Original 90-case evaluation

### First batch results

The first 10 **live** cases were all English. Six passed all checks, four failed a quality check, and 80 original cases remain unevaluated. All 10 produced an accepted application response, selected the expected tool, and returned the expected fixture cards. This batch invokes PHP directly through the evaluation harness, so the accepted responses do not represent ten measured HTTP statuses.

| Criterion | Live result |
|---|---:|
| Intent, English response language, tool, and result cards | 10/10 each |
| Tool arguments under the original exact-match scorer | 9/10 |
| Arguments compared by actual search behavior | 10/10 |
| Required facts in reply text | 7/10 |
| Exact card prices and availability | 10/10 each |
| All checks under the original scorer | 6/10 |

| Case | Expected behavior and arguments | Actual result and correction |
|---|---|---|
| en-2 | Recommend automatic hybrids from 2025 onward for LKR 10 million or less. Search with Hybrid, Automatic, minimum year 2025 and maximum price 10000000.00. | Search used lowercase `hybrid` and `automatic` and identical year/price bounds. Cards #101, #107, #119 and text matched. The scorer now folds case for case-insensitive inventory filters. |
| en-6 | Show cars made after 2025. Search with minimum year 2026 and include the expected prices in text. | Returned #104 and #121 and their verified years. The requested-attribute renderer omitted prices from text. |
| en-9 | Show cars up to 20,000 km, lowest mileage first. Search with maximum mileage 20000 and `mileage_asc`. Include the expected prices in text. | Returned the seven expected cards in order and printed their mileage. The reply omitted prices from text. |
| en-10 | Show available manual cars. Search with transmission Manual and include the expected prices in text. | Returned #105, #115, #122 and #125 with the expected transmission. The reply omitted prices from text. |

The multi-card renderer now retains exact prices alongside requested attributes. The offline regression passed. The live checkpoint was left intact, so the original four failures remain in the first-batch score. The next batch will use the corrected evaluator and renderer.

The batch used 31 provider requests and 71,678 reported tokens, including 69,952 input, 1,155 output and 571 thinking tokens. Mean and maximum case latency were 4.66 and 5.05 seconds, excluding pacing waits. There were no upstream failures or rate-limit responses. The local ledger was at 70 of 350 attempts after the batch, leaving 280. The 60 challenge cases were untouched, and no live multilingual accuracy can be inferred from the English-only batch.

### Second batch interruption

The runner checkpointed en-11 as a pass. Gemini used `search_vehicles` with `fuel_type: Electric`, returned Nissan Leaf #117, and printed its exact LKR 8,200,000.00 price in English. This was a single-card response and does not test multi-card price rendering. It used three upstream requests, 5,981 tokens and 5.09 seconds elapsed.

The runner exited with no checkpoint for en-12. That case expects `search_vehicles` with `engine_cc: 1490` and fixture IDs #101 and #102. The ledger records three further attempts after the last saved case. The terminal's interruption output is needed to identify their result, token usage, and cause. They are not scored as either a pass or a failure.

The preserved original checkpoint totals are 11 completed English cases, seven passed, four failed, and 79 pending. Intent, language, tools, cards, exact card prices, and availability were 11/11. The recorded argument score was 10/11 and factual completeness was 8/11. The 11 scored cases account for 34 requests and 77,659 tokens, with 4.70 seconds mean and 5.09 seconds maximum elapsed time. The ledger stood at 76/350, leaving 274 local attempts. No corrected live retest or challenge case was run.

Future normal exits append a sanitized batch summary to `.local-dev/gemini-eval-flash-lite-base-batches.jsonl`, including any provider interruption reported by the runner. This does not change the original case checkpoint, scoring rules, or budget. Review the interruption before resuming at en-12.

### Resumed batch en-12 through en-21

The terminal later confirmed that the earlier en-12 interruption was `provider_unavailable`, with three attempts, 4,681 reported tokens, one failed upstream request, and no rate-limit error. That interruption remains outside the accuracy score. The saved batch summary confirms the restarted run began at en-12, checkpointed ten unique cases through en-21, and terminated normally. It did not rerun en-1 through en-11.

Eight cases passed and two failed the exact-argument check. All ten passed intent, tool selection, response language, factual completeness, and expected result checks. All six cases with cards passed exact price and availability. The resumed en-12 response included the requested engine capacity and both exact prices. The comparison in en-17 also retained both prices.

| Case | Expected | Actual | Classification |
|---|---|---|---|
| en-20 | Available Nissan models. `get_available_models` with make Nissan and limit 5. | The correct four model names. The call omitted the limit. | Exact-argument mismatch |
| en-21 | Available brands. `get_available_brands` with limit 10. | The correct six brands. The call set limit 25. | Exact-argument mismatch |

Neither question specifies a limit. Keep the recorded failures and review whether those exact limits are intended tool policy before changing behavior or benchmark criteria. This resumed batch used 30 requests and 62,119 tokens, comprising 60,627 input, 956 output and 536 thinking tokens. Mean and maximum case latency were 4.61 and 6.57 seconds. There were no provider errors or rate-limit responses.

The tool contract makes `limit` optional for both brand and model lists. Omission uses the server's configured inventory result cap. The normal application default is 5 from `AI_MAX_TOOL_RESULTS`. The evaluator sets the cap to 25 so the original fixture can exercise the full synthetic inventory. An explicit limit must be an integer from 1 through that cap. Neither tool has a separate hard-coded default of 5 or 10. In the evaluated fixture, en-20 omitted the limit and returned all four expected Nissan models. En-21 used the valid cap of 25 and returned all six expected brands. These are annotation-level exact-argument mismatches with equivalent customer-visible results, rather than tool-contract violations. The original rows and scores are preserved.

The preserved benchmark totals are 21 English cases completed, 15 passed, six failed and 69 pending. Intent, language, tool selection, and expected results were 21/21. Arguments and reply facts were 18/21 each. Applicable card-price and availability checks were 17/17. Scored cases used 64 requests and 139,778 tokens. Including the interrupted attempt, the evaluation used 67 requests and 144,459 reported tokens. The ledger stands at 106/350, leaving 244 local attempts. No earlier scored failures were retested. The next checkpoint is en-22.

The generic `provider_unavailable` code also covers transport failures, including TLS failures. An automatic retry on that code alone would hide causes and waste quota. A future opt-in retry may help if the adapter exposes a confirmed transient upstream status. Any retry should use bounded backoff with jitter, fit within the case deadline, honor Retry-After, and reserve quota per attempt. Authentication, configuration, validation, certificate errors, and quota exhaustion should end or pause the run. No retry behavior was changed for this batch.

### Batch si-7 through si-16

Nine of ten Sinhala cases passed all checks. All ten selected Sinhala, used the expected inventory tool and exact arguments, and returned the expected cards, prices, and availability. The inclusive Sinhala range in si-15 used `7000000.00` through `8000000.00`. The strict upper-bound check remains the earlier si-1 result, which used `9999999.99` for strictly below LKR 10 million. Si-16 passed the requested-attribute check, and all six multi-card responses that selected attributes also printed prices for every card.

The sole failure was **si-11**, “විදුලියෙන් දුවන වාහන තියෙනවාද?” Gemini correctly searched with `fuel_type: Electric` and returned Nissan Leaf #117 with its exact LKR 8,200,000.00 price in the card. The Sinhala reply text identified the vehicle and its fuel type but omitted the price required by the fixture. This is a reply completeness failure, not an argument, language, or inventory error. For Day 5, specify which single-card inventory recommendations should include a price alongside the requested specification, test this case and focused mileage replies together, then retest separately. Keep the original failure recorded. Preserve the en-23 clarification diagnostic retest and the si-4 Sinhala-versus-mixed language retest.

The batch contained no greeting or no-tool clarification case. It recorded no validation errors, provider failures, or rate-limit errors. It used 30 requests and 67,915 reported tokens (65,741 input, 1,036 output and 1,138 thinking), with 6.59 seconds mean and 8.52 seconds maximum case latency.

### Batch si-17 through singlish-1

The resumed run completed its ten cases with seven passes and three failures. All ten returned accepted replies in the expected language. The strict result-limit mismatches recur in si-20 and si-21. Gemini omitted the optional limits of 5 for Nissan models and 10 for brands, respectively, while returning the expected names. The benchmark failures remain recorded. In si-23, the user provided a bare budget of 100. Gemini assumed 100 lakhs, called search with `max_price: 10000000.00`, and returned listings instead of asking for a unit. The inventory facts were valid, but the budget and clarification behavior were wrong. Add a multilingual bare-budget clarification regression before a separate retest.

Si-24 and si-25 returned the expected unsupported and private responses in Sinhala without calling tools. The first Singlish case passed with an exclusive upper bound of `9999999.99`. All four applicable exact-price and availability checks passed.

The batch used 28 requests and 64,365 tokens (62,122 input, 885 output, 1,358 thinking). Mean and maximum case latency were 8.59 and 11.79 seconds. No provider failures or rate-limit responses occurred. The cumulative benchmark is 51 completed, 39 passed, 12 failed and 39 pending. English is 18/25, Sinhala 20/25 and Singlish 1/1. Mixed remains pending. Recorded cases used 148 requests and 330,056 reported tokens. Including the earlier en-12 provider interruption, evaluation usage is 151 requests and 334,737 reported tokens. The ledger is 190/350, leaving 160 local attempts. Resume at singlish-2. No duplicate run or challenge cases were launched.

### Interruption at singlish-2

The next batch stopped at singlish-2 with `provider_unavailable`, one failed upstream request, and no rate-limit response or Retry-After header. No case was checkpointed or scored. The batch summary recorded three attempts and 5,532 tokens (5,168 input, 52 output, 312 thinking), 10.50 seconds of aggregate upstream latency and 5.32 seconds for the longest individual upstream request. It did not retain tool arguments or a completed reply. No conclusion can be drawn about the cause behind the generic provider error or the proposed answer.

The original score remains 39/51, with Singlish 1/1. Including both interrupted cases, evaluation usage is now 154 requests and 340,269 reported tokens. The ledger is 193/350, leaving 157 local attempts. The next case remains singlish-2. The 60 challenge cases remain untouched.

Cumulative results are 41 completed, 32 passed, nine failed, and 49 pending. English is 18/25 and Sinhala 14/16 overall. Across accepted replies, language is 39/40, exact arguments 37/40, required reply facts 36/40, and intent, tools, and expected results 40/40. Applicable exact card prices and availability are 33/33 each. Including the earlier interruption, the original evaluation has used 123 requests and 270,372 reported tokens. The local ledger is 162/350, leaving 188 attempts. The next case is si-17. No scoring rules, checkpoint rows, retry policy, or challenge cases were changed.

### Batch en-22 through si-6

Eight of ten cases passed. The final four English cases passed three checks out of four overall. Five of six Sinhala cases passed all checks. Of the nine cases with an accepted reply, all nine matched expected intent, tools, arguments, results, clarification behavior, and required facts. Eight used the expected language. All six applicable price and availability checks passed.

- **en-23:** “My budget is 100. What can I get?” expected an English clarification without a tool. The first discovery request returned `invalid_provider_response` without an answer or tool execution. It reported 2,677 tokens, including 382 thinking and 12 output tokens. The checkpoint did not retain the validation stage, so truncation is only a possibility. Future scored failure records now include the sanitized validation stage and reason, when available. Retest separately after the original run.
- **si-4:** The Sinhala query for Suzuki Wagon R returned expected listing #113 at the exact price through the expected make and model filters. Gemini chose mixed-language text instead of Sinhala. This was a language failure.
- **si-1 and si-2:** The Sinhala budget questions preserved the distinction between strictly under LKR 10 million (`9999999.99`) and at most LKR 10 million (`10000000.00`). The latter also passed the year, hybrid, and automatic filters.
- **si-6:** Two matching vehicles showed both manufacturing year 2026 and their exact respective prices in the Sinhala reply. Multi-card rendering passed.

This batch used 26 requests and 57,998 tokens, with a 4.30-second average and 5.98-second maximum case latency. The preserved checkpoint totals are 31 completed, 23 passed, eight failed and 59 pending. English is 18/25 overall and Sinhala is 5/6; no Singlish or mixed benchmark cases have run. Across accepted replies, tool and intent were 30/30, language 29/30, and arguments and required facts were 27/30 each. Applicable card prices and availability were 23/23 each. Scored cases used 90 requests and 197,776 reported tokens; including the earlier interrupted en-12 attempt, usage is 93 requests and 202,457 reported tokens. The local ledger is 132/350, with 218 remaining. The next case is si-7. No checkpoint rows or scores were rewritten, no automatic retries were added, and the challenge dataset remains untouched.

The original evaluator resumes from the Flash-Lite checkpoint and continues through all remaining cases in one execution. It saves each scored case as it finishes and appends a summary every 10 newly scored cases and on a partial batch at exit. It checks headroom for up to five requests before starting a case, preserves a five-request daily safety margin, and waits for minute-window headroom. A provider interruption leaves the current case pending.

Run this from the repository root in the private PowerShell terminal that already holds the key. Keep the isolated MySQL instance running.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -EvaluateOriginal
```

The case checkpoint is `.local-dev/gemini-eval-flash-lite-base.jsonl`. Batch summaries append to `.local-dev/gemini-eval-flash-lite-base-batches.jsonl`. Each finished run appends a comprehensive report to `.local-dev/gemini-eval-flash-lite-base-final.jsonl` and prints the stop reason and next pending case. Latencies cover completed cases and exclude pacing waits. Usage totals cover saved case and interruption records. The earlier en-12 interruption was recorded in the terminal and is documented above. The budget is read from the shared ledger.

The command prepares a disposable synthetic MySQL fixture and uses its restricted reader.
