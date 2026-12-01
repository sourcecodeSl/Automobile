# Windows installation and startup

Use Node 24 and npm 11 as verified locally, the workspace PHP 8.4 distribution at `.local-dev/php/php.exe`, and MySQL 8.0 `mysql.exe` and `mysqld.exe` on PATH. PHP requires PDO MySQL, mbstring, fileinfo and cURL for Gemini. Browser suites use Chrome or the path in `ASSISTANT_TEST_CHROME`. Obtain approved runtimes before running the commands.

## New isolated database only

The fixture generator reads an approved repository-local dump to extract schema and emits a synthetic fixture. Company INSERT statements are excluded. Keep the dump and outputs private and ignored. Run from the repository root with the approved dump available.

```powershell
node scripts/local-fixture.cjs
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-mysql.ps1 -Initialize
```

Leave MySQL running. In a second terminal, import only into the new, empty fixture schema and create the read-only assistant account.

```powershell
$OutputEncoding = [Text.UTF8Encoding]::new($false)
Get-Content -Encoding utf8 .local-dev/fixture.sql | mysql.exe --defaults-file=.local-dev/mysql-client.ini
node scripts/local-assistant-db.cjs
```

Use the initialization option once. Existing isolated instances restart with the same script and no flag. Run `npm.cmd ci --ignore-scripts` from `front end`.

## Regular local startup

From the repository root in separate terminals, start the two services if their ports are free.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-mysql.ps1
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -ScriptedAssistant -Port 8188
```

```powershell
Set-Location -LiteralPath '.\front end'
$env:AUTOMOBILE_LOCAL_API = '1'
$env:AUTOMOBILE_LOCAL_API_PORT = '8188'
Remove-Item Env:VITE_ASSISTANT_MOCK -ErrorAction SilentlyContinue
npm.cmd run dev -- --host 127.0.0.1 --port 5176 --strictPort --bypass-lock
```

For the UI-only preview, use a separate frontend terminal, set `VITE_ASSISTANT_MOCK=1` and use port 5175. The scripted profile exercises PHP and SQL without upstream requests. See the [deployment guide](assistant-deployment-guide.md) for live prerequisites.

For Gemini 3.8 Flash, verify the existing API key's project is on the Free tier and check the model's available RPM, RPD and input TPM in [Google AI Studio](https://aistudio.google.com/rate-limit?timeRange=last-28-days). Confirm the project's limits and remaining usage support the planned calls, including any usage from outside this application. The Flash profile has caps of four requests per minute and 15 per Pacific day. Flash-Lite has caps of 10 and 350 respectively. The combined application caps are 10 per minute and 350 per Pacific day. The five-request daily reserve applies to both the selected model and the global allowance, leaving at most 10 usable Flash requests and 345 usable requests globally per day. The API key belongs in the private backend terminal.

The application preserves `.local-dev/gemini-budget.json` and records new attempts in `.local-dev/gemini-budget.json.requests.jsonl`. Keep both files. Stop any older Gemini backend or evaluation process before starting the updated launcher. Same-day legacy requests count once toward the global total and reduce each model's available allowance because the legacy records lack a model identifier. The rolling minute can carry across Pacific midnight.

If the private terminal does not already hold your key, enter it through a masked prompt.

```powershell
$geminiSecret = Read-Host 'Gemini API key' -AsSecureString
$env:GEMINI_API_KEY = [System.Net.NetworkCredential]::new('', $geminiSecret).Password
$geminiSecret.Dispose()
Remove-Variable geminiSecret
```

Use the read-only budget planner and then the local configuration check before an authorized live start.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All -Day5Model Flash
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlash -CheckConfiguration
```

Both commands run offline. The configuration check reports key presence without showing its value. The planner reports model and global headroom after the reserve for the selected profile. Its Day 5 batch flag requires room for a five-call case within a minute, so the four-RPM Flash profile does not qualify for that batch preflight. Use the reported headroom for individually paced local chat turns.

After stopping the scripted PHP listener on port 8188, start Flash with the following command and connect the frontend using the port 8188 settings above. The `-GeminiFlashLite` switch is available for an explicit Flash-Lite launch.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlash -Port 8188
```
