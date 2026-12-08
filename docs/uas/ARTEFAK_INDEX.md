# Indeks artefak UAS Basis Data (Sistem Informasi Manajemen Donor dan Persediaan Darah UDD)

Versi: `main` = `e99b227` (9 commit UAS di-merge lokal fast-forward dari `review/uas-integrasi`, dasar `d6cd6dd`), diperbarui 30 November 2026. Semua path relatif dari root repository kecuali bagian "Di luar Git".
**Seluruh data analisis adalah data sintetis**, bukan data pendonor atau operasional UDD yang nyata.
Hash setiap file yang disalin dari runtime tercatat di `docs/uas/evidence/hasil_uji/12_manifest_artefak.tsv` (kolom `path_repo`, `sumber_runtime`, `sha256`).

## 1. Aplikasi Laravel (struktur Laravel existing)
| Artefak | Lokasi | Keterangan |
|---|---|---|
| Migration G2 wilayah | `database/migrations/2026_11_29_000001_create_wilayah_administrasi_table.php`, `..._000002_add_domisili_kelurahan_columns.php` | tabel master wilayah + kolom domisili nullable |
| Importer master wilayah | `database/seeders/WilayahKepmendagriSeeder.php` (CSV + SHA-256 wajib, `config/udd.php`) | data uji kecil: `WilayahKhususTestSeeder.php`, `tests/Fixtures/wilayah_kepmendagri_contoh.csv` |
| Controller dashboard analitik | `app/Http/Controllers/AdminAnalitikController.php` | route `GET /admin/analitik` (peran ADMIN) |
| Query warehouse | `app/Support/Dw/AnalitikDw.php` | SQL ke tabel fakta/dimensi via koneksi `dw` (bukan XMLA) |
| Koneksi warehouse | `config/database.php` (koneksi `dw`, nilai dari `.env`) | akun baca-saja `udd_dw_reader` |
| Tampilan | `resources/views/admin/analitik.blade.php`, `resources/views/auth/register.blade.php`, `resources/views/partials/wilayah-select.blade.php`, `resources/views/partials/navigation.blade.php` | Blade + CSS existing |
| Urutan golongan (K) | `app/Http/Controllers/Petugas{Dashboard,Pemanggilan,Persediaan,PersediaanRendah}Controller.php` | `CAST(... AS CHAR)` |
| Test | `tests/Feature/AdminAnalitikDwTest.php`, `tests/Feature/G2*Test.php`, `tests/Feature/Phase8*Test.php`, `tests/Feature/F04MySqlRepresentabilityTest.php`, `tests/Feature/TF38PersediaanSnapshotEquivalenceTest.php` | `phpunit.xml` (SQLite), `phpunit.mysql-g2.xml` (MySQL TEST) |
| Pengaman koneksi suite test | `tests/TestCase.php`, `tests/Support/PengamanKoneksiUji.php`, `tests/Unit/PengamanKoneksiUjiTest.php`, `tests/Feature/PengamanSuiteDatabaseTest.php` | menolak port selain 3307 atau database di luar `UDD_DB_TEST_DIIZINKAN` sebelum `RefreshDatabase` |

## 2. Data warehouse
| Artefak | Lokasi |
|---|---|
| DDL star schema (5 dimensi, 3 fakta, `etl_run`, `peta_pendonor`) | `database/warehouse/01_ddl_dw_demo.sql` |
| Rekonsiliasi SQL DW vs OLTP (D1-D10) | `database/warehouse/20_rekonsiliasi_mdx_dw_oltp.sql` |
| Pembuatan akun least-privilege (sandi acak ke folder rahasia, tidak dicetak) | `database/warehouse/buat_akun_demo.ps1` |
| Penjelasan desain | `docs/uas/01_DOKUMEN_UTAMA_UTS_KE_UAS.md` Bab 7 |

## 3. ETL Pentaho (PDI 9.4)
| Artefak | Lokasi |
|---|---|
| Job utama | `etl/pentaho/jb_demo_muat_penuh.kjb` |
| Transformasi dimensi | `etl/pentaho/tr_dim_waktu.ktr`, `tr_dim_profil.ktr`, `tr_dim_golongan.ktr`, `tr_dim_komponen.ktr`, `tr_dim_wilayah.ktr`, `tr_peta_pendonor.ktr` |
| Transformasi fakta | `etl/pentaho/tr_fact_pelayanan.ktr`, `tr_fact_unit_darah.ktr`, `tr_fact_persediaan_harian.ktr` |
| Rekonsiliasi dan penutup run | `etl/pentaho/tr_cek_rekonsiliasi.ktr`, `tr_etl_selesai.ktr` |
| Contoh variabel koneksi (tanpa sandi) | `etl/pentaho/kettle.properties.example` |
| Skrip menjalankan Kitchen/Pan; membuka Spoon | `etl/pentaho/demo_pdi.ps1`, `etl/pentaho/spoon_open.cmd` |
| Pembangkit file `.ktr` | `etl/pentaho/gen_pdi_demo.py` |
| Screenshot Spoon final (job, 11 transformasi, lookup SK, mapping, koneksi, eksekusi) | `docs/uas/evidence/spoon_final/`, daftar + SHA-256 di `docs/uas/evidence/GUI_FINAL_MANIFEST.md`; arsip lama `docs/uas/evidence/spoon/` |

## 4. OLAP Mondrian, Schema Workbench, Tomcat/JPivot
| Artefak | Lokasi |
|---|---|
| Schema Mondrian (3 cube; nama tampilan "Sistem Informasi Manajemen Donor dan Persediaan Darah UDD") | `olap/mondrian/udd_dw_demo.xml` |
| Query MDX uji (13 query) dan hasil Mondrian 3.5 / 3.14 | `olap/mondrian/uji_demo_F.mdx`, `olap/mondrian/hasil/` |
| Runner MDX (akun baca-saja, sandi tidak dicetak) | `olap/mondrian/runner/` |
| Halaman JPivot | `olap/mondrian/jpivot/demo_pelayanan.jsp`, `demo_unit_darah.jsp`, `demo_persediaan.jsp`, `testpage.jsp` |
| Konteks Tomcat contoh (sandi diganti placeholder) | `olap/mondrian/tomcat/mondrian.xml.example` |
| Membuka Schema Workbench | `olap/mondrian/workbench_open.cmd` |
| Screenshot JPivot | `docs/uas/evidence/jpivot/` |
| Screenshot dashboard Analisis Donor sesudah perapian UI (bagian atas, kecamatan, kelurahan, persediaan) + arsip sebelum, log uji | `docs/uas/evidence/ui_dashboard_final/` (skrip: `scripts/uas/e2e/shot_final_ui.py`, `angka_dashboard.py`, `banding_angka.py`) |
| Screenshot Schema Workbench final (schema, cube, hierarki/level, measure, MDX) | `docs/uas/evidence/workbench_final/` |

## 5. Skrip pendukung
| Artefak | Lokasi |
|---|---|
| Ekstraksi master wilayah dari PDF Kepmendagri | `scripts/uas/wilayah/parse_kepmendagri.py`, `finalisasi.py`, `validasi.py`, `silang_xpdf.py`, `rekap.py`, `baris_tanpa_kode.py` |
| CSV master wilayah hasil ekstraksi (91.599 baris) | `database/data/wilayah/kandidat_wilayah_final.csv`; hash PDF sumber: `database/data/wilayah/sumber_pdf_sha256.txt` |
| Generator data sintetis (seed 7) + unit test + importer | `scripts/uas/sintetis/gen_dummy_oltp_v2.py`, `test_gen_dummy_oltp_v2.py`, `import_sintetis.php` |
| Browser E2E dan screenshot (termasuk `e2e_wilayah_snapshot.py`; `jpivot_penyumbangan.py` tidak berlaku sejak A1 karena cube Penyumbangan sudah tidak ada; `e2e_analisis_v2.py` dan `jpivot_bukti_v2.py` sudah diperbarui ke revisi D1–D11, bukti `ui_dashboard_final/16_e2e_jpivot_d1_d11.txt`) | `scripts/uas/e2e/`; dijalankan dari salinan runtime `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\e2e` (isi identik) karena membaca sandi akun sintetis dari folder rahasia |
| Runtime TEST (MySQL 3307, Tomcat 8090), uji migration, integritas, checksum, scan rahasia, cek aturan bisnis OLTP (`cek_aturan_oltp.sql`, hanya SELECT) | `scripts/uas/runtime/` |

## 6. Dokumentasi
| Dokumen | Lokasi |
|---|---|
| Dokumen utama 14 bab + lampiran | `docs/uas/01_DOKUMEN_UTAMA_UTS_KE_UAS.md` |
| Alur sistem dan penjelasan teknologi | `docs/uas/02_ALUR_SISTEM_DAN_TEKNOLOGI.md` |
| Panduan menjalankan dan pemulihan | `docs/uas/03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md` |
| Hasil pengujian final | `docs/uas/04_HASIL_PENGUJIAN_FINAL.md`; log final dari folder utama `docs/uas/evidence/hasil_uji_main/`; screenshot simulasi folder utama `docs/uas/evidence/simulasi_main/` (SIM01-SIM03); riwayat: log staging `docs/uas/evidence/hasil_uji/`, regresi worktree `docs/uas/evidence/hasil_uji_worktree/` |
| Matriks keterlacakan materi kuliah | `docs/uas/05_MATRIKS_MATERI_KULIAH.md` |
| Panduan presentasi dan demo | `docs/uas/06_PANDUAN_PRESENTASI_DEMO.md` |
| Masalah terbuka dan keputusan pemilik | `docs/uas/07_MASALAH_TERBUKA.md` |
| Data sintetis, alur OLTP -> ETL -> DW, hasil verifikasi, jawaban presentasi | `docs/uas/08_DATA_SINTETIS_DAN_ALUR_OLTP_DW.md` |

## 7. Di luar Git (sengaja tidak di-commit)
| Item | Lokasi lokal permanen | Alasan | Cara membangkitkan / memulihkan |
|---|---|---|---|
| Runtime TEST lengkap (salinan kerja DEVELOPMENT, skrip, Tomcat base) | `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\` (ACL: pemilik, Administrators, SYSTEM) | memuat `.env`, rahasia, datadir | `docs/uas/03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md` |
| Datadir MySQL TEST 3307 (400 MB) | `...\UAS_BASDAT_DEV_RUNTIME\poc\mysql\data` | data runtime | dump di bawah, atau bangkitkan ulang data sintetis + ETL |
| Dump konsisten TEST (`mysqldump --single-transaction`, 7 database) | `...\UAS_BASDAT_DEV_RUNTIME\backup\dump_test3307_2026-11-29.sql` (SHA-256 awal `fa6360f8d9e3380b`); terbaru `dump_test3307_2026-11-30_sebelum_uji_stop.sql` (`udd_g2_test` + `udd_dw_demo`, SHA-256 `c8b614af30f7d9b5...`) | memuat hash sandi akun sintetis | restore ke instance TEST saja |
| `.env`, `poc\secrets\*` (cnf, kettle.properties, sandi akun sintetis), konteks Tomcat `conf\Catalina\localhost\mondrian.xml` | `...\UAS_BASDAT_DEV_RUNTIME\` | rahasia | contoh tanpa nilai: `etl/pentaho/kettle.properties.example`, `olap/mondrian/tomcat/mondrian.xml.example`, `.env.example` |
| PDF Kepmendagri 300.2.2-2138/2025 (lampiran) dan 2430/2025 | `...\UAS_BASDAT_DEV_RUNTIME\ref_wilayah\` (SHA-256 `ac13b5a57358fcec...`, `b5ea05544536335e...`) | berukuran 64 MB | hash lengkap di `database/data/wilayah/sumber_pdf_sha256.txt` |
| Data sintetis CSV dan laporan generator | dibangkitkan ulang | dapat direproduksi | `python -I scripts/uas/sintetis/gen_dummy_oltp_v2.py --out <dir> --seed 7 --wilayah-resmi database/data/wilayah/kandidat_wilayah_final.csv` (determinisme 13/13 CSV identik) |
| Konfigurasi startup mesin: baris `autorun` di `C:\laragon\usr\Procfile`, `layanan_uas.ps1`, `START_UAS_TEST.cmd`/`STOP_UAS_TEST.cmd`, cadangan `.env` operasional + `PULIHKAN_ENV_OPERASIONAL.ps1` | `C:\laragon\usr\`, `...\UAS_BASDAT_DEV_RUNTIME\` | konfigurasi lokal mesin | `docs/uas/03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md` bagian 1a |
| Instalasi PDI 9.4, Schema Workbench 3.14, JDK 11, Tomcat 8.5 (XAMPP), MySQL 8.4.3 (Laragon) | `C:\Users\fawwaz\Downloads\BasisData_Setup\`, `C:\xampp\tomcat`, `C:\laragon` | perangkat lunak pihak ketiga | instal ulang sesuai `docs/uas/03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md` |
| Arsip nonrahasia lama (bukti per tahap) | `C:\Users\fawwaz\UAS_BASDAT_DEMO_ARSIP_2026-11-29\` | riwayat bukti | baca saja |
| Folder kerja lama di Temp | `C:\Users\fawwaz\AppData\Local\Temp\claude\adb774fdde67c5fd\...` | **bukan lokasi utama**; Storage Sense aktif dan sudah menghapus 2 file | jangan dipakai; tidak dihapus sampai pemilik memutuskan |
| Sumber kuliah dan audit (`_uas_sources/`), `study/` | root repository `main` (tidak dilacak) | dokumen dosen dan catatan pribadi | tetap di luar commit |
