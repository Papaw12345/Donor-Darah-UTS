# Hasil pengujian final (29 November 2026)

Objek: salinan integrasi = `git archive main@d6cd6dd` + patch G2 v5 + dashboard v4 + K + G2-UI + 2 test urutan golongan + artefak UAS. Lingkungan: MySQL TEST 3307 dari lokasi permanen; 3306 tidak disentuh. Log dan JUnit: `docs/uas/evidence/hasil_uji/`.

| Uji | Perintah / skrip | Hasil | Exit | Log |
|---|---|---|---|---|
| Penerapan 4 patch berurutan | `patch -p2/-p1` | tanpa `.rej`, isi identik DEVELOPMENT (3 file beda CRLF/LF saja) | 0 | `01_penerapan_patch.txt`, `02_banding_dev.txt` |
| Suite SQLite (final) | `phpunit -c phpunit.xml` | 485 test: 484 lulus, 1 skip (TF38 khusus MySQL), 0 gagal | 0 | `20_final_sqlite.txt`, `20_final_sqlite_junit.xml` |
| Suite MySQL (final) | `phpunit -c phpunit.mysql-g2.xml` | 485/485 lulus | 0 | `21_final_mysql.txt`, `21_final_mysql_junit.xml` |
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

## Regresi pada worktree Git `review/uas-integrasi` (29-11-2026 22.30-23.20 WIB)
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

### Perbaikan yang ditemukan oleh regresi worktree
1. Unit test generator mode wilayah resmi di-skip diam-diam karena path CSV runtime lama; kini memakai `database/data/wilayah/kandidat_wilayah_final.csv` (cadangan: tata letak runtime).
2. Suite test tidak memiliki pengaman global: `RefreshDatabase` dapat me-reset database mana pun yang dikonfigurasi. Kini `tests/TestCase.php` memanggil `Tests\Support\PengamanKoneksiUji` sebelum trait database berjalan: hanya SQLite `:memory:` atau MySQL host lokal, port `UDD_DB_TEST_PORT_DIIZINKAN` (default 3307), database di `UDD_DB_TEST_DIIZINKAN`. TDD: 5 kasus penolakan dan 1 uji bootstrap dari `.env` port 3306 gagal sebelum perubahan, lulus sesudahnya.
3. `scripts/uas/runtime/uji_migrasi_g2.sh` kini berdiri sendiri dan memeriksa `@@port`/datadir serta konfigurasi Laravel (harus `mysql|127.0.0.1|3307|udd_uji_migrasi_main`) sebelum migrate.
