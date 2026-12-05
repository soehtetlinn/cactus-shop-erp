# Shared helpers for the deploy\pc scripts (dot-source it). Nothing secret in here.
$Repo = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$Work = Join-Path $env:USERPROFILE 'cactus-pc'
$EnvFile = Join-Path $Work '.env.production'
$Compose = @('compose', '-p', 'cactus-pc', '--project-directory', $Work,
    '-f', (Join-Path $Repo 'docker-compose.micro.yml'), '-f', (Join-Path $Repo 'deploy\pc\compose.pc.yml'), '--env-file', $EnvFile)

function Get-EnvValue([string]$key) {
    foreach ($l in [IO.File]::ReadAllLines($EnvFile)) { if ($l -match "^$([regex]::Escape($key))=(.*)$") { return $Matches[1].Trim().Trim('"') } }
    return ''
}

# Writes KEY=VALUE as UTF-8 WITHOUT a BOM (a BOM once broke a password).
function Set-EnvValue([string]$key, [string]$value) {
    $lines = [Collections.Generic.List[string]]::new([IO.File]::ReadAllLines($EnvFile))
    $i = $lines.FindIndex({ param($l) $l -match "^$([regex]::Escape($key))=" })
    if ($i -ge 0) { $lines[$i] = "$key=$value" } else { $lines.Add("$key=$value") }
    [IO.File]::WriteAllLines($EnvFile, $lines.ToArray(), (New-Object Text.UTF8Encoding $false))
}

function New-Hex([int]$bytes) {
    $b = New-Object byte[] $bytes; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    -join ($b | ForEach-Object { $_.ToString('x2') })
}

function Wait-AppHealthy {
    for ($i = 0; $i -lt 60; $i++) {
        if ((docker inspect -f '{{.State.Health.Status}}' cactus-pc-app-1 2>$null) -eq 'healthy') { return $true }
        Start-Sleep 5
    }
    return $false
}

# Calls the Bot API with the token from .env.production (token never printed).
function Invoke-TelegramApi([string]$method, [hashtable]$params = @{}) {
    $token = Get-EnvValue 'TELEGRAM_BOT_TOKEN'
    if (-not $token) { throw 'TELEGRAM_BOT_TOKEN is empty - run deploy\pc\set-secrets.ps1' }
    $body = $params | ConvertTo-Json -Depth 5 -Compress
    Invoke-RestMethod -Method Post -Uri "https://api.telegram.org/bot$token/$method" -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes($body))
}
