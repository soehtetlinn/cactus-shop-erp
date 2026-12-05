# Points the Telegram bot back to where it was before the ERP (saved in C:\Users\dell\cactus-pc\WEBHOOK-ROLLBACK.txt,
# normally the tg-hook Worker that forwards to Apps Script). Stops start-pc.ps1 from re-pointing it to the ERP.
#   powershell -ExecutionPolicy Bypass -File deploy\pc\telegram-rollback.ps1
# Note: Telegram never reveals the old webhook's secret_token. If the old Worker checked one, run the old Apps Script
# setWebhook function once instead.
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'pc-common.ps1')
$rb = Join-Path $Work 'WEBHOOK-ROLLBACK.txt'
if (-not (Test-Path $rb)) { throw "No $rb - nothing to roll back to" }
$url = ([IO.File]::ReadAllText($rb)).Trim()
$r = Invoke-TelegramApi 'setWebhook' @{ url = $url; allowed_updates = @('message', 'callback_query') }
Remove-Item (Join-Path $Work 'TELEGRAM-ON') -ErrorAction SilentlyContinue
Write-Host "setWebhook -> $url : ok=$($r.ok) $($r.description)"
Write-Host "Now: $((Invoke-TelegramApi 'getWebhookInfo').result.url)"
