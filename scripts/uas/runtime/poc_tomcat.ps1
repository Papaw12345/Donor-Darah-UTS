# Kendali Tomcat PoC: CATALINA_HOME = XAMPP Tomcat 8.5.96 (hanya dibaca), CATALINA_BASE = folder PoC (127.0.0.1:8090, shutdown 127.0.0.1:8095).
param([ValidateSet('start','stop','status')][string]$Action)
$PocRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$Base = "$PocRoot\tomcat-base"; $Home_ = 'C:\xampp\tomcat'; $Jdk = 'C:\Program Files\Eclipse Adoptium\jdk-11.0.32.101-hotspot'
function Get-PocJava { Get-CimInstance Win32_Process -Filter "Name='java.exe'" | Where-Object { $_.CommandLine -like "*catalina.base=$Base*" } }
function Write-Wrapper($cmd) {
  $w = "$Base\logs\_$cmd.cmd"
  @"
@echo off
set NoDefaultCurrentDirectoryInExePath=
set "JAVA_HOME=$Jdk"
set "JRE_HOME="
set "CATALINA_HOME=$Home_"
set "CATALINA_BASE=$Base"
set "CATALINA_TMPDIR=$Base\temp"
call "$Home_\bin\catalina.bat" $cmd
"@ | Set-Content -Encoding ascii $w; $w }
switch ($Action) {
  'start' {
    foreach ($p in 8090,8095) { if (Get-NetTCPConnection -State Listen -LocalPort $p -ErrorAction SilentlyContinue) { throw "port $p sudah dipakai" } }
    $w = Write-Wrapper 'run'
    Start-Process -FilePath 'cmd.exe' -ArgumentList '/d','/c',"`"$w`"" -WindowStyle Hidden -RedirectStandardOutput "$Base\logs\stdout.log" -RedirectStandardError "$Base\logs\stderr.log" | Out-Null
    for ($i=0; $i -lt 90; $i++) { if (Get-NetTCPConnection -State Listen -LocalPort 8090 -ErrorAction SilentlyContinue) { break }; Start-Sleep -Milliseconds 500 }
    Get-NetTCPConnection -State Listen -ErrorAction SilentlyContinue | Where-Object { $_.LocalPort -in 8090,8095,8009,8080,8443 } | ForEach-Object { "LISTEN $($_.LocalAddress):$($_.LocalPort) PID=$($_.OwningProcess)" }
    Get-PocJava | ForEach-Object { "PoC java PID=$($_.ProcessId)" }
  }
  'stop' {
    $w = Write-Wrapper 'stop'
    Start-Process -FilePath 'cmd.exe' -ArgumentList '/d','/c',"`"$w`"" -WindowStyle Hidden -Wait | Out-Null
    for ($i=0; $i -lt 40; $i++) { if (-not (Get-PocJava)) { break }; Start-Sleep -Milliseconds 500 }
    $left = Get-PocJava; if ($left) { "masih hidup: $($left.ProcessId -join ',')" } else { 'Tomcat PoC berhenti' }
    foreach ($p in 8090,8095) { "port ${p} listen: $([bool](Get-NetTCPConnection -State Listen -LocalPort $p -ErrorAction SilentlyContinue))" }
  }
  'status' { Get-PocJava | ForEach-Object { "PoC java PID=$($_.ProcessId)" }; foreach ($p in 8090,8095) { "port ${p}: $([bool](Get-NetTCPConnection -State Listen -LocalPort $p -ErrorAction SilentlyContinue))" } }
}
