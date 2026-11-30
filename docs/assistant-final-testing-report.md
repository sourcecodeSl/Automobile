# Final testing report

Run date 30 November 2026, Colombo. Candidate uses React 18.3.1, React Router DOM 7.18.7, Zod 4.6.7 and Vite 8.4.0. The build succeeded with asset `index-ZyTAHmff.js` and the existing large-chunk notice. Both the complete and production-only npm audits returned zero findings.

| Area | Observed outcome |
| --- | --- |
| Day 9 synthetic MySQL | 120/120, 30 per language. Reserved and repriced listings were rechecked. |
| Day 8 customer experience | 80/80, 20 per language. |
| Conversation | 90/90 scripted cases. Invalid tool and final decisions were rejected. |
| Budget | 23/23 original audit and 25/25 additional protections, plus four listing bypass and invented-ID guards. |
| HTTP and transport | Method, media type, UTF-8, session, throttling, reset, safe errors, local gate, simulated provider and loopback TLS checks passed. |
| Chromium | Real PHP/MySQL ranking, comparisons, exact prices, pagination and focus. Mock mode verified Unicode, accessibility interactions and seven responsive viewports. |
| Public website | Loopback smoke passed. |
| Admin | Chromium confirmed the legacy `/login` redirect and the protected quotation route's sign-in screen after navigation and refresh. The isolated fixture contains zero user rows. Genuine login, logout, expiry, authenticated navigation/form CRUD and media writes were not exercised. Previous resolver compatibility evidence is not CRUD evidence. |
| Platform | MySQL 8.0.43 fixtures verified. MariaDB staging, physical IME and screen-reader use pending. |

In the independent Day 9 offline run, PHP averaged 6.81 ms, with 10.39 ms p95 and 17.43 ms max. The browser fixture observed its first recommendation in 129 ms. These are synthetic results including browser polling. They do not estimate live provider latency or production load.

The active Pacific ledger recorded 341/350, leaving four usable calls above the reserve. Live testing did not start. Zero Gemini requests and tokens were used, the model access and provider quota were not polled, and no updated live accuracy score exists. Historical Day 4 remains 61/90 (67.8%), with English 18/25, Sinhala 20/25, Singlish 17/25 and mixed 6/15. Day 5 v4 remains the current benchmark namespace. The seven historical report hashes and the ledger hash matched the previous candidate.

RC1-local selected-source fingerprint is `bc1a1f553827acfa2e9d65899ddb5333ca2fbb52f2d3f4f7df17124fa547ab23`. The recorded fingerprint changed because of the additional browser regression. The frontend artifact identifier remained the same. The API examples were exercised in the scripted profile, returning listing #7 at `8750000.00` and HTTP 204 on reset. Local links in all 13 handover documents were checked.

```powershell
node tests/run-assistant-tools.cjs --day9 --browser
node tests/run-assistant-tools.cjs --day8
node tests/run-assistant-tools.cjs --conversation
node tests/run-assistant-tools.cjs --budget-audit
node tests/run-assistant-tools.cjs --budget-protection
node tests/assistant-http.cjs --conversation --gemini
node tests/assistant-http.cjs --budget
node tests/assistant-gemini-tls.cjs
node tests/assistant-frontend.cjs http://127.0.0.1:5176 --direct --day8
node tests/assistant-frontend.cjs
node .local-dev/smoke.cjs http://127.0.0.1:5176
& ./.local-dev/php/php.exe tests/assistant-day-5.php
& ./.local-dev/php/php.exe tests/assistant-evaluation-workflow-test.php
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_sqlite -d extension=pdo_mysql tests/assistant-inventory.php
git diff --check
```

The HTTP suite's Gemini flag uses a simulated loopback endpoint. Run `npm.cmd run build`, `npm.cmd audit --package-lock-only` and `npm.cmd audit --omit=dev` from `front end`.
