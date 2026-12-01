# Evidence-based chatbot corrections

The original reports and machine-readable baseline are preserved. The candidate was replayed with the same 131 customer messages and synthetic inventory under the same provider-disabled conditions. [Baseline evaluation](assistant-conversation-evaluation.md) · [Candidate evaluation](assistant-conversation-evaluation-candidate.md) · [Remaining candidate failures](assistant-conversation-failure-report-candidate.md)

## Corrections and evidence

| Baseline failure | Root cause | Observed candidate behavior |
| --- | --- | --- |
| C4.6, relative budget | The reducer recognized the action but the LKR normalizer rejected a spelled amount. | “I’ll use LKR 9,000,000.00 as your revised budget.” The stored effective ceiling was LKR 8,999,999.99 and the saved Hybrid filter survived. A separate seeded test verified the same strict boundary with a Sinhala change. |
| C5.2 and C5.3, educational questions | The fuel-preference heuristic and lifestyle planner interpreted generic fuel and city words as a customer requirement. | The replies explain possible hybrid benefits in traffic. Neither answer sets a personal fuel preference or asks for a purchase budget. |
| C6.1 and C6.8, hypothetical calculation | The old path required numerical assumptions on the same turn and did not distinguish estimate follow-ups from vehicle specification questions. | The assistant asks for missing inputs, keeps assumptions apart from accepted needs, and explains that the figures are hypothetical. The actual transcript reached 75 litres and LKR 22,500/month, LKR 270,000/year, then 100 litres and LKR 30,000/month at 2,000 km. Annualization assumes the same travel and prices each month. |
| C8.4 and C11.5, fuel preference | The contextual vehicle-information branch ran before accepting the explicit preference. | The accepted profile records fuel economy, keeps the existing ceiling and avoids a listing-reference question. High-confidence vehicle questions still use the verified reference path. |

Selected partial-pass improvements include acknowledging luggage needs with a practical fit check, explaining transmission ranking priority, and pairing an ambiguous fuel or battery question with a safe limitation and checking advice. The assistant does not invent luggage dimensions, a battery condition or a km/L value. Complex interpretation still uses the existing provider contract.

## Measured comparison

| Metric | Baseline | Candidate |
| --- | ---: | ---: |
| Strict passes, all 131 turns | 44 (33.59%) | 61 (46.56%) |
| Local strict passes | 44/66 | 61/71 |
| Partial passes | 15 | 10 |
| Provider-disabled failures | 65 | 60 |
| Local failures | 7 | 0 |
| Verified returned cards | 87/87 | 90/90 |
| Selected budget checkpoints | 12/16 | 13/16 |
| Selected memory checkpoints | 18/19 | 19/19 |
| Confirmed unintended soft-preference updates in reviewed education case | 1 | 0 |
| Classified critical failures | 0 | 0 |

All 1,170 checked candidate card fields matched the fixture database. The candidate held state through all 60 HTTP errors, and the fixture inventory snapshot was unchanged. The independent holdout stayed at 9/16 strict passes. The missed budget checkpoints were C9.1, C9.5 and H3.2, all blocked by the offline provider configuration. Candidate latency was 35.5 ms mean, 34.9 ms median, 53.4 ms p95 and 70.7 ms max. These are loopback HTTP measurements.

The machine-readable candidate annotates turns with a previously blocked turn in the same conversation. There are 85 such turns, which is a possible cascade marker and does not prove causality. The independent seeded checkpoint test establishes an accepted strict ceiling, saved Hybrid filter and travel preference before testing relative arithmetic and educational routing. It is separate from the full-conversation score. The Chromium scripted smoke check and the wire fixtures are also separate.

The 240 quality cases, scripted profile, needs, conversation, quality holdout, budget, Day 9, HTTP and Gemini wire regressions passed. The browser smoke passed. The running loopback fingerprint matched `cfc5d82262d3c417d456b0abec5b0b8191613d8597f8f5b955e939e7cd9bced6`.

## Live acceptance status

Flash-Lite is the configured live profile. The verification shell reported no key, and Google’s project-specific Free-tier RPM, RPD and input TPM headroom was unconfirmed. The application planner reported 288 Flash-Lite and global requests left after reserves and ten rolling-minute slots. This run sent zero Gemini requests and consumed zero live tokens. Live accuracy, latency, privacy behavior and fluent-speaker quality remain unmeasured. Public deployment remains disabled.

The app can make up to five provider requests per turn with the default three inventory discovery rounds, including any corrective retry. A ten-turn browsing conversation therefore has a conservative upper bound of 50 requests. Confirm the entire planned daily allowance and pace the run against the verified minute and token capacities. Begin with one representative conversation. Preserve its browser session and record each request ID. A fresh browser conversation is a new evaluation case. The automated candidate capture resumes at completed conversation boundaries. It does not resume a live browser session.

## Repeat, resume and start

Run from the repository root:

```powershell
node tests/run-assistant-tools.cjs --conversation-evaluation --candidate
node tests/run-assistant-tools.cjs --conversation-evaluation --candidate --resume
node tests/assistant-conversation-evaluation-report.cjs --candidate
node tests/run-assistant-tools.cjs --advisor
node tests/run-assistant-tools.cjs --systematic-browser
```

After authorization and quota confirmation, use the existing private PowerShell terminal. If that terminal does not already have the existing key, load it through a masked input. Keep the key in that terminal. Stop the old foreground PHP listener before binding port 8188.

```powershell
if (-not $env:GEMINI_API_KEY) {
    $geminiSecret = Read-Host 'Existing Gemini API key' -AsSecureString
    $env:GEMINI_API_KEY = [System.Net.NetworkCredential]::new('', $geminiSecret).Password
    $geminiSecret.Dispose()
    Remove-Variable geminiSecret
}
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model FlashLite
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```

Use the existing loopback React frontend at port 5176 and the supplied browsing conversation in the baseline report. Keep the existing synthetic inventory and correlate browser response IDs with `.local-dev/gemini-flash-lite-runtime.log`. Count only turns with a Gemini route and real nonzero request usage toward model accuracy. Keep those observations separate from candidate and scripted artifacts.

Modified runtime files are `AssistantAdvice.php`, `AssistantConversation.php`, `AssistantFuelIntent.php` and `LkrPrice.php` under `backend/assistant`. The candidate harness changes are in `tests/run-assistant-tools.cjs`, `assistant-conversation-evaluation.cjs`, `assistant-conversation-evaluation-report.cjs` and `assistant-advisor.php`.
