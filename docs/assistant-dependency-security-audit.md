# Day 9 frontend dependency remediation

The frontend went from **five npm audit package findings (two high, three moderate) to zero**. The complete lockfile audit and the installed production-only audit both exited successfully. npm counts affected package entries, so one entry can group multiple upstream advisories or inherit an advisory from a dependency.

## Before and after

| npm entry | Before and dependency path | Scope | Patched version and assessment | After |
| --- | --- | --- | --- | --- |
| Vite, high | `5.4.21`, direct and shared by `@vitejs/plugin-react` | Development and build | Multiple dev-server findings. The local Windows setup makes Windows-specific tooling relevant. The tested listener is loopback and the production site serves built assets through its existing stack. Network exposure or development-server use in deployment would increase risk. The Day 9 Vite advisory group had component fixes through Vite `6.4.4`, `7.3.7` and `8.3.3`. The selected Vite branch also removes the affected esbuild path. [Vite advisory index](https://github.com/vitejs/vite/security/advisories) | `8.4.0` |
| esbuild, moderate | `0.21.5`, `vite → esbuild` | Development and build | Patched in `0.25.0`. The advisory concerns esbuild's own HTTP serve mode. This project runs Vite's HTTP server and had no standalone esbuild serve command. Removal resolves the dependency finding without overriding a binary/compiler integration. [GHSA-67mh-4wv8-2f99](https://github.com/advisories/GHSA-67mh-4wv8-2f99) | Removed from the tree |
| Zod, high | `3.25.76`, direct | Production browser code | Patched in `4.6.6`. Excessive validation allocations are relevant where untrusted collections reach Zod. PHP controls the assistant response, and the browser's existing byte and array prechecks limit that path. The frontend also uses Zod for form validation. [GHSA-mrhx-c7xc-m3w5](https://github.com/advisories/GHSA-mrhx-c7xc-m3w5) | `4.6.7` |
| React Router, moderate | `6.30.6`, `react-router-dom → react-router` | Production browser code | Both remaining core findings are patched in `7.18.0`. The SSR hydration finding does not apply to this client-rendered declarative router. The navigation finding requires attacker-controlled destinations. The reviewed assistant uses fixed paths and validated listing IDs. The package was upgraded across the application. [Open redirect](https://github.com/advisories/GHSA-wrjc-x8rr-h8h6), [SSR hydration](https://github.com/advisories/GHSA-337j-9hxr-rhxg) | `7.18.7` |
| React Router DOM, moderate | `6.30.6`, direct | Production browser code | The DOM package inherited the remaining React Router findings. Its separate DOM redirect/XSS advisory was already patched at `6.30.6` (or `7.13.0` for affected v7 core releases). Updating DOM and core together resolves the inherited findings. [DOM redirect/XSS](https://github.com/advisories/GHSA-jjmj-jmhj-qwj2) | `7.18.7` |

Vite resolved to `8.4.0` and esbuild is absent from the final frontend tree. The Day 9 Vite group included the following fixes. Versions listed are the published patched Vite versions for the relevant v6 and v8 branches.

| Vite finding | Patched Vite versions |
| --- | --- |
| Optimized-dependency source maps | `6.4.2`, `8.0.5`. [GHSA-4w7w-66w2-5vf9](https://github.com/advisories/GHSA-4w7w-66w2-5vf9) |
| Windows editor path handling and deny policy | `6.4.3`, `8.0.16`. [GHSA-v6wh-96g9-6wx3](https://github.com/advisories/GHSA-v6wh-96g9-6wx3), [GHSA-fx2h-pf6j-xcff](https://github.com/advisories/GHSA-fx2h-pf6j-xcff) |
| Editor argument and file checks | `6.4.4`, `8.1.6`, `8.2.4`, `8.3.3`. Standalone launch-editor fix `2.14.2`. [GHSA-698v-4r3x-3vcv](https://github.com/advisories/GHSA-698v-4r3x-3vcv), [GHSA-r825-w8mm-5pxw](https://github.com/advisories/GHSA-r825-w8mm-5pxw), [GHSA-587h-7wmj-h5pm](https://github.com/advisories/GHSA-587h-7wmj-h5pm) |
| Custom middleware and non-Windows file boundaries | `6.4.4`, `8.1.6`, `8.2.4`, `8.3.3`. [GHSA-9jrq-w75r-8gcw](https://github.com/advisories/GHSA-9jrq-w75r-8gcw), [GHSA-rq7h-c2jc-7f22](https://github.com/advisories/GHSA-rq7h-c2jc-7f22) |

The application assessments come from source and configuration review. No exploit reproduction was performed.

## Applied changes

- Used targeted manifest and lockfile changes, followed by a lockfile install with dependency lifecycle scripts disabled. React and React DOM remain on `18.3.1`. The Vite React plugin resolved to `5.2.0`, which accepts Vite 8, and the Zod-compatible form resolver resolved to `5.9.2`. Node `24.18.1` satisfies the selected Vite runtime requirement.
- Updated the Vite alias to use module-relative URL resolution. The development proxy and file-deny rules retained their prior configuration.
- Vite 8's duplicate-project check initially prevented the second preview from starting. The scripted preview and disposable fixture now use the documented opt-out for intentional parallel loopback profiles on distinct strict ports.
- Updated invoice, quotation and vehicle model forms to distinguish raw input from validated output. Quotation preview amounts are normalized before numeric calculations. The first type-check identified this mismatch. The corrected build passed.
- Added the package manifest and the compatibility-sensitive form sources to the local release fingerprint. The Day 5 v4 evaluation namespace and scoring rules are unchanged because this pass does not change prompts, inventory behavior or scoring.

## Verification and release status

- Clean install, TypeScript and Vite production build passed. Output asset `index-ZyTAHmff.js`. The existing large-chunk notice remains. Mock preview text was absent from the built output.
- The Zod 4 resolver check passed for numeric coercion and invalid-field reporting. No authenticated administrative form writes were exercised.
- Synthetic MySQL suites passed, including 120 Day 9 cases, 80 Day 8 cases, 90 scripted conversations, 23 budget-audit cases, 25 SQL protection cases and the listing guards. HTTP contracts, restricted DB access, session behavior, simulated Gemini and local cURL/TLS checks passed.
- The direct browser fixture verified multi-vehicle ranking, exact prices, availability, comparisons, pagination, focus and bounded responses. Its first reply was observed in 136 ms on the final offline run with both local previews active.
- The existing direct PHP suites, public-site smoke test and Chromium mock suite across seven responsive viewports passed. The two local previews were restored on ports 5175 and 5176.
- The local RC1 manifest was refreshed. Its selected-source fingerprint changed from `b1d70dcba02494248ecfb3eb100283885c40d18576eecf553db4544af14e80b1` to `92e07e6d06b077b8044df167ec28e63d72e7e277bc71eba7a355c240ec0b7fd8`. The updated fingerprint includes the expanded source file coverage and the new dependency tree.
- The request ledger and seven historical benchmark JSONL hashes matched their pre-change values. Zero live Gemini requests or tokens were used.

No npm finding from this audit remains a deployment blocker. The independent staging MariaDB, production ingress and abuse controls, and authorized live acceptance gates remain open. No changes were committed, pushed or deployed.

```powershell
# From front end
npm.cmd ci --ignore-scripts
npm.cmd audit --package-lock-only
npm.cmd audit --omit=dev
npm.cmd run build
```
