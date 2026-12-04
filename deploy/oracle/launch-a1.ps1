# Keeps trying to create the Always Free Ampere A1 VM "cactus-erp" until Oracle has capacity.
# Only VM.Standard.A1.Flex (4 OCPU/24 GB, then 2/12, then 1/6) - never any other shape or paid option.
#  - Before EVERY attempt it lists instances and exits if any "cactus-erp" exists that is not terminated,
#    so there can never be two. It stops for good after the first success.
#  - Retried: "Out of host capacity" (random 120-300 s wait), 429 / TooManyRequests (wait doubles up to 15 min),
#    network/transport failures and HTTP 5xx (5 min wait; stops after 20 in a row).
#  - Any other error (auth, quota/limit, invalid parameter, ...) stops the script with the reason in the log.
#  - On success the IP and ssh command also go to deploy\oracle\A1-SUCCESS.txt (git-ignored).
# Needs: OCI CLI configured (~/.oci/config) and deploy\oracle\oci-launch.env (copy the .example).
# Run in a window:     powershell -ExecutionPolicy Bypass -File deploy\oracle\launch-a1.ps1
# Run in background:   Start-Process powershell -WindowStyle Hidden -ArgumentList '-ExecutionPolicy','Bypass','-File','deploy\oracle\launch-a1.ps1','-LogFile','deploy\oracle\launch-a1.log'
param([string]$LogFile = '')

$ErrorActionPreference = 'Continue'
$env:SUPPRESS_LABEL_WARNING = 'True'

$Dir = Split-Path -Parent $MyInvocation.MyCommand.Path
$EnvFile = Join-Path $Dir 'oci-launch.env'
$UserData = Join-Path $Dir 'cloud-init.yaml'
$Name = 'cactus-erp'
$Shape = 'VM.Standard.A1.Flex'
$Configs = @('{"ocpus":4,"memoryInGBs":24}', '{"ocpus":2,"memoryInGBs":12}', '{"ocpus":1,"memoryInGBs":6}')
if ($LogFile -and -not [System.IO.Path]::IsPathRooted($LogFile)) { $LogFile = Join-Path (Get-Location) $LogFile }

function Write-Log([string]$msg) {
    $line = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg
    Write-Host $line
    if ($LogFile) { Add-Content -Path $LogFile -Value $line -Encoding UTF8 }
}

if (-not (Test-Path $EnvFile)) { Write-Log "STOP: missing $EnvFile - copy oci-launch.env.example and fill it in."; exit 1 }

# OCI CLI: on PATH, or the isolated venv at ~\.oci\cli-venv
$Oci = (Get-Command oci -ErrorAction SilentlyContinue).Source
if (-not $Oci) {
    $venvOci = Join-Path $env:USERPROFILE '.oci\cli-venv\Scripts\oci.exe'
    if (Test-Path $venvOci) { $Oci = $venvOci }
}
if (-not $Oci) { Write-Log 'STOP: OCI CLI not found - see README-oracle.md'; exit 1 }

$cfg = @{}
foreach ($line in Get-Content $EnvFile) {
    $t = $line.Trim()
    if ($t -eq '' -or $t.StartsWith('#') -or -not $t.Contains('=')) { continue }
    $i = $t.IndexOf('=')
    $cfg[$t.Substring(0, $i).Trim()] = $t.Substring($i + 1).Trim()
}
foreach ($k in 'COMPARTMENT_OCID', 'SUBNET_OCID', 'IMAGE_OCID', 'AVAILABILITY_DOMAIN', 'SSH_PUBLIC_KEY_PATH') {
    if (-not $cfg[$k] -or $cfg[$k] -like '*REPLACE_ME*') { Write-Log "STOP: set $k in $EnvFile"; exit 1 }
}
$OciProfile = if ($cfg['OCI_PROFILE']) { $cfg['OCI_PROFILE'] } else { 'DEFAULT' }
if (-not (Test-Path $cfg['SSH_PUBLIC_KEY_PATH'])) { Write-Log "STOP: SSH public key not found: $($cfg['SSH_PUBLIC_KEY_PATH'])"; exit 1 }

function Invoke-Oci([string[]]$OciArgs) {
    $text = (& $Oci --profile $OciProfile @OciArgs 2>&1 | ForEach-Object { "$_" }) -join "`n"
    return @{ Code = $LASTEXITCODE; Text = $text }
}

function Get-Json([string]$text) {
    $start = $text.IndexOf('{')
    if ($start -lt 0) { return $null }
    return $text.Substring($start) | ConvertFrom-Json
}

# Exits if a cactus-erp instance already exists (anything except TERMINATED / TERMINATING).
function Assert-NoInstance {
    $list = Invoke-Oci @('compute', 'instance', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--all', '--output', 'json')
    if ($list.Code -ne 0) { Write-Log "STOP: could not list instances:`n$($list.Text)"; exit 1 }
    $json = Get-Json $list.Text
    if ($json) {
        $live = @($json.data | Where-Object { $_.'display-name' -eq $Name -and $_.'lifecycle-state' -notin @('TERMINATED', 'TERMINATING') })
        if ($live.Count -gt 0) {
            Write-Log "STOP: '$Name' already exists ($($live[0].'lifecycle-state')): $($live[0].id). Nothing launched."
            exit 0
        }
    }
}

$shapeFile = Join-Path $env:TEMP 'cactus-a1-shape.json'
$attempt = 0
$throttleWait = 0
$netErrors = 0
$SuccessFile = Join-Path $Dir 'A1-SUCCESS.txt'
Write-Log "Started. Shape $Shape only, AD $($cfg['AVAILABILITY_DOMAIN'])."

while ($true) {
    foreach ($shapeCfg in $Configs) {
        Assert-NoInstance
        $attempt++
        Write-Log "attempt ${attempt}: $Shape $shapeCfg"

        # JSON through a file: Windows PowerShell mangles double quotes in native arguments.
        [System.IO.File]::WriteAllText($shapeFile, $shapeCfg)
        $r = Invoke-Oci @('compute', 'instance', 'launch',
            '--compartment-id', $cfg['COMPARTMENT_OCID'],
            '--availability-domain', $cfg['AVAILABILITY_DOMAIN'],
            '--shape', $Shape, '--shape-config', ('file://' + $shapeFile),
            '--subnet-id', $cfg['SUBNET_OCID'], '--assign-public-ip', 'true',
            '--image-id', $cfg['IMAGE_OCID'], '--boot-volume-size-in-gbs', '100',
            '--display-name', $Name,
            '--ssh-authorized-keys-file', $cfg['SSH_PUBLIC_KEY_PATH'],
            '--user-data-file', $UserData,
            '--wait-for-state', 'RUNNING', '--max-wait-seconds', '900',
            '--output', 'json')

        if ($r.Text -match '(ocid1\.instance[^"\s]+)') {
            $id = $Matches[1]
            $ip = ''
            $vnic = Get-Json (Invoke-Oci @('compute', 'instance', 'list-vnics', '--instance-id', $id, '--output', 'json')).Text
            if ($vnic) { $ip = $vnic.data[0].'public-ip' }
            Write-Log "SUCCESS: created $Name ($shapeCfg). Instance $id. Public IP $ip"
            Write-Log "SSH (wait ~5 min for cloud-init):  ssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@$ip"
            $note = "Created $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') ($shapeCfg)`r`nInstance: $id`r`nPublic IP: $ip`r`nssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@$ip`r`n"
            [System.IO.File]::WriteAllText($SuccessFile, $note)
            exit 0
        }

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
            $wait = Get-Random -Minimum 120 -Maximum 301
            Write-Log "  Out of host capacity - waiting ${wait}s"
            Start-Sleep -Seconds $wait
            continue
        }

        # Network / transport failures and HTTP 5xx: wait 5 min. The instance check at the top of the
        # next attempt catches a timed-out request that did create the server.
        if ($r.Text -match '(?i)ConnectTimeout|ReadTimeout|timed out|Connection ?Error|connection (reset|refused|aborted)|RemoteDisconnected|NewConnectionError|Name ?Resolution|getaddrinfo|Failed to resolve|Max retries exceeded|SSLError|"status": *5\d\d|InternalError|ServiceUnavailable|Bad ?Gateway|Gateway ?Timeout') {
            $netErrors++
            $first = ($r.Text -split "`n" | Where-Object { $_.Trim() } | Select-Object -First 1)
            if ($netErrors -ge 20) {
                Write-Log "STOP: 20 network/5xx errors in a row. Last: $first"
                exit 1
            }
            Write-Log "  network/5xx error ($netErrors in a row): $first - waiting 300s"
            Start-Sleep -Seconds 300
            continue
        }

        Write-Log "STOP: launch failed with an error that retrying will not fix:`n$($r.Text)"
        exit 1
    }
}
