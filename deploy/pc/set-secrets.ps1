# Enter the ERP's API keys on this PC with hidden input, then (optionally) switch the Telegram bot to the ERP.
#   powershell -ExecutionPolicy Bypass -File deploy\pc\set-secrets.ps1          (asks only for keys that are empty)
#   powershell -ExecutionPolicy Bypass -File deploy\pc\set-secrets.ps1 -All     (asks for every key again)
# Keys go into C:\Users\dell\cactus-pc\.env.production (UTF-8 without BOM). Nothing is printed. Press Enter to skip a key.
param([switch]$All)
$ErrorActionPreference = 'Continue'
. (Join-Path $PSScriptRoot 'pc-common.ps1')
if (-not (Test-Path $EnvFile)) { Write-Host 'Run deploy\pc\start-pc.ps1 first.' -ForegroundColor Red; exit 1 }

$keys = @(
    @{ Key = 'TELEGRAM_BOT_TOKEN'; Secret = $true;  Help = 'Telegram bot token: @BotFather > /mybots > the bot > API Token (or Apps Script > Project Settings > Script Properties)' },
    @{ Key = 'TELEGRAM_OWNER_IDS'; Secret = $false; Help = 'Your Telegram user id (numbers; several: comma separated). Unknown? Skip, switch the bot, send /id to it, then run this again' },
    @{ Key = 'GEMINI_API_KEY';     Secret = $true;  Help = 'Gemini key: https://aistudio.google.com/apikey (free) - AI titles/descriptions and photo search words' },
    @{ Key = 'APIFY_TOKEN';        Secret = $true;  Help = 'Optional, 1688 prices: Apify console > Settings > API & Integrations > Personal API token' },
    @{ Key = 'APIFY_1688_ACTOR';   Secret = $false; Help = 'Optional: the Apify 1688 actor id the n8n workflow uses (e.g. username~actor-name)' },
    @{ Key = 'CF_ACCOUNT_ID';      Secret = $false; Help = 'Optional, AI background scenes: Cloudflare dashboard > Account ID' },
    @{ Key = 'CF_API_TOKEN';       Secret = $true;  Help = 'Optional: Cloudflare API token with "Workers AI" permission' }
)

$changed = $false
foreach ($k in $keys) {
    if (-not $All -and (Get-EnvValue $k.Key)) { Write-Host "$($k.Key): already set" -ForegroundColor DarkGray; continue }
    Write-Host ''
    Write-Host $k.Help -ForegroundColor Gray
    if ($k.Secret) {
        $s = Read-Host "$($k.Key) (hidden, Enter = skip)" -AsSecureString
        $v = [Runtime.InteropServices.Marshal]::PtrToStringBSTR([Runtime.InteropServices.Marshal]::SecureStringToBSTR($s))
    } else {
        $v = Read-Host "$($k.Key) (Enter = skip)"
    }
    $v = ($v -replace '[\s\uFEFF]', '')
    if ($v) { Set-EnvValue $k.Key $v; $changed = $true; Write-Host "  saved" -ForegroundColor Green }
}
if (-not (Get-EnvValue 'TELEGRAM_WEBHOOK_SECRET')) { Set-EnvValue 'TELEGRAM_WEBHOOK_SECRET' (New-Hex 32); $changed = $true }

if ($changed) {
    Write-Host "`nRestarting the ERP with the new keys..." -ForegroundColor Cyan
    & docker @Compose up -d 2>&1 | Out-Null
    if (-not (Wait-AppHealthy)) { Write-Host 'App did not become healthy - check: docker logs cactus-pc-app-1' -ForegroundColor Red; exit 1 }
}

if (-not (Get-EnvValue 'TELEGRAM_BOT_TOKEN')) { Write-Host "`nNo bot token: Telegram stays off. Done." -ForegroundColor Yellow; exit 0 }

# --- Local tests (no Telegram API call, no message sent) ---
Write-Host "`nTesting the ERP webhook locally..." -ForegroundColor Cyan
$secret = Get-EnvValue 'TELEGRAM_WEBHOOK_SECRET'
$hook = 'http://localhost:8091/telegram/webhook'
$fake = '{"update_id":1,"message":{"message_id":1,"date":0,"chat":{"id":-100123,"type":"group"},"from":{"id":42,"is_bot":false,"first_name":"Test"},"text":"/stock"}}'
$code = { param($h) try { (Invoke-WebRequest $hook -Method Post -UseBasicParsing -ContentType 'application/json' -Body $fake -Headers $h).StatusCode } catch { [int]$_.Exception.Response.StatusCode } }
$noSecret = & $code @{}
$wrong = & $code @{ 'X-Telegram-Bot-Api-Secret-Token' = 'wrong' }
$right = & $code @{ 'X-Telegram-Bot-Api-Secret-Token' = $secret }
Start-Sleep 8
$failed = (& docker @Compose exec -T app php artisan queue:failed 2>$null | Select-String 'HandleTelegramUpdate').Count
$pass = ($noSecret -eq 403 -and $wrong -eq 403 -and $right -eq 200 -and $failed -eq 0)
Write-Host ("  no secret -> {0}, wrong secret -> {1}, right secret (stranger in a group) -> {2}, failed jobs: {3}  => {4}" -f $noSecret, $wrong, $right, $failed, $(if ($pass) { 'PASS' } else { 'FAIL' })) -ForegroundColor $(if ($pass) { 'Green' } else { 'Red' })
if (-not $pass) { exit 1 }

# --- Rollback info: where the bot points today (saved once) ---
$rb = Join-Path $Work 'WEBHOOK-ROLLBACK.txt'
$info = (Invoke-TelegramApi 'getWebhookInfo').result
$appUrl = Get-EnvValue 'APP_URL'
if ($info.url -and -not ($info.url -like "$appUrl*") -and -not ($info.url -like '*trycloudflare.com*')) {
    if (-not (Test-Path $rb)) { [IO.File]::WriteAllText($rb, $info.url, (New-Object Text.UTF8Encoding $false)); Write-Host "  saved the current webhook for rollback: $($info.url)" -ForegroundColor Green }
}
Write-Host "  bot now points to: $($info.url)"

if (Test-Path (Join-Path $Work 'TELEGRAM-ON')) {
    $r = & docker @Compose exec -T app php artisan telegram:webhook on 2>&1
    Write-Host "  bot already switched to the ERP - webhook refreshed" -ForegroundColor Green
    exit 0
}
Write-Host ''
$answer = Read-Host 'Switch the LIVE bot to the ERP now? (old Apps Script bot stops; undo: deploy\pc\telegram-rollback.ps1)  Type YES'
if ($answer -ne 'YES') { Write-Host 'Not switched.'; exit 0 }
if (-not (Test-Path $rb)) { Write-Host 'No rollback URL saved - not switching.' -ForegroundColor Red; exit 1 }
$r = & docker @Compose exec -T app php artisan telegram:webhook on 2>&1 | Out-String
if ($r -match '"ok":\s*true') {
    New-Item -ItemType File -Force (Join-Path $Work 'TELEGRAM-ON') | Out-Null
    Write-Host "Switched. Send /help to the bot. (Undo: powershell -ExecutionPolicy Bypass -File deploy\pc\telegram-rollback.ps1)" -ForegroundColor Green
} else { Write-Host "setWebhook failed:`n$r" -ForegroundColor Red; exit 1 }
