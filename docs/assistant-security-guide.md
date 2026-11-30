# Security and privacy

The assistant accepts bounded JSON, validates its origin and session, restricts tool names and arguments, and renders grounded facts from prepared SQL queries. The dedicated DB user has only two public-view SELECT grants. Private customer, invoice and account tables are outside this projection. Images use validated IDs and MIME checks. The browser validates response fields and size before display.

The staged handover must exclude company SQL, personal records, credentials, password hashes, raw provider traffic and session data. Do not copy local runtime configuration into frontend variables. Use sanitized artifacts and approved storage. Approve external provider data processing and retention before giving it real inputs.

The legacy administrative APIs are a separate risk. Source review found a frontend route guard and an identity lookup in `auth.php`. The inspected `users.php` and `quotations.php` handlers did not demonstrate a shared server-side authentication guard. Reverse-proxy protection was not verified. Treat verification and remediation of server-side authorization as a release gate. No direct access tests on private endpoints were performed. See the [dependency audit](assistant-dependency-security-audit.md) and [release checklist](assistant-handover-checklist.md).
