# Menjalankan transformation/job DW DEMO dengan Pan/Kitchen PDI 9.4 (JDK 11). KETTLE_HOME diarahkan ke folder demo di poc\secrets
# (tidak menyentuh ~/.kettle pemilik). Log ke dw_demo\log\<Tag>.log ; exit code dicatat di _exitcodes.txt.
param([ValidateSet('pan','kitchen')][string]$Tool, [string]$File, [string[]]$Params = @(), [string]$Tag)
$Root = Split-Path -Parent $MyInvocation.MyCommand.Path
$S = Split-Path -Parent $Root
$Dir = 'C:\Users\fawwaz\Downloads\BasisData_Setup\PDI_9.4\data-integration'
$Jdk = 'C:\Program Files\Eclipse Adoptium\jdk-11.0.32.101-hotspot'
New-Item -ItemType Directory -Force "$Root\log" | Out-Null
$log = "$Root\log\$Tag.log"
$bat = if ($Tool -eq 'pan') { 'Pan.bat' } else { 'Kitchen.bat' }
$pargs = ($Params | ForEach-Object { "`"/param:$_`"" }) -join ' '
$wrapper = "$Root\log\$Tag.cmd"
@"
@echo off
set NoDefaultCurrentDirectoryInExePath=
set "PENTAHO_JAVA_HOME=$Jdk"
set "JAVA_HOME=$Jdk"
set "KETTLE_HOME=$S\poc\secrets\kettle_home_demo"
set "PENTAHO_METASTORE_FOLDER=$S\poc\secrets\kettle_home_demo"
cd /d "$Dir"
call $bat "/file:$File" /level:Basic "/logfile:$log" $pargs
exit /b %ERRORLEVEL%
"@ | Set-Content -Encoding ascii $wrapper
$t0 = Get-Date
$p = Start-Process -FilePath 'cmd.exe' -ArgumentList '/d','/c',"`"$wrapper`"" -Wait -PassThru -WindowStyle Hidden -RedirectStandardOutput "$log.stdout" -RedirectStandardError "$log.stderr"
$dt = [math]::Round(((Get-Date) - $t0).TotalSeconds)
"[$Tag] PDI 9.4 $Tool exit=$($p.ExitCode) detik=$dt log=$log"
Add-Content "$Root\log\_exitcodes.txt" "$(Get-Date -Format s) $Tag tool=$Tool exit=$($p.ExitCode) detik=$dt"
