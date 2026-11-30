# Fires N transfer raises in parallel for overlapping workers and checks that
# each worker ends up in at most one open transfer.
#
# Usage (from the project root, on a freshly seeded database):
#   powershell -ExecutionPolicy Bypass -File tests\race\race.ps1
#   php spark migrate:refresh -f; php spark db:seed DatabaseSeeder   # reset afterwards
#
# Every request asks for 3 of the same 6 Hartland II masons, in a rotating window.
# 6 workers / 3 per request means at most 2 requests can succeed (two disjoint
# windows); all others must get 409 WORKERS_LOCKED. Checked per worker in the DB.

param(
    [int]$Requests = 20,
    [string]$Php = 'C:\xampp\php\php.exe'
)

$root    = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$workers = 10210..10215 | ForEach-Object { "W-$_" }

$procs = for ($i = 0; $i -lt $Requests; $i++) {
    $pick = @($workers[$i % 6], $workers[($i + 1) % 6], $workers[($i + 2) % 6]) -join ','
    $out  = Join-Path $env:TEMP "mrp-race-$i.txt"
    Start-Process -FilePath $Php -ArgumentList @('spark', 'mrp:raise', '2026-W49', 'HTL2', 'ELW', 'Mason', $pick) `
        -WorkingDirectory $root -RedirectStandardOutput $out -NoNewWindow -PassThru
}
$procs | Wait-Process

$results = for ($i = 0; $i -lt $Requests; $i++) {
    $file = Join-Path $env:TEMP "mrp-race-$i.txt"
    $line = Get-Content $file | Where-Object { $_ -like '{*' } | Select-Object -Last 1
    Remove-Item $file -ErrorAction SilentlyContinue
    $line | ConvertFrom-Json
}

$ok = @($results | Where-Object { $_.ok })
"Requests: $Requests   Created: $($ok.Count)   Refused: $($Requests - $ok.Count)"
$results | Group-Object { if ($_.ok) { 'created' } else { "$($_.status) $($_.error)" } } | ForEach-Object { "  $($_.Name): $($_.Count)" }

# Ask the database: any worker held twice?
$sql = "SELECT w.code, COUNT(*) AS holds FROM transfer_workers tw JOIN workers w ON w.id = tw.worker_id " +
       "WHERE tw.active_worker_id IS NOT NULL AND w.code IN ('" + ($workers -join "','") + "') GROUP BY w.code"
$rows = & 'C:\xampp\mysql\bin\mysql.exe' -u root c360_mrp -N -e $sql
"Open holds per worker:"
$rows | ForEach-Object { "  $_" }
$double = $rows | Where-Object { [int]($_ -split "\s+")[1] -gt 1 }
if ($double) { "FAIL: a worker is held more than once"; exit 1 } else { "PASS: no worker is held more than once" }
