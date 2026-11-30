# Panduan menjalankan dan memulihkan lingkungan UAS

**Status final (30-11-2026):** aplikasi dijalankan dari folder UTS utama (`main` = `e99b227`), database MySQL TEST `127.0.0.1:3307` (OLTP sintetis `udd_g2_test`, warehouse `udd_dw_demo`). Database operasional lama 3306 (Laragon) tidak dipakai dan tidak diubah. Runtime pendukung (MySQL TEST, Tomcat/JPivot, rahasia): `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME` (akses: akun pemilik, Administrators, SYSTEM).

## 1. Menjalankan (cara final, diuji dari kondisi semua layanan mati)
1. Buka **Laragon**, klik **Start All**. Saat Laragon dibuka, entri `autorun` di `C:\laragon\usr\Procfile` menyalakan MySQL TEST 3307 dan Tomcat/JPivot 8090 (lihat bagian 1a).
2. Buka folder UTS utama di VS Code, terminal:
```powershell
php artisan serve
```
3. Buka `http://127.0.0.1:8000/login`. Akun sintetis: `sintetis.admin@contoh.test`, `sintetis.petugas01@contoh.test`, `sintetis.p00001@contoh.test`; sandi di `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\sintetis_passwords.txt` (buka dengan Notepad, jangan diproyeksikan atau disalin).
4. JPivot: `http://127.0.0.1:8090/mondrian/testpage.jsp?query=demo_pelayanan` (juga `demo_penyumbangan`, `demo_persediaan`). Jangan memakai Tomcat dari XAMPP Control Panel (8080): tidak memuat cube UDD.

`php artisan serve` sendiri tidak menyalakan database; aplikasi tidak diubah untuk itu. Yang menyalakan MySQL TEST dan Tomcat adalah Laragon (Procfile) atau launcher cadangan.

### 1a. Konfigurasi mesin (di luar repository, sudah dipasang)
| Hal | Isi |
|---|---|
| Baris Procfile Laragon | `UAS UDD TEST: autorun powershell -NoProfile -ExecutionPolicy Bypass -File C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\layanan_uas.ps1 start` |
| Cadangan Procfile asli | `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\backup\laragon_Procfile_asli_20261130_093500` (membatalkan = hapus baris di atas) |
| Launcher | `layanan_uas.ps1 start/stop/status` memanggil `poc_mysql.ps1` dan `poc_tomcat.ps1` (salinan: `scripts/uas/runtime/`); idempoten: bila sudah menyala tidak menyalakan dua kali |
| Launcher cadangan (klik dua kali) | `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\START_UAS_TEST.cmd` dan `STOP_UAS_TEST.cmd` |
| `.env` folder utama | konfigurasi TEST (3307); `.env` operasional lama dicadangkan di `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\backup\env_utama_operasional_2026-11-30.env` (SHA-256 `27ab3587...`), pemulihan `PULIHKAN_ENV_OPERASIONAL.ps1` |
| Rincian wilayah lengkap (dashboard) | `.env` folder utama: `UDD_ANALITIK_RINCIAN_LENGKAP=true` (bawaan `false` di `.env.example`). Hanya berlaku bila pembaruan warehouse terakhir bertanda data sintetis dan aplikasi bukan production; selain itu kelompok < 5 pendonor tetap digabung. Tidak dapat diaktifkan lewat URL |
| Windows Service | **tidak dipasang**: butuh hak Administrator dan tidak diperlukan karena Procfile lulus uji |

Perilaku Laragon yang diuji 30-11-2026 (log `docs/uas/evidence/hasil_uji_main/`): membuka Laragon menyalakan TEST dalam 2 detik; Start All tidak mengganggu TEST; **Stop All** dan **Exit** Laragon tidak mematikan TEST (PID sama, log error MySQL TEST tanpa entri baru); membuka Laragon lagi tidak membuat instance kedua. Restart Windows **belum** diuji.

## 2. Menghentikan
1. Ctrl+C pada terminal `php artisan serve`; tutup Spoon/Workbench (File > Exit, tanpa menyimpan).
2. Klik dua kali `STOP_UAS_TEST.cmd` (shutdown bersih Tomcat lalu MySQL TEST).
3. Sesudah itu Laragon boleh di-Stop dan ditutup.

Mematikan laptop tanpa langkah 2 membuat MySQL TEST berhenti tidak bersih; InnoDB memulihkan diri saat start berikutnya (terjadi 29/30-11-2026, checksum data sesudahnya identik).

## 3. Pemulihan
| Kejadian | Tindakan |
|---|---|
| Login gagal / error koneksi database | MySQL TEST mati: klik dua kali `START_UAS_TEST.cmd` (aman diulang), atau tutup dan buka lagi Laragon |
| Cek status | `powershell -File C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\layanan_uas.ps1 status` |
| Port 8000 dipakai | `php artisan serve --port=8001` |
| MySQL TEST mati tidak bersih | start lagi (crash recovery otomatis), lalu `bash scripts/uas/runtime/checksum.sh <root.cnf> <out>` dan bandingkan dengan `docs/uas/evidence/hasil_uji_main/14_checksum_r3_sebelum_stop.txt` |
| Data TEST rusak | pulihkan dari `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\backup\dump_test3307_2026-11-30_sebelum_uji_stop.sql` (OLTP + DW, hanya ke instance TEST 3307) |
| Warehouse perlu dibangun ulang | DDL `database/warehouse/01_ddl_dw_demo.sql`, akun `database/warehouse/buat_akun_demo.ps1`, lalu job Pentaho (bagian 4) |
| Data sintetis perlu dibangkitkan ulang | `python -I scripts/uas/sintetis/gen_dummy_oltp_v2.py --out <dir> --seed 7 --wilayah-resmi database/data/wilayah/kandidat_wilayah_final.csv`, lalu importer (bagian 5). Tidak diperlukan untuk menjalankan aplikasi |
| Folder runtime hilang | arsip nonrahasia `C:\Users\fawwaz\UAS_BASDAT_DEMO_ARSIP_2026-11-29` + repository ini; rahasia harus dibuat ulang (`buat_akun_demo.ps1`) |
| Kembali ke `.env` operasional | `powershell -ExecutionPolicy Bypass -File C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\PULIHKAN_ENV_OPERASIONAL.ps1` (3306 belum punya migration G2; jangan membuka fitur UAS dengan `.env` itu) |

## 4. Pentaho dan Mondrian
- Spoon: `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\gui\spoon_open.cmd" "<folder UTS>\etl\pentaho\jb_demo_muat_penuh.kjb"`. Spoon tidak lagi memulihkan tab lama (`OpenLastFile=N`, cadangan `.spoonrc.bak_20261130_010644`).
- Muat ulang warehouse tanpa GUI (30-100 detik): `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\demo_pdi.ps1" -Tool kitchen -File "<folder UTS>\etl\pentaho\jb_demo_muat_penuh.kjb" -Tag manual_run`.
- Schema Workbench: `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\gui\workbench_open.cmd"`, File > Open `<folder UTS>\olap\mondrian\udd_dw_demo.xml`.

## 5. Pengujian
- SQLite: `php vendor/bin/phpunit -c phpunit.xml`
- MySQL TEST: `php vendor/bin/phpunit -c phpunit.mysql-g2.xml` (DB `udd_g2_phpunit` di 3307); `.env` harus menunjuk 127.0.0.1:3307. Dengan `.env` operasional suite berhenti sebelum menyentuh database (`tests/TestCase.php`).
- Uji migration G2 berpengaman: `bash scripts/uas/runtime/uji_migrasi_g2.sh`; berhenti bila port/datadir bukan TEST; DB uji selalu dihapus.
- Importer data sintetis: salinan runtime `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\generator\import_sintetis.php` (berhenti kecuali `udd_g2_test` @ 3307 dengan datadir runtime; me-reset isi DB TEST); salinan di repo untuk dokumentasi.
- Browser E2E (Python 3.12 + Playwright, dari folder runtime `e2e\`): `py -3.12 e2e_analisis_v2.py http://127.0.0.1:8000 normal <dir_bukti>`
- Aturan bisnis data sintetis (hanya SELECT): `mysql --defaults-extra-file=<root.cnf> udd_g2_test < scripts/uas/runtime/cek_aturan_oltp.sql`
- Integritas dan rekonsiliasi: `python -I scripts/uas/runtime/integritas.py <root.cnf> database/warehouse/20_rekonsiliasi_mdx_dw_oltp.sql`
- Pemindaian rahasia (nilai tidak pernah dicetak): `python -I scripts/uas/runtime/scan_rahasia.py <folder>` atau `--akar <folder> --daftar <file_daftar_path>`
