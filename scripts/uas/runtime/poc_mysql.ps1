# Kendali instance MySQL PoC (127.0.0.1:3307). Hanya menyentuh proses yang command line-nya memuat poc-my.ini milik PoC.
param([ValidateSet('start','stop','status')][string]$Action)
$PocRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$Ini = Join-Path $PocRoot 'mysql\poc-my.ini'
$Bin = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin'
function Get-PocMysqld { Get-CimInstance Win32_Process -Filter "Name='mysqld.exe'" | Where-Object { $_.CommandLine -like "*$Ini*" } }
switch ($Action) {
  'start' {
    if (-not (Test-Path $Ini)) { throw "ini PoC tidak ada: $Ini" }
    if (Get-NetTCPConnection -State Listen -LocalPort 3307 -ErrorAction SilentlyContinue) { throw 'port 3307 sudah dipakai' }
    $mon = Start-Process -FilePath "$Bin\mysqld.exe" -ArgumentList "--defaults-file=`"$Ini`"" -WindowStyle Hidden -PassThru
    for ($i=0; $i -lt 40; $i++) { if (Get-NetTCPConnection -State Listen -LocalPort 3307 -ErrorAction SilentlyContinue) { break }; Start-Sleep -Milliseconds 500 }
    $l = Get-NetTCPConnection -State Listen -LocalPort 3307 -ErrorAction SilentlyContinue
    if (-not $l) { throw 'mysqld PoC tidak LISTEN di 3307' }
    "monitor=$($mon.Id) server=$($l.OwningProcess -join ',') listen=$($l.LocalAddress -join ','):3307" | Tee-Object -FilePath (Join-Path $PocRoot 'mysql\log\poc_pids.txt')
  }
  'stop' {
    $cnf = Join-Path $PocRoot 'secrets\root.cnf'
    & "$Bin\mysqladmin.exe" --defaults-file="$cnf" shutdown 2>&1 | Out-String
    for ($i=0; $i -lt 40; $i++) { if (-not (Get-PocMysqld)) { break }; Start-Sleep -Milliseconds 500 }
    $left = Get-PocMysqld
    if ($left) { "masih hidup: $($left.ProcessId -join ',')" } else { 'semua mysqld PoC berhenti' }
    "3307 listen: $([bool](Get-NetTCPConnection -State Listen -LocalPort 3307 -ErrorAction SilentlyContinue))"
  }
  'status' { Get-PocMysqld | ForEach-Object { "PoC mysqld PID=$($_.ProcessId)" }; "3307 listen: $([bool](Get-NetTCPConnection -State Listen -LocalPort 3307 -ErrorAction SilentlyContinue))" }
}
