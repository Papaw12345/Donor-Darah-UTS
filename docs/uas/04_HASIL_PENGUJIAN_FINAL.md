# Hasil pengujian final

## STATUS FINAL: folder UTS utama, `main` = `e99b227` (30 November 2026)
Merge lokal fast-forward `d6cd6dd` -> `e99b227` oleh pemilik (9 commit UAS: `63bb742`, `688078c`, `1a76d8c`, `29dbf77`, `7e0d351`, `9b2a5f8`, `ed9515b`, `40203d4`, `e99b227`); belum push. Semua uji di bawah dijalankan dari `C:\Users\fawwaz\OneDrive\Dokumen\SEMESTER 5\Basis Data\UTS\Sistem_Donor_Darah_UDD` dengan `php artisan serve` (port 8000) dan MySQL TEST 3307. Log: `docs/uas/evidence/hasil_uji_main/`; screenshot: `docs/uas/evidence/simulasi_main/`.

| Uji | Hasil | Exit | Log |
|---|---|---|---|
| Konfigurasi efektif Laravel | `mysql` 127.0.0.1:3307/`udd_g2_test`; `dw` 127.0.0.1:3307/`udd_dw_demo` (akun baca-saja); config dan route tidak di-cache | - | checkpoint |
| PHPUnit SQLite | 492 test: 491 lulus, 1 skip (khusus MySQL), 0 gagal | 0 | `07_r2_phpunit_sqlite.txt` (ringkasan satu baris dari runner, bukan keluaran lengkap) |
| PHPUnit MySQL TEST | 492/492 | 0 | `08_r2_phpunit_mysql.txt` (ringkasan satu baris dari runner) |
| E2E normal (3 peran, CRUD jadwal, dashboard, filter, rincian wilayah, persediaan), putaran 1 dan 2 dengan Laragon | 54/54; 54/54 | 0 | `01_*`, `03_*` |
| E2E wilayah (registrasi AJAX, snapshot domisili, profil, pembersihan checksum) | 6/6 | 0 | `06_r2_wilayah.txt` |
| JPivot Pelayanan + Persediaan; Penyumbangan | 7/7 (dua putaran); 4/4 | 0 | `02_*`, `04_*`, `05_*` |
| ETL Kitchen dari `.kjb`/`.ktr` folder utama | exit 0; rekonsiliasi 12 baris ke `lulus`, 0 ke STOP | 0 | `09_r2_etl_kitchen_main.txt` |
| Cold start lewat Laragon (semua layanan mati -> buka Laragon -> Start All -> `php artisan serve`) | Procfile menyalakan TEST 2 detik sesudah Laragon; E2E 54/54; JPivot 7/7 dan 4/4 | 0 | `10_*`, `11_*`, `12_*` |
| Ketahanan terhadap Laragon | Stop All, Start All, Exit, buka ulang: MySQL TEST tetap PID sama, tanpa entri error baru, tidak ada instance ganda | - | checkpoint |
| Checksum 67 tabel sebelum vs sesudah seluruh uji | identik kecuali `udd_dw_demo.etl_run` (bertambah oleh ETL) | 0 | `13_*`, `14_*` |
| Aturan bisnis data sintetis (20 cek SELECT) | 19 cek 0 pelanggaran; R1 interval 2 bulan kalender: **2 pelanggaran** (lihat `07_MASALAH_TERBUKA.md` butir 12) | 0 | `15_cek_aturan_oltp.txt` |
| Rekonsiliasi total OLTP vs DW | identik: 877 baris, 831 berhasil, 331.450 mL; pemesanan 1.266 = fakta pelayanan 1.266 | 0 | `16_jejak_oltp_ke_dw.txt` (juga memuat jejak awal #75, diganti karena #75 termasuk pengecualian interval) |
| Jejak satu transaksi OLTP -> fakta -> sel OLAP (penyumbangan #25, donor ulang yang memenuhi aturan) | rantai OLTP valid; `sk_waktu` 20251113, `sk_golongan` 7 (O POSITIF), `sk_profil` 41 (30-34, Laki-laki), 450 mL; sel O x 2025 = 100 / 39.400 mL = MDX WF07 | 0 | `17_jejak_oltp_ke_dw_contoh_valid_25.txt` |
| GUI dari folder utama | Spoon job semua Success (SIM01); Workbench MDX WF07 identik (SIM02); Spoon dibuka ulang tanpa tab lama (SIM03) | - | `simulasi_main/` |
| Restart Windows | **belum diuji** | - | - |

### Perapian UI dashboard Analisis Donor (30-11-2026, sesudah `e99b227`)
Perubahan tampilan + aturan penyajian wilayah (tanpa perubahan query KPI, ETL, data, atau ambang). Log: `docs/uas/evidence/ui_dashboard_final/`.

| Uji | Hasil | Exit | Log |
|---|---|---|---|
| TDD | 5 test baru (bagian atas ringkas + penanda data sintetis dari metadata, rincian lengkap, gerbang server, persediaan tanpa `*`, tanpa identitas pendonor, teks tanpa titik koma/kutip/badge) + 1 test form registrasi tanpa catatan sementara; yang menguji perilaku baru RED lalu GREEN; `AdminAnalitikDwTest` 16/16 | 0 | - |
| Uji mutasi gerbang rincian lengkap | menghapus gerbang konfigurasi, gerbang data sintetis, atau gerbang production masing-masing membuat test merah | - | - |
| PHPUnit SQLite | 499 test: 498 lulus, 1 skip (khusus MySQL) | 0 | `01_phpunit_sqlite.txt` (ringkasan satu baris) |
| PHPUnit MySQL TEST | 499/499 | 0 | `02_phpunit_mysql.txt` (ringkasan satu baris) |
| E2E normal sebelum / sesudah | 54/54 / 57/57 (cek baru: penanda "Data sintetis · Diperbarui", tanpa identitas pendonor, tanpa panel teknis, kecamatan tanpa baris digabung, kelurahan Rungkut lengkap = 45, persediaan tanpa `*`) | 0 | `03_e2e_sebelum.txt`, `04_e2e_sesudah.txt` |
| Angka tampil sebelum vs sesudah (9 halaman/filter) | KPI, hasil pelayanan, persediaan identik; baris wilayah lama identik; selisih 0. Baris "3 kecamatan lain (digabung)" 27/9/19 kini Wiyung 9/4/6, Bulak 17/4/13, Sambikerep 1/1/0 | 0 | `05_banding_angka_sebelum_sesudah.txt` |
| Angka kelurahan Rungkut vs SQL DW independen | 6 baris identik | 0 | `06_sql_dw_kelurahan_rungkut.txt` |

Tabel-tabel berikut adalah riwayat tahap sebelumnya (staging 29-11-2026 dan worktree) dan dipertahankan sebagai catatan; angka 485 di sana adalah jumlah test sebelum 7 test pengaman koneksi ditambahkan.

## Riwayat: staging integrasi (29 November 2026)
Objek: salinan integrasi = `git archive main@d6cd6dd` + patch G2 v5 + dashboard v4 + K + G2-UI + 2 test urutan golongan + artefak UAS. Lingkungan: MySQL TEST 3307 dari lokasi permanen; 3306 tidak disentuh. Log dan JUnit: `docs/uas/evidence/hasil_uji/`.

| Uji | Perintah / skrip | Hasil | Exit | Log |
|---|---|---|---|---|
| Penerapan 4 patch berurutan | `patch -p2/-p1` | tanpa `.rej`, isi identik DEVELOPMENT (3 file beda CRLF/LF saja) | 0 | `01_penerapan_patch.txt`, `02_banding_dev.txt` |
| Suite SQLite (staging 29-11) | `phpunit -c phpunit.xml` | 485 test: 484 lulus, 1 skip (TF38 khusus MySQL), 0 gagal | 0 | `20_final_sqlite.txt`, `20_final_sqlite_junit.xml` |
| Suite MySQL (staging 29-11) | `phpunit -c phpunit.mysql-g2.xml` | 485/485 lulus | 0 | `21_final_mysql.txt`, `21_final_mysql_junit.xml` |
| Suite sebelum test tambahan | sama | SQLite 482+1 skip; MySQL 483/483 | 0 | `03_*`, `04_*` |
| Uji migration G2 pada skema UTS | `scripts/uas/runtime/uji_migrasi_g2.sh` | 10 PASS / 0 gagal (koreksi dari "12/12"): up, rollback 2, up; data lama identik; FK menolak kode asing; DB uji dihapus | 0 | `05_uji_migrasi.txt` |
| Browser E2E normal (3 peran, CRUD jadwal, dashboard, filter, rincian wilayah, persediaan) | `e2e_analisis_v2.py` | 54/54 | 0 | `06_e2e_normal.txt` |
| Browser E2E warehouse mati | `e2e_analisis_v2.py dw_mati` | 10/10 | 0 | `07_e2e_dw_mati.txt` |
| Screenshot final registrasi + urutan persediaan | `shot_final_integrasi.py` | 5/5 | 0 | `08_screenshot_final.txt` |
| Screenshot CRUD per peran | `shot_crud_integrasi.py` | 5/5 | 0 | `14_screenshot_crud.txt` |
| Uji mutasi K | membalik `CAST` per controller | Persediaan dan Persediaan Rendah tertangkap; Dashboard dan Pemanggilan **tidak** tertangkap (celah) | - | `10_uji_mutasi_K.txt` |
| TDD penutup celah | 2 test baru | RED 2 gagal (perilaku `main`), GREEN 2/2 MySQL dan SQLite | 0 | `11_tdd_urutan_golongan.txt` |
| MDX 13 query, Mondrian 3.5 dan 3.14 | `olap/mondrian/runner/jalankan_mdx.sh` | identik sebelum/sesudah ganti nama Schema; identik dengan hasil caption sebelumnya | 0 | `olap/mondrian/hasil/` |
| JPivot (nama Schema final) | `jpivot_bukti_v2.py` | 7/7 (drill, roll-up, pivot, slice, persediaan) | 0 | `15_jpivot_nama_sistem.txt` |
| Integritas OLTP + DW + rekonsiliasi (sesudah relokasi, sesudah ETL ulang) | `integritas.py` | 30 PASS / 0 gagal (koreksi dari "29/29"): 1 cek 25 FK tanpa yatim, 3 aturan bisnis, 9 kunci dimensi, jumlah baris fakta, grain F3, 15 rekonsiliasi | 0 | `16_*`, `17_*` |
| ETL Pentaho dari lokasi permanen | `demo_pdi.ps1` Kitchen | exit 0, 30 detik, 0 error; checksum tabel data identik (hanya `etl_run` bertambah) | 0 | runtime `dw_demo\log\relokasi_run.log` |
| Relokasi | robocopy + SHA-256 per file | 11.306 file identik; checksum 67 tabel identik | - | runtime `backup\` |
| Cold start dari semua layanan mati | urutan panduan | E2E 54/54, warehouse mati 10/10, JPivot 7/7 | 0 | `18_coldstart_*.txt` |
| Pemindaian rahasia v2 (nilai asli + 11 pola kredensial umum + path sensitif) | `scripts/uas/runtime/scan_rahasia.py` | staging penuh dan 184 file manifest 0 temuan (exit 0); kontrol positif 9/9 pola terdeteksi (exit 1); kontrol negatif placeholder 0 temuan; folder rahasia exit 1. Keterbatasan: kredensial berformat lain dapat lolos, maka skrip Git juga memakai allowlist manifest dan denylist path | - | checkpoint |
| 3306 dan `main` | `git rev-parse`, `git status`, proses Laragon | `main@d6cd6dd`, status hanya `?? study/`; hash `.env` main tetap | - | checkpoint |

## Riwayat: regresi pada worktree Git `review/uas-integrasi` (29-11-2026 22.30-23.20 WIB)
Dijalankan dari `C:\Users\fawwaz\UAS_BASDAT_INTEGRASI_REPO` (HEAD `ed9515b` + perubahan tertunda commit berikutnya), MySQL TEST 3307. Log: `docs/uas/evidence/hasil_uji_worktree/`.

| Uji | Hasil | Exit | Log |
|---|---|---|---|
| PHPUnit SQLite (HEAD) | 485 test: 484 lulus, 1 skip (khusus MySQL) | 0 | `01_sqlite.txt`, `01_sqlite_junit.xml` |
| PHPUnit MySQL (HEAD) | 485/485 | 0 | `02_mysql.txt`, `02_mysql_junit.xml` |
| PHPUnit sesudah pengaman koneksi (+7 test) | SQLite 492 test: 491 lulus, 1 skip; MySQL 492/492 | 0 | `20_sqlite_pengaman*`, `21_mysql_pengaman*` |
| Uji migration G2 (kode worktree) | 10 PASS, 0 gagal | 0 | `03_uji_migrasi.txt` |
| Uji migration mandiri berpengaman | negatif: `DB_PORT=3306` dihentikan sebelum DB dibuat (exit 3); positif: 10 PASS, pembersihan otomatis | 3 / 0 | `22_uji_migrasi_mandiri.txt` |
| E2E normal; warehouse mati | 54/54; 10/10 | 0 | `04_e2e_normal.txt`, `05_e2e_dw_mati.txt` |
| Registrasi + urutan persediaan; CRUD per peran | 5/5; 5/5 | 0 | `06_registrasi_persediaan.txt`, `07_crud.txt` |
| Registrasi wilayah AJAX, pendaftaran jadwal, snapshot domisili, ubah profil, pembersihan | 6/6 | 0 | `08_e2e_wilayah_snapshot.txt` |
| ETL Kitchen dari `.kjb`/`.ktr` di Git | exit 0, 0 baris ERROR; hanya `etl_run` berubah | 0 | `09_etl_kitchen_worktree.txt`, `11_checksum_diff.txt` |
| Integritas + rekonsiliasi | 30 PASS, 0 gagal | 0 | `10_integritas_rekonsiliasi.txt` |
| MDX 13 query, schema dari Git | identik byte dengan `olap/mondrian/hasil/` (Mondrian 3.5 dan 3.14) | 0 | `12_mdx_mondrian35.txt`, `12_mdx_mondrian314.txt` |
| JPivot Pelayanan + Persediaan; Penyumbangan | 7/7; 4/4 (drill tahun 298+248+285 = 831, roll-up, dice 2025 x O = 100/75/39.400) | 0 | `13_jpivot.txt`, `14_jpivot_penyumbangan.txt` |
| Cold start dari semua layanan TEST mati | tanpa crash recovery; E2E 54/54; JPivot 7/7 | 0 | `15_coldstart_e2e_normal.txt`, `16_coldstart_jpivot.txt` |
| Audit artefak di HEAD | semua kategori ada; 5 dimensi + 3 fakta; tidak ada `.env`/`.cnf`/dump/datadir/`vendor` terlacak | - | `17_audit_artefak.txt` |
| Generator sintetis | determinisme 13 CSV identik; unit test sebelum perbaikan path 22 jalan, 4 skip; sesudah 22 jalan, 0 skip, 0 gagal | 0 | `18_*`, `19_*`, `23_generator_path_final.txt` |

Catatan 8 Desember 2026: hasil di tabel ini dicatat pada staging 29 November. Sejak keputusan A1, cube "Penyumbangan" tidak ada lagi di schema (`olap/mondrian/udd_dw_demo.xml` hanya berisi Pelayanan Donor, Unit Darah, Persediaan Harian), sehingga `jpivot_penyumbangan.py` tidak berlaku. `e2e_analisis_v2.py` dan `jpivot_bukti_v2.py` sudah diperbarui ke revisi D1–D11 dan A12, lalu dijalankan ulang pada 8 Desember 2026: E2E normal 62 PASS / 0 FAIL, E2E warehouse mati 10 PASS / 0 FAIL, JPivot 7 PASS / 0 FAIL, semuanya exit 0. Bukti: `docs/uas/evidence/ui_dashboard_final/16_e2e_jpivot_d1_d11.txt`.

### Perbaikan yang ditemukan oleh regresi worktree
1. Unit test generator mode wilayah resmi di-skip diam-diam karena path CSV runtime lama; kini memakai `database/data/wilayah/kandidat_wilayah_final.csv` (cadangan: tata letak runtime).
2. Suite test tidak memiliki pengaman global: `RefreshDatabase` dapat me-reset database mana pun yang dikonfigurasi. Kini `tests/TestCase.php` memanggil `Tests\Support\PengamanKoneksiUji` sebelum trait database berjalan: hanya SQLite `:memory:` atau MySQL host lokal, port `UDD_DB_TEST_PORT_DIIZINKAN` (default 3307), database di `UDD_DB_TEST_DIIZINKAN`. TDD: 5 kasus penolakan dan 1 uji bootstrap dari `.env` port 3306 gagal sebelum perubahan, lulus sesudahnya.
3. `scripts/uas/runtime/uji_migrasi_g2.sh` kini berdiri sendiri dan memeriksa `@@port`/datadir serta konfigurasi Laravel (harus `mysql|127.0.0.1|3307|udd_uji_migrasi_main`) sebelum migrate.
