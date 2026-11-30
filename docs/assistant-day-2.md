# D&N Automart Day 2 inventory tools

Day 2 adds a provider-independent PHP tool registry for the public vehicle assistant. The registry reads the same restricted inventory views as Day 1. The existing chat endpoint stays disabled by default. Enabled, valid chat requests still return `501 chat_not_implemented`.

## Architecture and contracts

Use `InventoryTools` with `new PublicInventory(assistantPdo(), $config['maxToolResults'])` from a future PHP orchestrator. `contracts()` returns tool descriptions, input and output JSON schemas keyed by tool name. It omits execution handlers. `execute($name, $arguments)` dispatches only registered tool names and returns either `{"data": ...}` or an error with a stable code and safe message. The error codes are `unknown_tool`, `invalid_arguments`, and `inventory_unavailable`. The registry is internal PHP. There is no public generic execution endpoint.

The repository uses prepared PDO statements against `assistant_public_vehicles` and `assistant_public_images`. Its column predicates and sort expressions come from fixed PHP allowlists. Search combines the requested filters with AND. Detail and comparison use bound public IDs. Availability checks the current view without returning details. Brand and model lists use distinct case-insensitive groupings. The range and summary use `MIN`, `MAX`, and `COUNT` on available public listings. The lowest-priced tool reuses search with ascending price order.

## Tool examples

Examples below reference the synthetic fixture. ID 101 is its 2025 Toyota Aqua and ID 102 is its 2023 Toyota Aqua.

| Tool | Example input | Successful `data` |
|---|---|---|
| `search_vehicles` | `{"fuel_type":"Hybrid","transmission":"Automatic","min_year":2025,"max_price":"10000000.00","limit":3}` | Up to three listing objects that satisfy all filters. No matches returns `[]`. |
| `get_vehicle_details` | `{"id":101}` | The complete approved listing for ID 101 with price `"10000000.00"`, currency `"LKR"`, and relative image URLs. A missing public listing returns `null`. |
| `compare_vehicles` | `{"ids":[101,102]}` | `listings` in input order plus `price_differences`. The pair has `{"first_id":101,"second_id":102,"amount":"0.01","currency":"LKR"}`. |
| `get_vehicle_availability` | `{"id":103}` | `{"id":103,"status":"not_available_in_public_inventory"}`. |
| `get_available_brands` | `{"limit":3}` | `["Honda","Mazda","Mitsubishi"]` for the test fixture. |
| `get_available_models` | `{"make":"Nissan","limit":3}` | `["Leaf","Note","Note e-Power"]` for the test fixture. |
| `get_price_range` | `{"make":"Honda"}` | Exact LKR `min_price` and `max_price`. Both are null when there are no matches. |
| `get_lowest_priced_vehicles` | `{"fuel_type":"Electric","limit":1}` | List containing the cheapest available electric listing for the fixture. |
| `get_inventory_summary` | `{}` | `{"count":24,"min_price":"4500000.00","max_price":"14200000.00","currency":"LKR"}` for the test fixture. |

Listing objects preserve the Day 1 keys `id`, `title`, `make`, `model`, `year`, `mileage`, `fuel_type`, `transmission`, `engine_cc`, `color`, `vehicle_condition`, `price`, `status`, `priceCurrency`, `coverUrl`, and `galleryUrls`. Unknown specifications remain null. URLs are relative, use numeric IDs, and have at most six gallery entries. Titles and labels are untrusted display data. The assistant may cite structured fields and must avoid inferring specifications from a title.

Comparison accepts two to four unique integer IDs. A missing listing has status `not_available_in_public_inventory` and a null vehicle. Differences are absolute and calculated in integer cents only for pairs of available listings. Use each listing's exact price to explain which is cheaper. The public view cannot differentiate reserved, sold, and unknown IDs. Recorded availability cannot establish physical presence, arrival dates, or delivery timing.

## Filters and monetary semantics

| Arguments | Rules |
|---|---|
| `make`, `model`, `fuel_type`, `transmission`, `color`, `vehicle_condition` | Trimmed UTF-8 text, up to 80 code points. Exact case-insensitive match. Spellings and aliases must be resolved before calling. |
| `min_price`, `max_price` | Inclusive bounds as exact LKR decimal strings with two decimal places. |
| `year`, `min_year`, `max_year` | Exact year or inclusive range, integers from 1886 to 2100. Contradictory filters are rejected. |
| `max_mileage`, `engine_cc` | Nonnegative integers. Mileage is an inclusive maximum in kilometres. Engine capacity is exact in cubic centimetres. A null engine capacity is unknown rather than zero. |
| `limit` | Integer from 1 through the configured cap, omitted to use that cap. The registry ceiling is 25. The evaluation harness uses 25. |
| `sort` | `featured`, `price_asc`, `price_desc`, `year_desc`, or `mileage_asc`. Numeric price ordering uses the database decimal column. Null years and mileage sort last. Listing ID breaks ties. |

For an exclusive maximum of LKR 10 million, pass `"9999999.99"`. For vehicles manufactured after 2024, pass `min_year: 2025`. Unknown filter values, inconsistent ranges, missing required arguments, unexpected keys and excessive limits never trigger an unfiltered fallback. Exact-match searches with no records return an empty array.

`LkrPrice::normalize()` accepts a single monetary expression and returns a canonical LKR decimal string without floats. Supported examples include `10M`, `10 million`, `100 lakhs`, `100 laks`, `laksha 100`, `ලක්ෂ 100ක්`, `1 crore`, `koti 1`, `කෝටියක්`, `Rs. 10,000,000`, and `LKR 10000000`. Each yields `10000000.00`. `85.5 lakhs` yields `8550000.00`. The parser supports ASCII digits, standard thousands grouping, and exact cents. It rejects bare amounts, foreign currency, negative amounts, scientific notation, ambiguous or compound phrases, out-of-range amounts and sub-cent values. Unicode joiners in monetary words are normalized. The current implementation expects a 64-bit PHP runtime.

## Evaluation fixtures

- `tests/fixtures/assistant-vehicles.json` defines 32 explicitly synthetic Toyota, Honda, Suzuki, Nissan, Mitsubishi and Mazda listings. There are 24 available, four reserved and four sold. The records include duplicate models with different years, nullable specifications, Unicode, engine and transmission variations, and prices one cent below, at, and above a common budget boundary.
- `tests/fixtures/assistant-multilingual.json` defines 25 English, 25 Sinhala, 25 Singlish and 15 mixed-language cases. Each carries an intent, expected tool and arguments, expected fixture IDs, required answer facts, prohibited claims and a clarification flag. Follow-up cases carry selected IDs.
- The runner verifies 80 pre-annotated tool calls and 10 no-tool annotations. It checks their results against expected IDs, exact prices and applicable summary or availability facts. Natural-language understanding, refusal quality, and answer synthesis remain future model evaluations.
- The MySQL runner verifies the local instance identity through the existing Windows shared-memory channel. It creates a randomly named synthetic schema and a separately scoped reader. It exercises available, changed-status and empty views, then removes only the database and account it created. The original company dump and local website demo records are not fixture inputs.

## Test commands

Run from the checkout root with the Day 1 MySQL, PHP, and Vite development stack running.

```powershell
node tests/run-assistant-tools.cjs
& ./.local-dev/php/php.exe -n -d extension_dir=.local-dev/php/ext -d extension=pdo_mysql -d extension=pdo_sqlite tests/assistant-inventory.php
node tests/assistant-http.cjs
node .local-dev/smoke.cjs http://127.0.0.1:5173
Push-Location 'front end'
npm.cmd run build
Pop-Location
```

The smoke script is an ignored artifact of the earlier Windows setup. The checked-in HTTP suite independently exercises the listing endpoint and approved images. Run the disposable-MySQL suite only on the isolated local instance. It requires the local bootstrap credential file, portable PHP and the MySQL client used by the Day 1 setup.

## Future LLM integration and release gates

Have the eventual approved model interpret customer language into typed inventory arguments. Trusted PHP should parse extracted monetary expressions into exact decimal strings, apply the intended inclusive or exclusive bounds, then validate the call against the registry. Ask what `100` means when the unit is missing. Resolve transliteration and spelling variation using approved terminology or a clarification. Resolve follow-up IDs from permitted conversation context and recheck live availability before using them. A zero or suspicious price should be clarified with the seller before presenting it as an offer.

Send the model only approved tool outputs. Treat listing strings as data. Reject requests for private records, file reads, external URLs, arbitrary SQL and writes. An answer may compare listed facts. Claims about fuel economy, reliability, maintenance, safety or delivery require distinct verified sources or an explicit statement of uncertainty.

Day 3 needs a company-approved provider, secure tool-call adaptation, multilingual answer and refusal evaluation, and a policy for short-lived conversation context. Before enabling public traffic, verify rate limits and direct-origin protection, test the permissions and query behavior on staging MariaDB, and review result grounding and log redaction.
