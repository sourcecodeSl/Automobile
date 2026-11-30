# D&N Automart / AutoSales

D&N Automart combines a public vehicle website, an existing administration interface, and a multilingual assistant for browsing verified sale inventory. The assistant supports English, Sinhala, Singlish and mixed messages, with exact LKR budgets, ranked recommendations and comparisons.

The application uses React, TypeScript, Vite, React Router, Tailwind, Zustand, PHP, and a MySQL-compatible database. The public site sends same-origin requests to PHP. PHP owns chat state and reads approved public inventory through a restricted account. Gemini is an optional local provider profile.

| Path | Contents |
| --- | --- |
| `front end/` | Public site, admin routes and chatbot |
| `backend/` | PHP APIs, assistant logic and database scripts |
| `scripts/` | Windows local launchers, synthetic fixture tooling and public view definitions |
| `tests/` | Offline SQL, HTTP, TLS and browser checks, plus authorized evaluation tooling |
| `docs/` | Operating guides, reports and handover |

Start with the [Windows installation guide](docs/assistant-installation-guide.md). It covers the isolated database on port 33317, scripted PHP on 8188 and the real frontend adapter on 5176. The browser mock on 5175 is a UI preview. For integrated, offline verification from the repository root:

```powershell
node tests/run-assistant-tools.cjs --day9 --browser
```

See the [Day 10 handover index](docs/assistant-day-10.md) for architecture, API contracts, user guides, maintenance, risk and sign-off. The release candidate is suitable for local review. Public assistant deployment, staging MariaDB, authenticated administrative acceptance and live Gemini acceptance remain gated. Keep SQL exports, local credentials and test artifacts out of Git.
