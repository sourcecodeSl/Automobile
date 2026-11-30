# Assistant API reference

The current PHP routes are gated to the configured loopback CLI profile. The frontend calls them on the same Vite origin.

| Endpoint | Contract |
| --- | --- |
| `POST /backend/api/assistant.php` | JSON object containing only `message` or exactly `{"action":"reset"}`. Successful chat returns HTTP 200. Reset returns 204. |
| `GET /backend/api/assistant-media.php?cover=<listing-id>` | Approved cover for a currently available listing. |
| `GET /backend/api/assistant-media.php?image=<image-id>` | Approved gallery image. One positive integer selector is required. Missing or unauthorized media returns 404. |

```powershell
$chat = 'http://127.0.0.1:5176/backend/api/assistant.php'
$body = @{ message = 'Show Toyota cars up to LKR 10 million.' } | ConvertTo-Json -Compress
Invoke-RestMethod $chat -Method Post -ContentType 'application/json' -Body $body -SessionVariable assistantSession
Invoke-WebRequest $chat -UseBasicParsing -Method Post -ContentType 'application/json' -Body '{"action":"reset"}' -WebSession $assistantSession
```

A chat reply includes `requestId`, `message`, `language` (`en`, `si`, `singlish`, `mixed`), `vehicles`, and `clarificationRequired`. Advisory replies may have `recommendations` with card IDs and reasons or `handover: true`. Vehicle cards contain verified public attributes and opaque media URLs. Prices are exact LKR strings and any displayed card is available when checked. Missing specs can be null. Keep the `dn_assistant` cookie across turns. `X-Assistant-Session-Reset: expired` signals expired context.

Errors include a request ID and safe `error.code` and `error.message`. Common statuses include 400 malformed JSON, 403 origin, 405 method, 413 size, 415 media type, 422 invalid input, 429 session rate, 501 unavailable environment, 502 invalid provider reply, 503 disabled or unavailable service, and 504 provider deadline. Observe `Retry-After` when present.

Internal tools are PHP allowlisted operations, inaccessible as independent public routes. `search_vehicles` combines validated filters with AND. `get_lowest_priced_vehicles` orders by exact price. `get_vehicle_details` and `get_vehicle_availability` take a public ID. `compare_vehicles` takes two to four distinct IDs. `get_available_brands`, `get_available_models`, `get_price_range` and `get_inventory_summary` describe approved stock. The exact schemas come from `InventoryTools::contracts()`.
