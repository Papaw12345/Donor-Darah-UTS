@echo off
set NoDefaultCurrentDirectoryInExePath=
set "PENTAHO_JAVA_HOME=C:\Program Files\Eclipse Adoptium\jdk-11.0.32.101-hotspot"
set "JAVA_HOME=C:\Program Files\Eclipse Adoptium\jdk-11.0.32.101-hotspot"
set "KETTLE_HOME=C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\kettle_home_demo"
set "PENTAHO_METASTORE_FOLDER=C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\kettle_home_demo"
cd /d "C:\Users\fawwaz\Downloads\BasisData_Setup\PDI_9.4\data-integration"
call Spoon.bat "-file=%~1"
