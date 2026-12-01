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

For the UI-only preview, use a separate frontend terminal, set `VITE_ASSISTANT_MOCK=1` and use port 5175. The scripted profile exercises PHP and SQL without upstream requests. See the [deployment guide](assistant-deployment-guide.md) for live prerequisites. Launch the live profile from the private terminal only when authorized, with `-GeminiFlashLite -Port 8188` in place of `-ScriptedAssistant`. Stop the existing PHP listener first. The model and API key belong in backend environment variables. Do not put them in browser variables.

If the private terminal does not already hold your key, enter it through a masked prompt.

```powershell
$geminiSecret = Read-Host 'Gemini API key' -AsSecureString
$env:GEMINI_API_KEY = [System.Net.NetworkCredential]::new('', $geminiSecret).Password
$geminiSecret.Dispose()
Remove-Variable geminiSecret
```

Use the read-only budget planner and then the local configuration check before an authorized live start.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -PlanDay5 All
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\local-php.ps1 -GeminiFlashLite -CheckConfiguration
```

Neither command makes an upstream call. The configuration check reports key presence without showing its value. Check the active provider project's quota separately. Allow five calls for an initial provider-backed case, in addition to the five-request reserve. Greetings, thanks, and the supported capabilities question are answered locally by PHP when the live profile is configured. Use an authorized inventory question to verify Gemini itself.
