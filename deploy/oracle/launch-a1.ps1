# Keeps trying to create the Always Free Ampere A1 VM "cactus-erp" until Oracle has capacity.
# Only VM.Standard.A1.Flex (4 OCPU/24 GB, then 2/12, then 1/6). Stop any time with Ctrl+C.
# Needs: OCI CLI configured (~/.oci/config) and deploy\oracle\oci-launch.env (copy the .example).
# Run:  powershell -ExecutionPolicy Bypass -File deploy\oracle\launch-a1.ps1
$ErrorActionPreference = 'Continue'

$Dir = Split-Path -Parent $MyInvocation.MyCommand.Path
$EnvFile = Join-Path $Dir 'oci-launch.env'
$UserData = Join-Path $Dir 'cloud-init.yaml'
$Name = 'cactus-erp'
$Shape = 'VM.Standard.A1.Flex'
$Configs = @('{"ocpus":4,"memoryInGBs":24}', '{"ocpus":2,"memoryInGBs":12}', '{"ocpus":1,"memoryInGBs":6}')

if (-not (Test-Path $EnvFile)) { Write-Error "Missing $EnvFile - copy oci-launch.env.example and fill it in."; exit 1 }
# OCI CLI: on PATH, or the isolated venv at ~\.oci\cli-venv
$Oci = (Get-Command oci -ErrorAction SilentlyContinue).Source
if (-not $Oci) {
    $venvOci = Join-Path $env:USERPROFILE '.oci\cli-venv\Scripts\oci.exe'
    if (Test-Path $venvOci) { $Oci = $venvOci }
}
if (-not $Oci) { Write-Error 'OCI CLI not found - see README-oracle.md'; exit 1 }

$cfg = @{}
foreach ($line in Get-Content $EnvFile) {
    $t = $line.Trim()
    if ($t -eq '' -or $t.StartsWith('#') -or -not $t.Contains('=')) { continue }
    $i = $t.IndexOf('=')
    $cfg[$t.Substring(0, $i).Trim()] = $t.Substring($i + 1).Trim()
}
foreach ($k in 'COMPARTMENT_OCID', 'SUBNET_OCID', 'IMAGE_OCID', 'AVAILABILITY_DOMAIN', 'SSH_PUBLIC_KEY_PATH') {
    if (-not $cfg[$k] -or $cfg[$k] -like '*REPLACE_ME*') { Write-Error "Set $k in $EnvFile"; exit 1 }
}
$OciProfile = if ($cfg['OCI_PROFILE']) { $cfg['OCI_PROFILE'] } else { 'DEFAULT' }
if (-not (Test-Path $cfg['SSH_PUBLIC_KEY_PATH'])) { Write-Error "SSH public key not found: $($cfg['SSH_PUBLIC_KEY_PATH'])"; exit 1 }

function Invoke-Oci([string[]]$OciArgs) {
    $text = (& $Oci --profile $OciProfile @OciArgs 2>&1 | ForEach-Object { "$_" }) -join "`n"
    return @{ Code = $LASTEXITCODE; Text = $text }
}

Write-Host "Checking that no '$Name' instance exists yet..."
$list = Invoke-Oci @('compute', 'instance', 'list', '--compartment-id', $cfg['COMPARTMENT_OCID'], '--display-name', $Name, '--all', '--output', 'json')
if ($list.Code -ne 0) { Write-Host $list.Text; exit 1 }
if ($list.Text.Trim().StartsWith('{')) {
    $live = @(($list.Text | ConvertFrom-Json).data | Where-Object { $_.'lifecycle-state' -ne 'TERMINATED' })
    if ($live.Count -gt 0) {
        Write-Host "An instance named '$Name' already exists ($($live[0].'lifecycle-state')): $($live[0].id)"
        Write-Host 'Delete it in the console first, or just use it. Nothing was launched.'
        exit 1
    }
}

$attempt = 0
while ($true) {
    foreach ($shapeCfg in $Configs) {
        $attempt++
        Write-Host ("[{0}] attempt {1}: {2} {3}" -f (Get-Date -Format 'HH:mm:ss'), $attempt, $Shape, $shapeCfg)
        # Pass the JSON through a file: Windows PowerShell mangles double quotes in native arguments.
        $shapeFile = Join-Path $env:TEMP 'cactus-a1-shape.json'
        [System.IO.File]::WriteAllText($shapeFile, $shapeCfg)
        $shapeArg = 'file://' + $shapeFile
        $r = Invoke-Oci @('compute', 'instance', 'launch',
            '--compartment-id', $cfg['COMPARTMENT_OCID'],
            '--availability-domain', $cfg['AVAILABILITY_DOMAIN'],
            '--shape', $Shape, '--shape-config', $shapeArg,
            '--subnet-id', $cfg['SUBNET_OCID'], '--assign-public-ip', 'true',
            '--image-id', $cfg['IMAGE_OCID'], '--boot-volume-size-in-gbs', '100',
            '--display-name', $Name,
            '--ssh-authorized-keys-file', $cfg['SSH_PUBLIC_KEY_PATH'],
            '--user-data-file', $UserData,
            '--wait-for-state', 'RUNNING', '--max-wait-seconds', '900',
            '--output', 'json')

        if ($r.Code -eq 0 -and $r.Text -match '(ocid1\.instance[^"\s]+)') {
            $id = $Matches[1]
            $vnic = Invoke-Oci @('compute', 'instance', 'list-vnics', '--instance-id', $id, '--output', 'json')
            $ip = ''
            $jsonStart = $vnic.Text.IndexOf('{')
            if ($jsonStart -ge 0) { $ip = ($vnic.Text.Substring($jsonStart) | ConvertFrom-Json).data[0].'public-ip' }
            Write-Host ''
            Write-Host "Created $Name ($shapeCfg)" -ForegroundColor Green
            Write-Host "Instance:  $id"
            Write-Host "Public IP: $ip"
            Write-Host "SSH (wait ~5 min for cloud-init):  ssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@$ip"
            exit 0
        }

        if ($r.Text -match '(?i)out of host capacity|"status": *500|InternalError|TooManyRequests|"status": *429') {
            $wait = Get-Random -Minimum 60 -Maximum 181
            Write-Host "  no capacity / busy - waiting ${wait}s (Ctrl+C to stop)"
            Start-Sleep -Seconds $wait
            continue
        }

        Write-Host 'Launch failed with an error that retrying will not fix:' -ForegroundColor Red
        Write-Host $r.Text
        exit 1
    }
}
