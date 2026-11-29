#!/bin/bash
# Uji migration G2 pada salinan skema UTS (main@d6cd6dd) di DB sementara udd_uji_migrasi_main @3307 (TEST, bukan 3306).
# Data contoh sintetis (email @contoh.test, NIK fiktif). Kredensial dibaca klien mysql dari root.cnf; tidak dicetak.
# Berdiri sendiri: buat DB uji + grant, migrate sisi UTS, uji G2, lalu SELALU hapus DB uji + cabut grant (trap EXIT).
# Variabel: UTS_DIR = pohon main@d6cd6dd (git archive + vendor + .env TEST), G2_DIR = pohon hasil integrasi (worktree).
set -u
I=/c/Users/fawwaz/UAS_BASDAT_DEV_RUNTIME/integrasi_final; T=/c/Users/fawwaz/UAS_BASDAT_DEV_RUNTIME
UTS="${UTS_DIR:-$I/main_asli}"; G2="${G2_DIR:-/c/Users/fawwaz/UAS_BASDAT_INTEGRASI_REPO}"
B=/c/laragon/bin/mysql/mysql-8.4.3-winx64/bin; R="$(cygpath -w $T/poc/secrets/root.cnf)"; DBN=udd_uji_migrasi_main
q() { "$B/mysql.exe" --defaults-file="$R" -N -e "$1" | tr -d '\r'; }
# Pengaman 1: instance yang dituju root.cnf harus MySQL TEST 3307 dengan datadir runtime permanen.
id=$(q "SELECT CONCAT(@@port,'|',@@datadir)")
case "$id" in 3307\|*UAS_BASDAT_DEV_RUNTIME*poc*mysql*data*) ;; *) echo "BERHENTI: root.cnf tidak menuju MySQL TEST 3307 ($id)"; exit 3;; esac
# Pengaman 2: Laravel di kedua pohon harus menuju 127.0.0.1:3307 (bukan .env operasional) sebelum migrate apa pun.
for d in "$UTS" "$G2"; do
  k=$(cd "$d" && DB_DATABASE=$DBN php artisan tinker --execute="echo config('database.default').'|'.config('database.connections.mysql.host').'|'.config('database.connections.mysql.port').'|'.config('database.connections.mysql.database');" 2>&1 | tr -d '\r' | tail -n 1)
  [ "$k" = "mysql|127.0.0.1|3307|$DBN" ] || { echo "BERHENTI: konfigurasi Laravel di $d bukan TEST 3307 ($k)"; exit 3; }
done
echo "pengaman: root.cnf -> 3307 datadir runtime; Laravel UTS dan G2 -> mysql|127.0.0.1|3307|$DBN"
[ -z "$(q "SELECT SCHEMA_NAME FROM information_schema.schemata WHERE SCHEMA_NAME='$DBN'")" ] || { echo "BERHENTI: $DBN sudah ada; periksa manual"; exit 3; }
bersih() { q "REVOKE ALL PRIVILEGES ON $DBN.* FROM 'udd_g2_app'@'127.0.0.1'" >/dev/null 2>&1; q "DROP DATABASE IF EXISTS $DBN" >/dev/null; echo "pembersihan: grant dicabut, DB $DBN dihapus $(date -Iseconds)"; }
trap bersih EXIT
q "CREATE DATABASE $DBN CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON $DBN.* TO 'udd_g2_app'@'127.0.0.1'"
(cd "$UTS" && DB_DATABASE=$DBN php artisan migrate --force 2>&1 | tr -d '\r' | tail -n 1)
gagal=0; cek() { if [ "$2" = "$3" ]; then echo "PASS $1 ($2)"; else echo "FAIL $1 (dapat=$2 harap=$3)"; gagal=$((gagal+1)); fi; }
art() { (cd "$1" && DB_DATABASE=$DBN php artisan "${@:2}" 2>&1 | tr -d '\r' | tail -n 4); }
status() { q "SELECT CONCAT_WS(' ', (SELECT COUNT(*) FROM $DBN.akun), (SELECT COUNT(*) FROM $DBN.pendonor), (SELECT COUNT(*) FROM $DBN.pemesanan_donor),
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema='$DBN' AND table_name='pendonor' AND column_name='kode_kelurahan'),
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema='$DBN' AND table_name='pemesanan_donor' AND column_name='kode_kelurahan_saat_pesan'),
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DBN' AND table_name='wilayah_administrasi'))"; }
cs() { q "CHECKSUM TABLE $DBN.akun, $DBN.jadwal_pelayanan" | awk '{print $2}' | tr '\n' ' '; q "SELECT MD5(GROUP_CONCAT(CONCAT_WS('|',id_pendonor,id_akun,nik,nama_lengkap,alamat) ORDER BY id_pendonor)) FROM $DBN.pendonor"; }
echo "=== uji migration $(date -Iseconds) DB=$DBN @3307"
echo "migration UTS Ran: $(cd $UTS && DB_DATABASE=$DBN php artisan migrate:status | grep -c Ran)"
q "INSERT INTO $DBN.akun (email,password_hash,peran,status_akun) VALUES
  ('uji.mig1@contoh.test','x-bukan-hash','PENDONOR','AKTIF'),('uji.mig2@contoh.test','x-bukan-hash','PENDONOR','AKTIF'),('uji.mig3@contoh.test','x-bukan-hash','PENDONOR','AKTIF');
  INSERT INTO $DBN.pendonor (id_akun,nik,nama_lengkap,jenis_kelamin,tanggal_lahir,tempat_lahir,alamat,nomor_telepon)
   SELECT id_akun, CONCAT('990000000000000',id_akun), CONCAT('Uji Migrasi ',id_akun), 'PEREMPUAN','1990-01-01','Surabaya','Jl. Contoh 1','080000000000' FROM $DBN.akun;
  INSERT INTO $DBN.jadwal_pelayanan (tanggal,jam_mulai,jam_selesai,kapasitas,status_jadwal) VALUES ('2026-12-01','08:00','12:00',10,'DIBUKA');
  INSERT INTO $DBN.pemesanan_donor (id_pendonor,id_jadwal,waktu_pemesanan,status_pemesanan) SELECT id_pendonor,(SELECT MAX(id_jadwal) FROM $DBN.jadwal_pelayanan),NOW(),'TERJADWAL' FROM $DBN.pendonor;"
S0=$(status); C0=$(cs); echo "isi sebelum: $S0 | cek=$C0"
cek 'sebelum: 3 akun 3 pendonor 3 pemesanan, belum ada kolom/tabel G2' "$S0" '3 3 3 0 0 0'
echo "pending di salinan integrasi: $(cd $G2 && DB_DATABASE=$DBN php artisan migrate:status | grep -c Pending)"
art $G2 migrate --force; S1=$(status); C1=$(cs)
cek 'sesudah up: baris tetap, kolom + tabel G2 ada' "$S1" '3 3 3 1 1 1'
cek 'sesudah up: data lama tidak berubah (checksum)' "$C1" "$C0"
cek 'data lama: domisili NULL (belum terpetakan)' "$(q "SELECT CONCAT((SELECT COUNT(*) FROM $DBN.pendonor WHERE kode_kelurahan IS NULL),' ',(SELECT COUNT(*) FROM $DBN.pemesanan_donor WHERE kode_kelurahan_saat_pesan IS NULL))")" '3 3'
"$B/mysql.exe" --defaults-file="$R" -e "UPDATE $DBN.pendonor SET kode_kelurahan='99.99.99.9999' WHERE id_pendonor=(SELECT MIN(id_pendonor) FROM (SELECT id_pendonor FROM $DBN.pendonor) x)" >/dev/null 2>&1
cek 'FK menolak kode kelurahan yang tidak ada di master' "$(q "SELECT COUNT(*) FROM $DBN.pendonor WHERE kode_kelurahan IS NOT NULL")" '0'
art $G2 migrate:rollback --step=2 --force; S2=$(status); C2=$(cs)
cek 'sesudah rollback 2: kembali ke skema UTS, baris tetap' "$S2" '3 3 3 0 0 0'
cek 'sesudah rollback: data lama identik' "$C2" "$C0"
art $G2 migrate --force; S3=$(status); C3=$(cs)
cek 'migrate ulang: kolom + tabel G2 ada lagi' "$S3" '3 3 3 1 1 1'
cek 'migrate ulang: data lama identik' "$C3" "$C0"
cek 'migration Ran total (17 UTS + 2 G2)' "$(cd $G2 && DB_DATABASE=$DBN php artisan migrate:status | grep -c Ran)" '19'
echo "RINGKASAN gagal=$gagal"
exit $gagal
