# Live view of both Oracle retriers (A1 ARM + AMD micro). Read-only: changes nothing. Close the window to stop.
#   powershell -ExecutionPolicy Bypass -File deploy\oracle\watch-progress.ps1
$Dir = Split-Path -Parent $MyInvocation.MyCommand.Path
$Host.UI.RawUI.WindowTitle = 'Cactus ERP - Oracle server progress'
$jobs = @(
    @{ Name = 'A1 ARM (4 OCPU / 24 GB)'; Log = 'launch-a1.log';    Ok = 'A1-SUCCESS.txt';    Proc = 'launch-a1.ps1' },
    @{ Name = 'AMD micro (1 GB)';        Log = 'launch-micro.log'; Ok = 'MICRO-SUCCESS.txt'; Proc = 'launch-micro.ps1' }
)
while ($true) {
    $procs = Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Select-Object -ExpandProperty CommandLine
    Clear-Host
    Write-Host ("Cactus ERP - Oracle server  |  {0}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')) -ForegroundColor Cyan
    Write-Host 'Server ရအောင် PC က ဆက်ကြိုးစားနေပါတယ်။ PC ကို ဖွင့်ထားပါ (Sleep မကျပါစေနဲ့)။' -ForegroundColor Gray
    foreach ($j in $jobs) {
        $log = Join-Path $Dir $j.Log
        $lines = if (Test-Path $log) { Get-Content $log } else { @() }
        $start = 0
        for ($i = $lines.Count - 1; $i -ge 0; $i--) { if ($lines[$i] -match 'Started\.') { $start = $i; break } }
        $run = if ($lines.Count) { $lines[$start..($lines.Count - 1)] } else { @() }
        $tries = @($run | Where-Object { $_ -match 'attempt \d+:' }).Count
        $running = [bool]($procs | Where-Object { $_ -like "*$($j.Proc)*" })
        Write-Host ''
        Write-Host ("== {0}" -f $j.Name) -ForegroundColor Yellow
        if (Test-Path (Join-Path $Dir $j.Ok)) {
            Write-Host '   ရပါပြီ! SERVER CREATED' -ForegroundColor Green
            Get-Content (Join-Path $Dir $j.Ok) | ForEach-Object { Write-Host "   $_" -ForegroundColor Green }
        }
        Write-Host ("   Status: {0}   |   tries this run: {1}" -f $(if ($running) { 'RUNNING (ကြိုးစားနေဆဲ)' } else { 'STOPPED' }), $tries) -ForegroundColor $(if ($running) { 'Green' } else { 'Red' })
        $lines | Select-Object -Last 4 | ForEach-Object { Write-Host "   $_" }
    }
    Write-Host ''
    Write-Host 'Updates every 15 s. Closing this window does not stop the retriers.' -ForegroundColor DarkGray
    Start-Sleep -Seconds 15
}
