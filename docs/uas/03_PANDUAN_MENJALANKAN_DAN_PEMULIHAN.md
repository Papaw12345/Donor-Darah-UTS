# Panduan menjalankan dan memulihkan lingkungan UAS

Lingkungan uji (TEST) **tidak** memakai database operasional 3306 (Laragon). Lokasi permanen runtime: `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME` (akses: akun pemilik, Administrators, SYSTEM). Diverifikasi 29-11-2026: cold start dari kondisi semua layanan mati, E2E 54/54, warehouse mati 10/10, JPivot 7/7.

## 1. Menjalankan (PowerShell, dari `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\udd_g2_dev`)
1. MySQL TEST 3307: `& "..\poc\poc_mysql.ps1" start` (hasil: `listen=127.0.0.1:3307`).
2. Laravel: `php artisan serve --host=127.0.0.1 --port=8010`, buka `http://127.0.0.1:8010/login`.
3. Akun sintetis: `sintetis.admin@contoh.test`, `sintetis.petugas01@contoh.test`, `sintetis.p00001@contoh.test`; sandi di `..\poc\secrets\sintetis_passwords.txt` (buka dengan Notepad, jangan disalin ke chat/laporan).
4. Mondrian/JPivot (opsional): `& "..\poc\poc_tomcat.ps1" start`, lalu `http://127.0.0.1:8090/mondrian/testpage.jsp?query=demo_pelayanan` (`demo_penyumbangan`, `demo_persediaan`).
5. Muat ulang warehouse (opsional, 30-100 detik): `& "..\dw_demo\demo_pdi.ps1" -Tool kitchen -File "$((Resolve-Path ..\dw_demo\pdi\ktr\jb_demo_muat_penuh.kjb).Path)" -Tag manual_run`.
6. Spoon: `..\dw_demo\gui\spoon_open.cmd <file.ktr>`. Schema Workbench: `..\dw_demo\gui\workbench_open.cmd` (sandi koneksi dimasukkan manual, tidak disimpan).

**Jangan menekan Stop pada Laragon selama demo**: Laragon menghentikan semua `mysqld.exe`, termasuk TEST 3307. Bila terjadi, jalankan lagi langkah 1.

## 2. Menghentikan
Ctrl+C pada terminal Laravel; `& "..\poc\poc_tomcat.ps1" stop`; `& "..\poc\poc_mysql.ps1" stop`.

## 3. Pemulihan
| Kejadian | Tindakan |
|---|---|
| MySQL TEST mati tidak bersih | jalankan `poc_mysql.ps1 start` (crash recovery otomatis), lalu `bash scripts/uas/runtime/checksum.sh <root.cnf> <out>` dan bandingkan dengan `backup\` |
| Data TEST rusak | buat instance/DB uji kosong pada 3307, `mysql --defaults-file=poc\secrets\root.cnf < backup\dump_test3307_2026-11-29.sql` (hanya instance TEST) |
| Warehouse perlu dibangun ulang | DDL `database/warehouse/01_ddl_dw_demo.sql`, akun `database/warehouse/buat_akun_demo.ps1`, lalu job Pentaho (langkah 1.5) |
| Data sintetis perlu dibangkitkan ulang | `python -I scripts/uas/sintetis/gen_dummy_oltp_v2.py --out <dir> --seed 7 --wilayah-resmi database/data/wilayah/kandidat_wilayah_final.csv`, lalu `php scripts/uas/sintetis/import_sintetis.php <dir> <laporan>` ke DB TEST |
| Folder runtime hilang | arsip nonrahasia `C:\Users\fawwaz\UAS_BASDAT_DEMO_ARSIP_2026-11-29` + repository ini; rahasia harus dibuat ulang (`buat_akun_demo.ps1`) |

## 4. Pengujian
- SQLite: `php vendor/bin/phpunit -c phpunit.xml`
- MySQL TEST: `php vendor/bin/phpunit -c phpunit.mysql-g2.xml` (DB `udd_g2_phpunit` di 3307); `.env` harus menunjuk 127.0.0.1:3307. Dengan `.env` operasional suite berhenti sebelum menyentuh database (`tests/TestCase.php`).
- Uji migration G2 berpengaman: `bash scripts/uas/runtime/uji_migrasi_g2.sh` (`UTS_DIR` = pohon `main` + `.env` TEST, `G2_DIR` = worktree); berhenti bila port/datadir bukan TEST; DB uji selalu dihapus.
- Importer data sintetis: jalankan salinan runtime `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\generator\import_sintetis.php` (pengaman `@@port = 3307` dan datadir runtime); salinan di repo untuk dokumentasi.
- Browser E2E (Python 3.12 + Playwright, dijalankan dari folder runtime): `python -I e2e\e2e_analisis_v2.py http://127.0.0.1:8010 normal <dir_bukti>`
- Integritas dan rekonsiliasi: `python -I scripts/uas/runtime/integritas.py <root.cnf> database/warehouse/20_rekonsiliasi_mdx_dw_oltp.sql`
- Pemindaian rahasia (nilai asli dari folder rahasia runtime, pola kredensial umum, path sensitif; exit 1 bila ada temuan, nilai tidak pernah dicetak): `python -I scripts/uas/runtime/scan_rahasia.py <folder>` atau `--akar <folder> --daftar <file_daftar_path>`
