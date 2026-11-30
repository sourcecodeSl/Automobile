# D&N Automart public assistant Day 1 foundation

Day 1 adds a read-only inventory repository and a disabled-by-default PHP HTTP contract. The React website continues using its existing listing and image APIs. A valid enabled chat request receives a clear unavailable response until a provider and orchestration are implemented.

## Architecture

| File | Responsibility |
|---|---|
| `backend/api/assistant.php` | Validates HTTP, feature flag, JSON and message size. Returns a JSON error envelope with a request identifier. |
| `backend/api/assistant-media.php` | Serves approved inventory images by numeric cover or image ID. Selects from the restricted inventory views and checks the file location and MIME type. |
| `backend/assistant/config.php` | Validates environment settings and opens a separate native-prepared PDO connection using utf8mb4. |
| `backend/assistant/PublicInventory.php` | Returns available stock using fixed SQL and a validated limit. Maps storage keys to relative public media URLs. |
| `scripts/assistant-public-inventory.sql` | Defines two non-updatable public views. Contains no credentials or account changes. |
| `scripts/local-assistant-db.cjs` | Provisions the isolated Windows MySQL instance and stores the generated reader credential in the ignored local directory. |
| `scripts/assistant.env.example` | Lists safe configuration defaults and blank provider and deployment fields. |
| `tests/assistant-inventory.php`, `tests/assistant-http.cjs` | Exercise the repository, SQL grants, request contract, media and legacy listing regression. |

The planned request path is React chat panel → PHP endpoint → conversation and tool orchestration → company-approved provider adapter → validated PHP inventory tools. Keep a provider interface and adapter under `backend/assistant/`, with versioned system prompts and message orchestration in the same directory. Keep React on the existing Fetch and Vite stack. The PHP code should validate tool names, argument types, ranges and result sizes independently of the model. Conversation context should hold limited recent turns and selected public listing IDs. Persistent conversation storage requires its own retention and privacy decision.

## Public data policy

The two views select only from `sale_vehicles` and `sale_vehicle_images`. They filter status to exactly `available`, constrain image storage keys to approved listing directories, and expose only fields needed for public inventory. The local fixture additionally permits the ignored `local-demo` directory. The production SQL permits only the sale listing directory. PHP additionally validates the image key, checks resolved path containment, and serves only JPEG, PNG or WebP. URLs contain numeric IDs and are resolved again on each image request.

The listing projection includes ID, title, make, model, year, mileage, fuel type, transmission, engine capacity, color, condition, decimal price, LKR currency, status, cover URL and up to six gallery URLs. Ordering is descending listing sort order then ID, and ascending gallery order then ID. Nullable specification fields remain null. Descriptions, timestamps and storage paths are excluded from the returned data. Treat titles and other operator-entered strings as untrusted data. Use the structured fields for vehicle facts and flag discrepancies rather than deriving specifications from titles. A zero price should be clarified with the seller before presenting it as a valid offer. Availability describes the listing’s recorded status and cannot establish physical location, delivery timing or customs clearance.

The AI reader gets `SELECT` on the two views only. It receives zero grants to the source tables, customers, invoices, invoice_payments, quotations, users, investors, cashbook_expenses, expenses, agreements, private documents, operational vehicle records or private inquiries. Passwords, hashes and database credentials do not enter the tool result. Fixed statements and parameter bindings are the only query routes. The existing app PDO account is never a fallback.

## Local setup

Follow the existing local development startup for MySQL, PHP and Vite. The current local MySQL launcher enables an authenticated Windows shared-memory transport with a unique name for local DBA operations. Its TCP application listener still binds to `127.0.0.1:33317`. If MySQL predates this change, stop that isolated terminal with Ctrl+C, start it using the updated launcher, and wait for readiness.

Run the provisioner once from the checkout root. It verifies the isolated database name, port and data directory before issuing DDL. It reads the original local bootstrap credential from `.local-dev` and removes its temporary client option file after use.

```powershell
node scripts/local-assistant-db.cjs
```

PHP starts with the assistant disabled by default. For local contract testing, set the feature flag before starting PHP. The existing Vite local proxy forwards the new endpoints automatically.

```powershell
$env:AI_ASSISTANT_ENABLED = '1'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1
```

The example environment file lists the variables. Set them in the parent process or an approved deployment secret manager. Local assistant PDO uses a fixed loopback DSN and reads `.local-dev/ai-db-password.txt`. Other deployment profiles require explicit database settings and the dedicated account. A missing configuration or connection failure never falls back to the application PDO. The provider, model, API key, timeout, conversation cap and tool cap are configuration foundations. There is no provider request on Day 1.

## API contract

`POST /backend/api/assistant.php` accepts `application/json` with a single field `{"message":"මේ Aqua එක available ද?"}`. The body limit is 8 KiB. The default message cap is 1,000 Unicode code points. An error body contains `error.code`, `error.message` and `requestId`. The same identifier appears in `X-Request-Id`. Responses use UTF-8 and `Cache-Control: no-store`.

| Status | Meaning |
|---|---|
| 405 | The method is outside the POST contract. |
| 503 | The feature is disabled or configuration failed. |
| 415 | The content type is outside the JSON contract. |
| 413 | The body exceeds the byte limit. |
| 400 | Malformed JSON or invalid UTF-8. |
| 422 | The message is missing, blank, too long, or has an invalid request shape. |
| 501 | The enabled endpoint accepted the input, and chat is unavailable in this release. |

`GET /backend/api/assistant-media.php?cover=<id>` or `?image=<id>` returns approved image bytes when enabled. Invalid, missing and non-available entries return 404. The numeric identifier cannot supply a file path.

## Multilingual behavior for the next phase

Let the model interpret English, Sinhala, Singlish and code-switching. Use evaluation examples with spelling variation, common Sri Lankan make and model names, transliteration, and terms such as full option, hybrid, engine cc and mileage. The model should output typed tool arguments. PHP should validate model and fuel filters and parse structured numeric values as exact decimal quantities. Convert one lakh to 100,000, one million to 1,000,000 and one crore to 10,000,000 where the user’s unit and currency are clear. Ask for clarification on ambiguous budgets. Keep the current listing ID for follow-ups and re-fetch price and status before quoting them. Answer in the visitor's preferred language, preserve model names and exact amounts, and explain missing information plainly.

## Test commands

```powershell
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_mysql -d extension=pdo_sqlite tests/assistant-inventory.php
node tests/assistant-http.cjs
Push-Location 'front end'
npm.cmd run build
Pop-Location
```

Database permission tests run against the local restricted reader. They use zero-row DML attempts and verify the exact grants to confirm the absence of ALTER and DROP privileges. Empty and null cases use in-memory SQLite so they leave the local inventory intact. HTTP tests start temporary loopback PHP servers and exercise both feature states. The pre-existing local smoke check also covers the live Vite proxy and site endpoints.

## Deployment review and release gates

Keep the production flag off pending review. A DBA should review the view DDL on staging MariaDB, verify the approved public fields, and create the views with a dedicated locked definer holding only the source-column access the views require. Create a separate `automobile_ai_reader` account restricted to the deployment’s PHP host and grant only view-level SELECT. Store database and provider credentials in the approved secret manager. Do not use the Windows provisioner for deployment. Check version-specific grant behavior, secure database transport, media path rules, secret injection, direct-origin access and the complete permission test suite in staging.

Before enabling on a public network, enforce rate limits and concurrency at the reverse proxy or gateway. A starting policy is 10 chat POSTs per minute per trusted client IP with a small burst allowance, a shared application cap, an 8 KiB edge body limit, and HTTP 429 with Retry-After. Use the transport peer or trusted proxy chain for identity. Cover the media route with separate request limits and prevent direct-origin bypass. Deploy PHP with error display disabled and keep logs to request IDs and safe error categories. The local Day 1 endpoint has no active IP rate limiter and must stay loopback-only for development.

Day 2 requires an approved provider, multilingual evaluation fixtures, deterministic inventory search and follow-up tools, and a verified answer format with freshness and links. Review public data exposure, rate limits, secret handling and staging permissions before adding a chat panel or enabling provider traffic.
