# D&N Automart final acceptance and API efficiency

## Acceptance status

The English import-fee case asked for an unverified business amount. The built-in referral is correct even if Gemini has no quota. The annotation now expects the local `unsupported` outcome for that English question. Three other language cases still exercise the simulated quota failure. The unchanged application passes 240/240 in the rescored offline suite. The earlier 239/240 historical report remains separate.

The independent [acceptance fixture](../tests/fixtures/assistant-live-acceptance.php) contains four five-turn conversations, one per language. It mixes recognized search, budget changes, specifications, availability, comparison and business referral with four questions that require model interpretation. Expected listing IDs and facts are fixed against the synthetic inventory. Every model gets the same messages, starting state and scoring. A pass requires the expected route, reply language, authorized tools, ordered cards and requested factual evidence. For example, an answer about registration year has to preserve the difference between an unknown registration year and a verified manufacturing year.

| Language | Deterministic turns | Model-required turns | Live passes |
| --- | ---: | ---: | --- |
| English | 4/5 | 1/5 | Pending |
| Sinhala | 4/5 | 1/5 | Pending |
| Singlish | 4/5 | 1/5 | Pending |
| Mixed | 4/5 | 1/5 | Pending |

All 16 deterministic turns passed in all three offline modes. The disabled-provider control fails if the assistant attempts to use Gemini. The two exhausted-quota controls exercise the actual Gemini provider and budget reservation logic using temporary ledgers and a transport that fails the test if invoked. The four model-required turns stop at the expected disabled or quota guard. Measured upstream transport calls were zero for recognized searches, budget adjustments, specifications, availability, comparisons and the referral. A separate real HTTP test confirmed that a recognized search still returns MySQL inventory with no Gemini key and records zero requests and tokens. The **16/20 (80%)** coverage applies to this curated sample.

There was no live comparison in this verification. The shell had no Gemini key, project Free tier limits and usage were unverified, and the planner showed **0 Flash, 4 Flash-Lite, and 4 global requests remaining** after reserve for the recorded Pacific day. The live test conservatively needs five daily slots for a model-required turn. The actual ledger was verified unchanged. No billing or deployment setting was modified.

## Historical production-shaped consumption

The archived Flash-Lite baseline measured 61/90 strict passes. For its 90 completed cases, it recorded 265 calls, 571,553 input tokens, 8,391 output tokens, and 9,850 thinking tokens. That is 2.94 calls, 6,351 input tokens, 93 output tokens, and 109 thinking tokens per case. Mean latency was 6.59 seconds and p95 was 13.26 seconds. Interrupted attempts are excluded from this denominator.

At the current standard uncached Flash-Lite rates, those measured token counts would cost about **USD 0.217 for 90 cases**, or **USD 2.41 per 1,000 cases of that historical mix**. This is a paid-tier estimate, with output and thinking tokens charged at the output rate. Flash-Lite lists USD 0.30 input and USD 2.50 output per million tokens. Flash lists USD 0.75 input and USD 3.75 output per million through December 31, 2026, and USD 1.50 / 7.50 starting January 1, 2027. Current Flash and release-candidate costs are pending measured token usage. [Google AI pricing](https://ai.google.dev/gemini-api/docs/pricing)

A matched token delta requires a fixed subset of archived prompts replayed with the same fixture, model and scoring. Report both input tokens per successful case and per attempted case, and include calls, output and thinking tokens. Keep that matched replay separate from the new four-language smoke test. The previous 47% prompt source-size reduction cannot be converted into a token reduction.

With a clear ledger and sufficient provider quota, the application can use up to 10 Flash or 345 Flash-Lite calls per Pacific day after reserve. Both draw from the shared 345-call usable ceiling. At three calls per model turn, the model-specific application upper bounds are three Flash or 115 Flash-Lite turns per day when run alone. Use the lower of the application allowance and verified project-level headroom, then check the rolling minute and input TPM. These are capacity ceilings, subject to provider quotas, external usage and actual turn consumption. [Google quota documentation](https://ai.google.dev/gemini-api/docs/rate-limits)

## One- and two-call investigation

The current single-tool model path sends one discovery request, one tool-result replay request that returns readiness, and one schema-constrained finalization request. Additional native tool rounds add calls. Removing the final request would require PHP to infer model intent, requested fields and result selection independently. The already-recognized cases use deterministic PHP directly at zero calls.

A two-call candidate can retain native discovery and combine replay with structured finalization for a narrowly defined single-tool route. Prove support on both models for the exact endpoint, retained thought signatures and a schema-constrained second response first. Keep the existing PHP tool, price, identity, freshness and output checks. Treat requests requiring a second tool, invalid responses or ambiguous references as outside that candidate. No protocol changes were made during this investigation. [Google thought signatures guide](https://ai.google.dev/gemini-api/docs/thought-signatures)

## Vite warning

A no-write Vite build reproduced one approximately **2.99 MB minified JavaScript chunk**, about **952 kB gzip** in the production build. Module attribution showed large contributors from the PDF stacks (including PDFKit, pdf-lib, fontkit and the PDF reconciler) and Recharts. Module rendered sizes are diagnostic and do not sum to the final compressed chunk. The appropriate separate performance experiment is route-level loading for admin reporting and PDF export, validated against public first load and existing workflows. No Vite configuration, warning threshold, or dependencies were changed.

## Reproduce and authorize

```powershell
node tests/run-assistant-tools.cjs --acceptance-offline
node tests/assistant-http.cjs --gemini
node tests/run-assistant-tools.cjs --quality
```

Run live only after separate user authorization. In AI Studio, select the existing key's project, confirm Free tier, and verify the model's remaining daily requests, minute capacity and input TPM. Use the existing key from the private terminal. Pause other live evaluations and app traffic that share the project. Keep one language per invocation, recheck headroom before each run, and stop on quota, transport or validation errors. The 4-RPM Flash profile can reject a fifth immediate request in a more complex turn. Preserve that interruption in the results and schedule a fresh authorized attempt only when quota permits. [AI Studio project limits](https://aistudio.google.com/rate-limit?timeRange=last-28-days)

From the repository root, with isolated MySQL running, configure a single authorized run. Enter the verified available request counts when prompted. Complete the TPM check before using these commands.

```powershell
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AI_ASSISTANT_ENABLED = '1'
$env:AI_PROVIDER = 'gemini'
$env:AI_GEMINI_SYNTHETIC_ONLY = '1'
$env:AI_REQUEST_TIMEOUT = '25'
$env:AI_MODEL = 'gemini-3.8-flash'
$env:AI_GEMINI_DAILY_REQUESTS = '15'
$env:AI_GEMINI_REQUESTS_PER_MINUTE = '4'
$env:AI_ACCEPTANCE_LANGUAGE = 'en'
$env:AI_ACCEPTANCE_PROVIDER_DAILY_REMAINING = Read-Host 'Verified provider daily requests remaining'
$env:AI_ACCEPTANCE_PROVIDER_MINUTE_REMAINING = Read-Host 'Verified provider minute requests remaining'
$env:AI_ACCEPTANCE_AUTHORIZED_FREE_TIER = '1'
$artifact = ".local-dev/assistant-acceptance-live-$env:AI_MODEL-$env:AI_ACCEPTANCE_LANGUAGE-$([Guid]::NewGuid()).txt"
node tests/run-assistant-tools.cjs --acceptance-live | Tee-Object -FilePath $artifact
$runExit = $LASTEXITCODE
Remove-Item Env:AI_ACCEPTANCE_AUTHORIZED_FREE_TIER
if ($runExit -ne 0) { throw "Acceptance did not pass. See $artifact" }
```

For Flash-Lite, use `gemini-3.5-flash-lite`, `350` and `10` for model, daily cap and minute cap. Lower either configured cap when the verified provider limit requires it. Repeat by selecting `si`, `singlish` or `mixed` only within refreshed quota. The runner gives the live transport only to the one model-required turn. A routing regression in a deterministic turn fails the run without spending quota. Results include fixture fingerprint, model, per-turn calls, token categories, elapsed time and strict pass status. Missing usage on failures should be treated as unknown. Combine only matched fixture/model pairs, report live accuracy by language with explicit sample sizes, and retain separate historical files. Public deployment remains gated on the outstanding security, privacy and live acceptance requirements.
