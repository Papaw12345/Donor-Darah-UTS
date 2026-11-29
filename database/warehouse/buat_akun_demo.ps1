# Membuat akun least-privilege DW DEMO pada instance TEST 127.0.0.1:3307 (bukan 3306). Password acak -> poc\secrets (tidak dicetak).
$ErrorActionPreference = 'Stop'
$S = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$Bin = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin'
$Root = "$S\poc\secrets\root.cnf"
$id = ("SELECT CONCAT(@@port,'|',@@datadir);" | & "$Bin\mysql.exe" "--defaults-file=$Root" '--host=127.0.0.1' '--port=3307' -N).Trim()
if ($id -notlike "3307|*scratchpad\\poc\\mysql\\data*" -and $id -notlike '3307|*scratchpad\poc\mysql\data*') { throw "BERHENTI: instance bukan MySQL TEST PoC ($id)" }
function New-Pw { -join ((48..57 + 65..90 + 97..122) | Get-Random -Count 24 | ForEach-Object { [char]$_ }) }
$pwEtl = New-Pw; $pwRd = New-Pw
$sql = @"
DROP USER IF EXISTS 'udd_etl_demo'@'127.0.0.1';
DROP USER IF EXISTS 'udd_dw_reader'@'127.0.0.1';
CREATE USER 'udd_etl_demo'@'127.0.0.1' IDENTIFIED BY '$pwEtl';
CREATE USER 'udd_dw_reader'@'127.0.0.1' IDENTIFIED BY '$pwRd';
-- ETL: baca OLTP TEST tanpa kolom identitas (pendonor per-kolom; akun/NIK/nama/alamat/telepon tidak diberikan)
GRANT SELECT ON udd_g2_test.jadwal_pelayanan TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.pemesanan_donor TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.kuesioner_pradonasi TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.seleksi_donor TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.penyumbangan TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.unit_komponen_darah TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.ambang_persediaan TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.golongan_darah TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.jenis_komponen_darah TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT ON udd_g2_test.wilayah_administrasi TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT (id_pendonor, id_golongan_darah, jenis_kelamin, tanggal_lahir, kode_kelurahan) ON udd_g2_test.pendonor TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON udd_dw_demo.* TO 'udd_etl_demo'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON udd_dw_demo_kunci.* TO 'udd_etl_demo'@'127.0.0.1';
-- Pembaca DW (Laravel dashboard + Mondrian): hanya udd_dw_demo
GRANT SELECT ON udd_dw_demo.* TO 'udd_dw_reader'@'127.0.0.1';
"@
$sql | & "$Bin\mysql.exe" "--defaults-file=$Root" '--host=127.0.0.1' '--port=3307'
if ($LASTEXITCODE -ne 0) { throw 'gagal membuat akun' }
Set-Content "$S\poc\secrets\demo_passwords.txt" "udd_etl_demo=$pwEtl`nudd_dw_reader=$pwRd" -Encoding ascii
$kh = "$S\poc\secrets\kettle_home_demo\.kettle"; New-Item -ItemType Directory -Force $kh | Out-Null
Set-Content "$kh\kettle.properties" "DEMO_DB_HOST=127.0.0.1`nDEMO_DB_PORT=3307`nDEMO_ETL_USER=udd_etl_demo`nDEMO_ETL_PASSWORD=$pwEtl" -Encoding ascii
Set-Content "$S\poc\secrets\reader_demo.cnf" "[client]`nuser=udd_dw_reader`npassword=$pwRd`nhost=127.0.0.1`nport=3307" -Encoding ascii
Set-Content "$S\poc\secrets\etl_demo.cnf" "[client]`nuser=udd_etl_demo`npassword=$pwEtl`nhost=127.0.0.1`nport=3307" -Encoding ascii
"akun DEMO dibuat (password di poc\secrets, tidak dicetak)"
