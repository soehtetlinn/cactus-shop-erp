# Imports the old Google Sheet into the PC ERP. In Google Sheets: File > Download > Microsoft Excel (.xlsx).
#   powershell -ExecutionPolicy Bypass -File deploy\pc\import-sheet.ps1 [path\to\file.xlsx]
# Without a path it takes the newest .xlsx in Downloads whose name contains "Stock" (not the template).
# Shows a dry run first and asks before saving. Safe to run again (rows already imported are skipped).
param([string]$File = '')
$ErrorActionPreference = 'Continue'
. (Join-Path $PSScriptRoot 'pc-common.ps1')
if (-not $File) {
    $f = Get-ChildItem (Join-Path $env:USERPROFILE 'Downloads') -Filter '*.xlsx' |
        Where-Object { $_.Name -match 'stock' -and $_.Name -notmatch 'template' } | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $f) { Write-Host 'No Stock*.xlsx in Downloads. Google Sheet > File > Download > .xlsx, then run again.' -ForegroundColor Red; exit 1 }
    $File = $f.FullName
}
Write-Host "File: $File" -ForegroundColor Cyan
docker cp $File cactus-pc-app-1:/tmp/sheet.xlsx | Out-Null
& docker @Compose exec -T app php artisan shop:import-sheet /tmp/sheet.xlsx --dry-run
if ((Read-Host 'Import for real? Type YES') -eq 'YES') { & docker @Compose exec -T app php artisan shop:import-sheet /tmp/sheet.xlsx }
docker exec -u root cactus-pc-app-1 rm -f /tmp/sheet.xlsx
