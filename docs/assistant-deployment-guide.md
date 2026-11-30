# Staging and deployment preparation

The assistant is closed outside the local CLI and loopback gate. A production deployment requires approved staging changes and verification. Serve only built frontend assets and approved PHP routes over HTTPS. Do not publish the Vite development server or repo root. Keep test routers, PHP dev runtimes, SQL dumps, private uploads and `.local-dev` outside the document root.

Before enabling the assistant in staging:

- Validate the exact HTTPS origin, trusted edge forwarding and secure cookies. Deny direct backend ingress. Exercise reset, replay, rate limits, concurrent sessions and endpoint error responses.
- Verify MySQL-to-MariaDB 11.4 parity on sanitized fixtures, including utf8mb4, exact cents, view and definer permissions, prepared statements and denied private reads or writes.
- Enforce server-side administrator identity and authorization on administrative reads and writes. The existing client route guard alone cannot prove server access control.
- Use approved secret injection, private DB networking, bounded global request use, distributed throttling, logging and alerting. Approve provider terms and sensitive-data handling before sending real traffic.
- Verify synthetic Gemini with sufficient local and provider quota. Confirm smoke results, benchmark scope and release targets. Review the [risk and sign-off checklist](assistant-handover-checklist.md).

Rollback by disabling `AI_ASSISTANT_ENABLED`, restarting approved workers, denying both assistant routes at the gateway and restoring the previous approved artifact if required. Recheck the public site independently. Preserve benchmark and accounting artifacts.

The existing v4 evaluator supports a read-only planner:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All
```

After separate authorization, confirm the model/project quota and private key, then prepare one provider-backed turn per language across explicit budgets, current cards, clarification, comparison and privacy. Reserve up to five calls per provider-backed turn plus five untouched requests. Stop on provider interruptions or insufficient quota. Use `-EvaluateDay5 All` only in a permitted window, with no duplicate runner. The 179-case worst-case ceiling is 900 calls including reserve, over multiple windows. Record factual accuracy, tool selection, language, exact price, availability, usage and failure category. Treat 95% live strict accuracy as a target until measured.
