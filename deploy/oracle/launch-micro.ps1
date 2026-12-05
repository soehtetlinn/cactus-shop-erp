# Creates the Always Free AMD micro VM "cactus-micro" (VM.Standard.E2.1.Micro only: 1 OCPU, 1 GB, x86_64).
# Ubuntu 24.04 Minimal (newest), 50 GB boot volume at the default 10 VPU, public IP, no extra volumes.
# Uses the same deploy\oracle\oci-launch.env as launch-a1.ps1 (compartment, AD, subnet, SSH key).
# The name is NOT "cactus-erp", so a running launch-a1.ps1 is not stopped by it.
# Exits without launching if a non-terminated cactus-micro already exists. Retries "Out of host capacity" /
# 429 up to 5 times (about 15 min), then gives up.
#   powershell -ExecutionPolicy Bypass -File deploy\oracle\launch-micro.ps1
$ErrorActionPreference = 'Continue'
$env:SUPPRESS_LABEL_WARNING = 'True'
$Dir = Split-Path -Parent $MyInvocation.MyCommand.Path
$Name = 'cactus-micro'
$Shape = 'VM.Standard.E2.1.Micro'

$Oci = (Get-Command oci -ErrorAction SilentlyContinue).Source
if (-not $Oci) { $Oci = Join-Path $env:USERPROFILE '.oci\cli-venv\Scripts\oci.exe' }
$cfg = @{}
Get-Content (Join-Path $Dir 'oci-launch.env') | Where-Object { $_ -match '^\s*([A-Z_]+)\s*=(.*)$' } | ForEach-Object { $cfg[$Matches[1]] = $Matches[2].Trim() }

function Invoke-Json([string[]]$OciArgs) {
    $text = (& $Oci @OciArgs 2>&1 | ForEach-Object { "$_" }) -join "`n"
    $i = $text.IndexOf('{')
    return @{ Text = $text; Json = $(if ($i -ge 0) { try { $text.Substring($i) | ConvertFrom-Json } catch { $null } }) }
}

$list = Invoke-Json @('compute', 'instance', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--all', '--output', 'json')
$live = @($list.Json.data | Where-Object { $_.'display-name' -eq $Name -and $_.'lifecycle-state' -notin @('TERMINATED', 'TERMINATING') })
if ($live.Count) { Write-Host "STOP: $Name already exists ($($live[0].'lifecycle-state')): $($live[0].id)"; exit 0 }

$shapes = Invoke-Json @('compute', 'shape', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--availability-domain', $cfg['AVAILABILITY_DOMAIN'], '--all', '--output', 'json')
if (-not ($shapes.Json.data | Where-Object shape -eq $Shape)) { Write-Host "STOP: $Shape is not offered in $($cfg['AVAILABILITY_DOMAIN'])"; exit 1 }

$imgs = Invoke-Json @('compute', 'image', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--operating-system', 'Canonical Ubuntu',
    '--operating-system-version', '24.04 Minimal', '--shape', $Shape, '--sort-by', 'TIMECREATED', '--sort-order', 'DESC', '--all', '--output', 'json')
$image = @($imgs.Json.data)[0]
if (-not $image) {
    $imgs = Invoke-Json @('compute', 'image', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--operating-system', 'Canonical Ubuntu',
        '--operating-system-version', '24.04', '--shape', $Shape, '--sort-by', 'TIMECREATED', '--sort-order', 'DESC', '--all', '--output', 'json')
    $image = @($imgs.Json.data)[0]
}
if (-not $image) { Write-Host 'STOP: no Ubuntu 24.04 x86_64 image found'; exit 1 }
Write-Host "Image: $($image.'display-name')"

for ($try = 1; $try -le 5; $try++) {
    Write-Host "[$(Get-Date -Format HH:mm:ss)] launch $try/5: $Shape"
    $r = Invoke-Json @('compute', 'instance', 'launch',
        '--compartment-id', $cfg['COMPARTMENT_OCID'], '--availability-domain', $cfg['AVAILABILITY_DOMAIN'],
        '--shape', $Shape, '--subnet-id', $cfg['SUBNET_OCID'], '--assign-public-ip', 'true',
        '--image-id', $image.id, '--boot-volume-size-in-gbs', '50', '--display-name', $Name,
        '--ssh-authorized-keys-file', $cfg['SSH_PUBLIC_KEY_PATH'],
        '--wait-for-state', 'RUNNING', '--max-wait-seconds', '600', '--output', 'json')
    if ($r.Text -match '(ocid1\.instance[^"\s]+)') {
        $id = $Matches[1]
        $ip = (Invoke-Json @('compute', 'instance', 'list-vnics', '--instance-id', $id, '--output', 'json')).Json.data[0].'public-ip'
        Write-Host "SUCCESS: $Name $id"
        Write-Host "Public IP: $ip"
        Write-Host "ssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@$ip"
        exit 0
    }
    if ($r.Text -notmatch '(?i)out of host capacity|TooManyRequests|"status": *429') { Write-Host "STOP: launch failed:`n$($r.Text)"; exit 1 }
    Write-Host '  no capacity / throttled - waiting 180s'
    if ($try -lt 5) { Start-Sleep -Seconds 180 }
}
Write-Host 'STOP: still no capacity after 5 tries'
exit 1
