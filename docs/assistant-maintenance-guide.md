# Maintenance and operations

| Symptom | First check |
| --- | --- |
| Mock preview banner | Inspect `VITE_ASSISTANT_MOCK` and the frontend port. |
| 501 or disabled | Check the local PHP profile, loopback proxy destination and assistant feature flag. |
| 403 or invalid input | Check exact browser origin, content type and the message contract. |
| Missing listing | Compare PHP output with an approved public view. Check status, budget comparator, saved preferences and exact units. |
| Missing image | Verify the public media view, approved path, MIME type and the image ID. |
| Timeout or provider unavailable | Correlate safely by request ID, compare local service health and sanitized phase metrics, and distinguish transport, provider, quota and validation failures. |
| Quota exhausted | Run the read-only planner and wait for a permitted window. Preserve the ledger. |

Monitor availability, latency percentiles, safe error codes, quota use and rejected validations. Persist request IDs and bounded aggregates under approved retention. Avoid retaining raw conversations, customer data, cookies or credentials. Restrict sanitized diagnostics to authorized local investigation. Never switch to a paid provider or relax TLS and factual validation to clear an incident.

Rerun the [testing commands](assistant-final-testing-report.md) after dependency, schema, prompt or tool changes. Keep administrative access in an isolated staging environment with an approved synthetic account. Follow existing inventory administration for listing updates, and verify they appear through the read-only assistant views. See the [deployment guide](assistant-deployment-guide.md) for emergency disable and rollback.
