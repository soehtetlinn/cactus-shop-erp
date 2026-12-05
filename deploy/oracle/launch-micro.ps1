# Keeps trying to create the Always Free AMD micro VM "cactus-micro" until Oracle has capacity.
# VM.Standard.E2.1.Micro only (1 OCPU, 1 GB, x86_64), newest Ubuntu 24.04 Minimal, 50 GB boot volume at the
# default 10 VPU, public IP, no extra volumes. Same deploy\oracle\oci-launch.env as launch-a1.ps1.
#  - The name is NOT "cactus-erp", so a running launch-a1.ps1 is not stopped by it.
#  - Before EVERY attempt it exits if a non-terminated "cactus-micro" exists. Stops for good after the first success
#    and writes deploy\oracle\MICRO-SUCCESS.txt (git-ignored).
#  - Retried: "Out of host capacity" / InternalError 500 (random 180-300 s), 429 (wait doubles 240 s .. 15 min),
#    network timeouts and other 5xx (5 min; stops after 20 in a row). Anything else stops with the reason in the log.
#  - -AutoDeploy: after success runs deploy\micro\auto-deploy.sh (Git Bash) and appends its output to the log.
# Run in background:
#   Start-Process powershell -WindowStyle Hidden -ArgumentList '-ExecutionPolicy','Bypass','-File','deploy\oracle\launch-micro.ps1','-LogFile','deploy\oracle\launch-micro.log','-AutoDeploy'
param([string]$LogFile = '', [switch]$AutoDeploy)

$ErrorActionPreference = 'Continue'
$env:SUPPRESS_LABEL_WARNING = 'True'
$Dir = Split-Path -Parent $MyInvocation.MyCommand.Path
$Repo = Split-Path -Parent (Split-Path -Parent $Dir)
$Name = 'cactus-micro'
$Shape = 'VM.Standard.E2.1.Micro'
$SuccessFile = Join-Path $Dir 'MICRO-SUCCESS.txt'
if ($LogFile -and -not [System.IO.Path]::IsPathRooted($LogFile)) { $LogFile = Join-Path (Get-Location) $LogFile }

function Write-Log([string]$msg) {
    $line = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg
    Write-Host $line
    if ($LogFile) { Add-Content -Path $LogFile -Value $line -Encoding UTF8 }
}

$Oci = (Get-Command oci -ErrorAction SilentlyContinue).Source
if (-not $Oci) { $Oci = Join-Path $env:USERPROFILE '.oci\cli-venv\Scripts\oci.exe' }
if (-not (Test-Path $Oci)) { Write-Log 'STOP: OCI CLI not found'; exit 1 }
$cfg = @{}
Get-Content (Join-Path $Dir 'oci-launch.env') | Where-Object { $_ -match '^\s*([A-Z_]+)\s*=(.*)$' } | ForEach-Object { $cfg[$Matches[1]] = $Matches[2].Trim() }

function Invoke-Oci([string[]]$OciArgs) {
    $text = (& $Oci @OciArgs 2>&1 | ForEach-Object { "$_" }) -join "`n"
    $code = $LASTEXITCODE
    $i = $text.IndexOf('{')
    $json = $null
    if ($i -ge 0) { try { $json = $text.Substring($i) | ConvertFrom-Json } catch { } }
    return @{ Code = $code; Text = $text; Json = $json }
}

function Assert-NoInstance {
    $list = Invoke-Oci @('compute', 'instance', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--all', '--output', 'json')
    if ($list.Code -ne 0) { return $false }   # listing failed (network): treated like a network error by the caller
    $live = @($list.Json.data | Where-Object { $_.'display-name' -eq $Name -and $_.'lifecycle-state' -notin @('TERMINATED', 'TERMINATING') })
    if ($live.Count) { Write-Log "STOP: $Name already exists ($($live[0].'lifecycle-state')): $($live[0].id). Nothing launched."; exit 0 }
    return $true
}

function Get-Image {
    foreach ($ver in '24.04 Minimal', '24.04') {
        $imgs = Invoke-Oci @('compute', 'image', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--operating-system', 'Canonical Ubuntu',
            '--operating-system-version', $ver, '--shape', $Shape, '--sort-by', 'TIMECREATED', '--sort-order', 'DESC', '--all', '--output', 'json')
        $img = @($imgs.Json.data)[0]
        if ($img) { return $img }
    }
    return $null
}

$NetRx = '(?i)ConnectTimeout|ReadTimeout|timed out|Connection ?Error|connection (reset|refused|aborted)|RemoteDisconnected|NewConnectionError|Name ?Resolution|getaddrinfo|Failed to resolve|Max retries exceeded|SSLError|"status": *5\d\d|InternalError|ServiceUnavailable|Bad ?Gateway|Gateway ?Timeout'

$image = $null
$attempt = 0
$throttleWait = 0
$netErrors = 0
Write-Log "Started. Shape $Shape only, AD $($cfg['AVAILABILITY_DOMAIN']), AutoDeploy=$([bool]$AutoDeploy)."

while ($true) {
    if (-not (Assert-NoInstance) -or -not ($image = $(if ($image) { $image } else { Get-Image }))) {
        $netErrors++
        if ($netErrors -ge 20) { Write-Log 'STOP: 20 network errors in a row (list/image)'; exit 1 }
        Write-Log "  could not list instances/images ($netErrors in a row) - waiting 300s"
        Start-Sleep -Seconds 300
        continue
    }
    $attempt++
    Write-Log "attempt ${attempt}: $Shape ($($image.'display-name'))"
    $r = Invoke-Oci @('compute', 'instance', 'launch',
        '--compartment-id', $cfg['COMPARTMENT_OCID'], '--availability-domain', $cfg['AVAILABILITY_DOMAIN'],
        '--shape', $Shape, '--subnet-id', $cfg['SUBNET_OCID'], '--assign-public-ip', 'true',
        '--image-id', $image.id, '--boot-volume-size-in-gbs', '50', '--display-name', $Name,
        '--ssh-authorized-keys-file', $cfg['SSH_PUBLIC_KEY_PATH'],
        '--wait-for-state', 'RUNNING', '--max-wait-seconds', '900', '--output', 'json')

    if ($r.Text -match '(ocid1\.instance[^"\s]+)') { $id = $Matches[1]; break }

    if ($r.Text -match '(?i)TooManyRequests|"status": *429') {
        $netErrors = 0
        $throttleWait = if ($throttleWait -eq 0) { 240 } else { [Math]::Min(900, $throttleWait * 2) }
        Write-Log "  429 TooManyRequests - waiting ${throttleWait}s"
        Start-Sleep -Seconds $throttleWait
        continue
    }
    if ($r.Text -match '(?i)out of host capacity') {
        $throttleWait = 0
        $netErrors = 0
        $wait = Get-Random -Minimum 180 -Maximum 301
        Write-Log "  Out of host capacity - waiting ${wait}s"
        Start-Sleep -Seconds $wait
        continue
    }
    if ($r.Text -match $NetRx) {
        $netErrors++
        $first = ($r.Text -split "`n" | Where-Object { $_.Trim() } | Select-Object -First 1)
        if ($netErrors -ge 20) { Write-Log "STOP: 20 network/5xx errors in a row. Last: $first"; exit 1 }
        Write-Log "  network/5xx error ($netErrors in a row): $first - waiting 300s"
        Start-Sleep -Seconds 300
        continue
    }
    Write-Log "STOP: launch failed with an error that retrying will not fix:`n$($r.Text)"
    exit 1
}

$ip = ''
for ($i = 0; $i -lt 10 -and -not $ip; $i++) {
    $ip = (Invoke-Oci @('compute', 'instance', 'list-vnics', '--instance-id', $id, '--output', 'json')).Json.data[0].'public-ip'
    if (-not $ip) { Start-Sleep -Seconds 15 }
}
Write-Log "SUCCESS: created $Name. Instance $id. Public IP $ip"
Write-Log "SSH:  ssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@$ip"
$domain = 'erp.' + ($ip -replace '\.', '-') + '.sslip.io'
[System.IO.File]::WriteAllText($SuccessFile, "Created $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')`r`nInstance: $id`r`nPublic IP: $ip`r`nURL: https://$domain/admin`r`nssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@$ip`r`n")

if (-not $AutoDeploy) { exit 0 }
if (-not $ip) { Write-Log 'STOP: no public IP found - deploy by hand'; exit 1 }

$bash = 'C:\Program Files\Git\bin\bash.exe'
if (-not (Test-Path $bash)) { Write-Log 'STOP: Git Bash not found - run deploy/micro/auto-deploy.sh by hand'; exit 1 }
Write-Log "AUTO-DEPLOY: bash deploy/micro/auto-deploy.sh $ip"
Push-Location $Repo
& $bash -lc "cd '$($Repo -replace '\\','/')' && bash deploy/micro/auto-deploy.sh $ip" 2>&1 | ForEach-Object { Write-Log "  $_" }
$code = $LASTEXITCODE
Pop-Location
if ($code -eq 0) {
    Write-Log "DEPLOYED: https://$domain/admin"
    Add-Content -Path $SuccessFile -Value "Deployed: https://$domain/admin"
} else {
    Write-Log "STOP: auto-deploy failed (exit $code) - see the lines above; finish by hand"
    Add-Content -Path $SuccessFile -Value "Auto-deploy FAILED (exit $code), see launch-micro.log"
}
exit $code
