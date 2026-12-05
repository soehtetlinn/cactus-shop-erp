# Starts (or restarts after a reboot) the production ERP on this PC and opens it with a free Cloudflare quick tunnel.
#   powershell -ExecutionPolicy Bypass -File deploy\pc\start-pc.ps1
# - Secrets: C:\Users\dell\cactus-pc\.env.production (made once with random values, never printed, outside the repo).
# - Stack: docker-compose.micro.yml + deploy\pc\compose.pc.yml, project "cactus-pc", app on http://localhost:8091.
# - Tunnel: cloudflared quick tunnel (new https://....trycloudflare.com URL on every start), log in cactus-pc\cloudflared.log.
#   APP_URL is set to the new tunnel URL each time and the app is recreated.
# - Data stays in Docker volumes cactus-pc_* (MySQL, uploads) across restarts.
#   -LocalOnly: no tunnel, only http://localhost:8091 (APP_URL set to that).
param([switch]$LocalOnly)
$ErrorActionPreference = 'Continue'   # native tools write progress to stderr; exit codes are checked instead
$Repo = Split-Path -Parent (Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path))
$Work = Join-Path $env:USERPROFILE 'cactus-pc'
$Env = Join-Path $Work '.env.production'
$Port = 8091
New-Item -ItemType Directory -Force $Work | Out-Null

function Write-Step([string]$m) { Write-Host ("[{0}] {1}" -f (Get-Date -Format 'HH:mm:ss'), $m) -ForegroundColor Cyan }
function New-Hex([int]$bytes) { $b = New-Object byte[] $bytes; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b); -join ($b | ForEach-Object { $_.ToString('x2') }) }
function Set-EnvValue([string]$key, [string]$value) {
    $lines = [IO.File]::ReadAllLines($Env)
    $found = $false
    $lines = $lines | ForEach-Object { if ($_ -match "^$key=") { $found = $true; "$key=$value" } else { $_ } }
    if (-not $found) { $lines += "$key=$value" }
    [IO.File]::WriteAllLines($Env, [string[]]$lines)
}

if (-not (Test-Path $Env)) {
    Write-Step 'Creating .env.production with random secrets (not shown)'
    Copy-Item (Join-Path $Repo '.env.production.example') $Env
    icacls $Env /inheritance:r /grant:r "$($env:USERNAME):F" | Out-Null
    $kb = New-Object byte[] 32; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($kb)
    Set-EnvValue 'APP_ENV' 'production'
    Set-EnvValue 'APP_DEBUG' 'false'
    Set-EnvValue 'APP_KEY' ('base64:' + [Convert]::ToBase64String($kb))
    Set-EnvValue 'DB_PASSWORD' (New-Hex 24)
    Set-EnvValue 'DB_ROOT_PASSWORD' (New-Hex 24)
    Set-EnvValue 'REDIS_PASSWORD' (New-Hex 24)
    Set-EnvValue 'SOURCING_API_TOKEN' (New-Hex 32)
    Set-EnvValue 'TELEGRAM_WEBHOOK_SECRET' (New-Hex 32)
    # Secure cookie follows the request: https through the tunnel, plain http on localhost both work.
    Set-EnvValue 'SESSION_SECURE_COOKIE' ''
}

Write-Step 'Waiting for Docker Desktop'
if (-not (Get-Process 'Docker Desktop' -ErrorAction SilentlyContinue)) { Start-Process 'C:\Program Files\Docker\Docker\Docker Desktop.exe' }
$ok = $false
for ($i = 0; $i -lt 60; $i++) { docker version --format '{{.Server.Version}}' 2>$null | Out-Null; if ($LASTEXITCODE -eq 0) { $ok = $true; break }; Start-Sleep 5 }
if (-not $ok) { throw 'Docker Desktop did not start' }
docker image inspect cactus-shop:latest 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    Write-Step 'Building the cactus-shop:latest image (first time, a few minutes)'
    docker build -f (Join-Path $Repo 'docker\prod\Dockerfile') -t cactus-shop:latest $Repo
    if ($LASTEXITCODE -ne 0) { throw 'image build failed' }
}

if ($LocalOnly) {
    # Local only: no tunnel, nothing public. Stop a tunnel this script started earlier, if any.
    $pidFile = Join-Path $Work 'cloudflared.pid'
    if (Test-Path $pidFile) {
        $old = Get-Process -Id ([int](Get-Content $pidFile)) -ErrorAction SilentlyContinue
        if ($old -and $old.ProcessName -eq 'cloudflared') { Stop-Process -Id $old.Id -Force }
        Remove-Item $pidFile
    }
    $url = "http://localhost:$Port"
} else {
Write-Step 'Starting Cloudflare quick tunnel'
$cf =(Get-Command cloudflared -ErrorAction SilentlyContinue).Source
if (-not $cf) { $cf = @("$env:ProgramFiles\cloudflared\cloudflared.exe", "${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1 }
if (-not $cf) { throw 'cloudflared not found - install it: winget install --id Cloudflare.cloudflared' }
$pidFile = Join-Path $Work 'cloudflared.pid'
if (Test-Path $pidFile) {
    $old = Get-Process -Id ([int](Get-Content $pidFile)) -ErrorAction SilentlyContinue
    if ($old -and $old.ProcessName -eq 'cloudflared') { Stop-Process -Id $old.Id -Force }
}
$cfLog = Join-Path $Work 'cloudflared.log'
Remove-Item $cfLog -ErrorAction SilentlyContinue
$p = Start-Process $cf -WindowStyle Hidden -PassThru -ArgumentList 'tunnel', '--no-autoupdate', '--url', "http://localhost:$Port", '--logfile', $cfLog
Set-Content $pidFile $p.Id
$url = $null
for ($i = 0; $i -lt 60 -and -not $url; $i++) {
    Start-Sleep 2
    if (Test-Path $cfLog) { $m = Select-String -Path $cfLog -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -First 1; if ($m) { $url = $m.Matches[0].Value } }
}
if (-not $url) { throw "No tunnel URL - see $cfLog" }
}
Set-EnvValue 'APP_URL' $url
Set-EnvValue 'APP_DOMAIN' ($url -replace '^https://', '')
Set-EnvValue 'GOOGLE_REDIRECT_URI' "$url/auth/google/callback"

Write-Step 'Starting the ERP (migrations + seeders run in the app container)'
$compose = @('compose', '-p', 'cactus-pc', '--project-directory', $Work,
    '-f', (Join-Path $Repo 'docker-compose.micro.yml'), '-f', (Join-Path $Repo 'deploy\pc\compose.pc.yml'), '--env-file', $Env)
& docker @compose up -d --remove-orphans
if ($LASTEXITCODE -ne 0) { throw 'docker compose up failed' }

Write-Step 'Waiting for the app to be healthy'
for ($i = 0; $i -lt 60; $i++) {
    $h = docker inspect -f '{{.State.Health.Status}}' cactus-pc-app-1 2>$null
    if ($h -eq 'healthy') { break }
    Start-Sleep 5
}
$code = 0
for ($i = 0; $i -lt 20; $i++) {
    try { $code = (Invoke-WebRequest "$url/admin/login" -UseBasicParsing -TimeoutSec 20).StatusCode } catch { $code = 0 }
    if ($code -eq 200) { break }
    Start-Sleep 5
}
Set-Content (Join-Path $Work 'PUBLIC-URL.txt') "$url/admin"

# Telegram: once the owner switched the bot to the ERP (set-secrets.ps1 leaves a TELEGRAM-ON marker), point the
# webhook at the new tunnel link every time. Never on -LocalOnly (Telegram cannot reach localhost).
if (-not $LocalOnly -and (Test-Path (Join-Path $Work 'TELEGRAM-ON')) -and (Select-String -Path $Env -Pattern '^TELEGRAM_BOT_TOKEN=.+' -Quiet)) {
    $tg = & docker @compose exec -T app php artisan telegram:webhook on 2>&1 | Out-String
    Write-Host ("Telegram webhook -> $url/telegram/webhook : " + $(if ($tg -match '"ok":\s*true') { 'ok' } else { "FAILED`n$tg" })) -ForegroundColor Green
}
Write-Host ''
Write-Host "Local:   http://localhost:$Port/admin" -ForegroundColor Green
if ($LocalOnly) { Write-Host "Check:   /admin/login -> $code (local only, nothing public)" -ForegroundColor Green }
else { Write-Host "Public:  $url/admin   (check: $code)" -ForegroundColor Green }
Write-Host "Admin:   docker $($compose -join ' ') exec app php artisan shop:admin" -ForegroundColor Yellow
