# Budget and travel conversation memory

## Diagnosis

The closest live sequence on December 1 matched the reported actions. At 5:14:35 p.m. Sri Lanka time, local fuel guidance made zero provider calls. At 5:14:52 p.m., Flash-Lite proposed a search with a generated maximum of LKR 9 million. At 5:15:02 p.m., Flash-Lite returned `ask_budget`. The backend reported fingerprint `1341f7b5bcd37f267064b812446877be18e899a2b13007dbc41100ccaeee8eb7`. The report contained no request IDs, and the logs do not retain a session identifier or snapshots of customer state. The event correlation is inferred.

The original PHP code was tested with both exact inputs. Its budget parser returned an empty result for `laksha 90ta wada wadi wenna ba`, and its profile extractor returned an empty result for `mama maseta 1500km wage drive karanawa`. The inventory flow deliberately discards provider-supplied price limits unless PHP independently validates them. Therefore, the logged model-generated LKR 9 million was a proposal, and the returned Aqua did not establish a saved budget. The missed monthly period also left the planner with no travel update to acknowledge. This explains why the known-budget action guard did not fire. The evidence does not indicate a browser session reset. The matching provider turns ended with `STOP` and no truncations.

The matching live events used 3 Gemini requests for the search (5,516 input and 90 output tokens, 4,535 ms provider latency) and 1 for the subsequent clarification (2,576 input and 25 output tokens, 1,404 ms provider latency). Both recorded zero thinking tokens.

## Changes

- The existing monetary parser recognizes attached Singlish comparison suffixes and negative upper bounds. A standalone spoken ceiling routes locally. The authoritative representation is `filters.max_price` for eligibility and `statedMax` for the customer’s stated figure. PHP removes obsolete budget mirrors from the customer profile and clears amount and unit clarification flags when an accepted maximum is committed.
- The travel parser records daily, weekly and monthly inputs separately and retains their approximation flags. Weekly and monthly values support localized period words and comma-grouped amounts. It does not project a daily value from a monthly value.
- The planner locally acknowledges a recognized weekly or monthly travel statement when a budget and listing are known. It can refresh an authorized listing and ask about the driving route if the customer values fuel economy and has yet to provide that information. The provider's existing `ask_budget` action is redirected to the same response when PHP already has an accepted ceiling and a new travel update. Provider failures still restore the previous state.
- The compact economy opener asks one short budget question. The budget turn states the accepted ceiling. The travel turn references fresh verified inventory in text and leaves previously shown cards alone.

## Exact isolated browser replay

The three reported inputs ran through Chromium, React, PHP and synthetic MySQL. The test read the committed state after each reply. The same session cookie was present throughout and its value was not logged.

| Turn | Accepted maximum | Pending budget after turn | Accepted profile and reference |
| --- | --- | --- | --- |
| Compact economy opener | Unset | Yes | Singlish, compact and fuel-saving preferences |
| Spoken upper limit | LKR 9,000,000 inclusive | No | Same preferences and language, sole eligible synthetic Aqua shown at LKR 8,750,000 |
| Monthly travel update | LKR 9,000,000 inclusive | No | Approximate 1,500 km/month, no invented daily value, same Aqua reference and preferences |

The final reply acknowledged 1,500 km per month, explained its relevance to running costs and retained the verified Aqua within the saved budget. It asked about city versus highway driving. No duplicate card or repeated budget question was shown. All three turns completed locally with zero new Gemini requests or tokens.

State-transition tests cover multilingual period extraction, keeping strict price boundaries and a selected vehicle, replacing a stale shortlist, rejecting a provider-proposed repeated budget question and rolling back state after provider failure. The 240-case quality suite, quality holdout, advisor, needs, conversation, budget protection, offline acceptance, SQL-backed Day 9, HTTP, Gemini wire and request-accounting checks passed. The running loopback fingerprint matched the updated source.

## Live acceptance and files

The read-only ledger showed 288 Flash-Lite and global requests left for the Pacific day and ten rolling-minute slots. The verification shell had no key and Google project Free-tier headroom was unconfirmed. No live replay was sent. The earlier archived provider usage is separate from this run. Both model settings and existing truncation protection remain in place.

Runtime files changed are `AssistantTurn.php`, `AssistantLocalSearch.php`, `AssistantNeeds.php`, `AssistantNextAction.php`, `AssistantConversation.php` and `AssistantAdvice.php` under `backend/assistant`. Regression files changed are `tests/assistant-advisor.php`, `assistant-conversation.php`, `assistant-frontend.cjs`, `assistant-day-9-browser.cjs` and `run-assistant-tools.cjs`.

```powershell
node tests/run-assistant-tools.cjs --memory-browser
node tests/run-assistant-tools.cjs --advisor
node tests/run-assistant-tools.cjs --conversation
node tests/assistant-http.cjs --gemini
```
