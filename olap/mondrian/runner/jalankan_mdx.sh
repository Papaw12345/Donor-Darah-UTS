#!/bin/bash
# Menjalankan MDX uji (uji_demo_F.mdx) pada Mondrian 3.5 (webapp JPivot) dan 3.14 (Schema Workbench) memakai akun baca-saja.
# Pemakaian: jalankan_mdx.sh <label>   -> keluaran dw_demo/mondrian/MDX_hasil_mondrian{35,314}_<label>.txt
T=/c/Users/fawwaz/UAS_BASDAT_DEV_RUNTIME; M=$T/dw_demo/mondrian; L=$1
JAVA="/c/Program Files/Eclipse Adoptium/jdk-11.0.32.101-hotspot/bin/java.exe"
DRV=/c/Users/fawwaz/Downloads/BasisData_Setup/MySQL_ConnectorJ_8.4/mysql-connector-j-8.4.0/mysql-connector-j-8.4.0.jar
CP35="$(cygpath -w $T/poc/tomcat-base/webapps/mondrian/WEB-INF/lib)\\*;$(cygpath -w $DRV);$(cygpath -w $M/runner/out)"
CP314="$(cygpath -w /c/Users/fawwaz/Downloads/BasisData_Setup/SchemaWorkbench_3.14/schema-workbench/lib)\\*;$(cygpath -w /c/Users/fawwaz/Downloads/BasisData_Setup/SchemaWorkbench_3.14/schema-workbench/drivers)\\*;$(cygpath -w $M/runner/out)"
for v in 35 314; do
  cp=CP$v
  "$JAVA" -Dmondrian.jdbcDrivers=com.mysql.cj.jdbc.Driver -cp "${!cp}" MdxRunnerDemo "$(cygpath -w $M/udd_dw_demo.xml)" "$(cygpath -w $T/poc/secrets/reader_demo.cnf)" \
    "$(cygpath -w $M/uji_demo_F.mdx)" "$(cygpath -w $M/MDX_hasil_mondrian${v}_$L.txt)" > "$M/mdx${v}_$L.err" 2>&1
  echo "mondrian$v exit=$? baris=$(wc -l < $M/MDX_hasil_mondrian${v}_$L.txt)"
done
