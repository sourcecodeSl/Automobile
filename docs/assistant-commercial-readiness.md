# D&N Automart commercial readiness

## Live preflight, December 1, 2026

Live acceptance could not start. The existing Gemini key was absent from the process, user and machine environment scopes available to this session. AI Studio redirected to Google sign-in, so this session could not verify the project's Free tier or remaining RPM, RPD and input TPM. The application budget also lacked enough daily allowance for either model.

| Application allowance | Daily remaining after reserve | Rolling minute remaining |
| --- | ---: | ---: |
| Gemini 3.8 Flash | 0 | 4 |
| Gemini 3.5 Flash-Lite | 4 | 10 |
| Shared application | 4 | 10 |

The read-only planner saw 341 unattributed reservations on the November 30 Pacific budget day. The existing acceptance runner requires five daily slots before starting one model-required turn. The normal rollover for that day is December 1 at 1:30 p.m. in Sri Lanka. Recheck all allowances after rollover. Provider availability can differ from the application allowance. [Google quota documentation](https://ai.google.dev/gemini-api/docs/rate-limits)

Zero live requests were sent. Neither model ran any of the four AI-required scenarios, so there are no new model passes, failures, token counts, latency observations or estimates based on release-candidate consumption. Historic results, the ledger and the release fingerprint were read without modification.

## Historical reference and recommendation

The archived Flash-Lite run passed 61/90 strict cases. English was 18/25, Sinhala 20/25, Singlish 17/25 and mixed 6/15. It averaged 2.94 requests, 6,351 input tokens, 93 output tokens and 109 thinking tokens per completed case, with 6.59 seconds mean latency and 13.26 seconds p95. The existing paid-rate estimate of about USD 2.41 per 1,000 cases applies to that historical workload. The release candidate and Flash have no matched consumption observations.

At the standard three-request flow and with an unused application budget, the local limits permit at most three Flash or 115 Flash-Lite model-required turns per Pacific day when run individually. These are application ceilings. Actual Free tier capacity depends on verified project requests and input-token allowance, and customer capacity also depends on the proportion of model-required messages.

Keep scripted mode for the local demo and select Flash-Lite explicitly as the first live evaluation candidate, followed by Flash on the same fixtures. Flash-Lite has the archived baseline and a lower standard token price. Choosing a commercial default requires matched results. Public deployment stays disabled.

## Two-request evaluation

Google documents preserving the native function call and its thought signature when replaying the function result. Its structured-output guide describes combined function calling and structured output as a preview capability and explicitly lists Gemini 3.8 Flash as an example. This does not establish compatibility of the application's exact combined payload on both profiles. Compare the single-tool candidate against the current three-request flow with the same synthetic fixtures. Validate signatures, response schema, allowed tools, effective arguments, grounded facts, empty results and multi-tool cases before any adoption. [Thought signatures](https://ai.google.dev/gemini-api/docs/generate-content/thought-signatures) · [Structured output with tools](https://ai.google.dev/gemini-api/docs/generate-content/structured-output)

To resume, make the existing key available in the private execution environment and confirm the existing project's Free tier and remaining daily, minute and input-token headroom for both models. Use the matched runner and separate result files described in the [acceptance runbook](assistant-live-acceptance.md). Security, privacy and live acceptance gates remain open.
