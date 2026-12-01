# Live Gemini conversation acceptance

**Status: Incomplete. No live customer turns executed.** The preceding provider-disabled and scripted measurements remain separate.

## Verified preflight

| Check | Result |
| --- | --- |
| Frozen candidate | PHP fingerprint `cfc5d82262d3c417d456b0abec5b0b8191613d8597f8f5b955e939e7cd9bced6` |
| Loopback wiring | PHP on 8188 and the frontend proxy on 5176 returned the same candidate fingerprint to a read-only HEAD request |
| Inventory | Read-only MySQL projection contained one eligible public demo row with synthetic media |
| Provider | The private launcher configuration selects Gemini 3.5 Flash-Lite. No current live turn verified the running listener's provider or key |
| Verification shell | No Gemini key present |
| Application allowance | 288 daily Flash-Lite and global requests after reserves. Ten rolling-minute slots at both levels |
| Google project | Free tier and actual remaining RPD, RPM and input TPM unconfirmed |
| First planned batch | C3 browsing, 10 turns, at most 50 provider requests |
| Usage | Zero live requests, input tokens, output tokens and thinking tokens. Both historical ledger files had identical hashes before and after preflight |

The runner can submit through the existing loopback listener and does not need to read the listener’s secret. The HEAD verification cannot establish whether the current listener has a working credential or quota. The private launcher must confirm the profile and key, and the project owner must confirm current Free-tier headroom. [Google AI Studio quota dashboard](https://aistudio.google.com/rate-limit?timeRange=last-28-days)

## Evidence capture and review

The evaluation-only runner freezes the candidate and fixture fingerprints, validates the synthetic public inventory, starts each conversation without a session cookie and carries forward only the cookie issued for that conversation. It captures HTTP responses, request IDs, sanitized session state, current inventory comparisons, provider diagnostics and measured latency. Successful HTTP turns are left unscored for response-quality review. No model or conversational accuracy is inferred from a status code or card.

The runner starts with C3, followed by recommendation, requirement changes, general automotive questions, privacy tests and multilingual holdouts as quota permits. It runs one conversation per invocation and skips completed conversations. An interrupted conversation is preserved in the results. `--restart-incomplete` archives its prior rows and starts a new session. Archive rows retain their original request IDs.

The previous 983,040 TPM guard was replaced. An evaluation-only dry run serializes requests with the frozen adapter, actual prompt and tool declarations, the next message, observed session context and sampled tool results from the synthetic database. It models three discovery rounds, a readiness response and finalization, adds per-request padding, and accounts for an optional same-turn retry within the five-request cap. For the first browsing turn on the current fixture, it estimated 93,913 input tokens of rolling headroom including margins. It uses no Google token-counting calls. Bytes provide a planning estimate rather than an exact tokenizer measurement.

The runner checks local and confirmed provider allowances before another turn. It reserves the padded estimate in its planning check and uses actual correlated Gemini input tokens and request counts for completed turns in a rolling 61-second window. It waits only when the logged use and next-turn estimate require waiting. It saves and stops when measured usage exceeds its estimate or a quota error occurs. There is no hook before each outbound call in the running listener, so this preflight cannot enforce an exact project token ceiling before every internal discovery request. The application's own atomic request reservations and Google's enforcement remain active. Run one conversation at a time with other clients on the project idle. Do not attest more headroom than AI Studio confirms.

The current result set has no PASS, PARTIAL PASS, FAIL or CRITICAL FAIL observations because no customer message was sent. End-to-end, local-route, Gemini-route and holdout scores are all unmeasured. Factual and monetary compliance, provider reliability, privacy, and naturalness are pending live evidence. Public deployment remains disabled. The prior [provider-disabled comparison](assistant-evidence-based-corrections.md) remains historical evidence.

## Exact PowerShell commands

Read-only verification, from the repository root:

```powershell
node tests/assistant-live-conversation-evaluation.cjs
```

If the existing listener was started in a private terminal with the correct profile, diagnostics and key, keep it running. Otherwise stop the old foreground PHP listener and use that private terminal. Enter the key only through a masked prompt if it is missing.

```powershell
if (-not $env:GEMINI_API_KEY) {
    $geminiSecret = Read-Host 'Existing Gemini API key' -AsSecureString
    $env:GEMINI_API_KEY = [System.Net.NetworkCredential]::new('', $geminiSecret).Password
    $geminiSecret.Dispose()
    Remove-Variable geminiSecret
}
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -Port 8188
```

In the evaluation terminal, enter only the confirmed quota values. Set the attestation only after verifying the private startup and Google Free-tier quota. These values are allowances remaining, not headline quotas. Do not share the key with the evaluation terminal.

```powershell
$env:AI_LIVE_RPD_REMAINING = Read-Host 'Confirmed remaining Flash-Lite RPD'
$env:AI_LIVE_RPM_REMAINING = Read-Host 'Confirmed remaining Flash-Lite RPM'
$env:AI_LIVE_INPUT_TPM_REMAINING = Read-Host 'Confirmed remaining Flash-Lite input TPM'
$env:AI_LIVE_ACCEPTANCE_CONFIRMED = '1'
$env:AI_LIVE_CONVERSATION = 'C3'
node tests/assistant-live-conversation-evaluation.cjs --execute
```

To resume at the next completed-conversation boundary, refresh the quota values from AI Studio, then run:

```powershell
Remove-Item Env:AI_LIVE_CONVERSATION -ErrorAction SilentlyContinue
node tests/assistant-live-conversation-evaluation.cjs --execute
```

To rerun an incomplete conversation after rechecking allowances, add `--restart-incomplete`. Completed transcripts and the machine summary are stored in `.local-dev/assistant-live-conversation-evaluation.jsonl` and `.local-dev/assistant-live-conversation-summary.json`. Review the captured replies and evidence before assigning conversational scores.
