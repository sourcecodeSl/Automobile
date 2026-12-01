# Company handover and sign-off

| Deliverable | Path | Status and audience |
| --- | --- | --- |
| Application | `front end/`, `backend/` | Candidate verified in the local synthetic environment. Engineers and QA. |
| Config and database | `scripts/assistant.env.example`, `scripts/assistant-public-inventory.sql` and local fixture scripts | Reviewed examples and read-only view definitions. Installers and DBA. |
| Offline verification | `tests/`, [final testing report](assistant-final-testing-report.md) | Executed assistant regression. QA and security. |
| Guides and handover | [Assistant handover](assistant-handover.md) | Customer, maintainer, staging owner and approver. |
| Benchmark evidence | Ignored `.local-dev/gemini-eval-*.jsonl` | Historical scores preserved. Current live delivery pending. |
| Screenshots | Ignored `.local-dev/assistant-day9-ranking-desktop.png` and `.local-dev/assistant-day9-comparison-mobile.png` | Synthetic browser evidence for QA and the demo owner. |
| Local release artifacts | Ignored `.local-dev/assistant-rc1.json` and `front end/dist/` | Reproducible local fingerprint and build. Release engineer. |

Supply an approved set of source files and docs plus reviewed synthetic screenshots and redacted metric summaries. Exclude company SQL dumps, credentials, DB files, raw traces, uploads, logs containing personal information and private environment files. Confirm approval before external transfer.

## Sign-off

- [x] Offline search, budget, availability, preference ranking, comparison and continuity.
- [x] Four-language deterministic checks, offline UI evidence, production build and dependency audit.
- [x] Guides, rollback steps and local demonstration.
- [ ] Authorized synthetic admin sign-in, expiry, logout and vehicle/customer/quotation form writes.
- [ ] Server-side authorization for legacy admin routes and approved staging ingress.
- [ ] Staging MariaDB, production-scale load and manual assistive technology verification.
- [ ] Approved live four-language smoke and live accuracy acceptance, with measured traffic and quota use.
- [ ] Company release, privacy and operations approvals.

## Risks

| Risk | Owner and release treatment |
| --- | --- |
| Administrative authorization is not established for all legacy handlers | Backend and security owners must verify and enforce server-side authorization before release. |
| Live behavior and actual model accuracy unmeasured on this candidate | AI owner must authorize and run synthetic live smoke and evaluation when headroom permits. |
| MariaDB production parity and network controls unverified | DBA and operations must approve staging evidence, secure ingress, shared rate limiting and rollback. |
| Physical accessibility and large inventory performance unverified | QA and operations should test approved devices, assistive technology and representative load. |
| Potential exposure of customer information | Privacy and security owners must approve provider terms, data minimization, access and retention. |

Offline handover evidence is ready for review. Authenticated administration and live acceptance have not signed off. Production enablement remains blocked.
