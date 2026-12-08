# Screenshot GUI final (asli, tidak diedit)

Diambil 29-11-2026 23.59 sampai 30-11-2026 00.15 WIB dari aplikasi yang berjalan: Pentaho Spoon 9.4 dan Mondrian Schema Workbench 3.14, membuka file dari worktree `review/uas-integrasi` (daftar file terakhir Spoon sesudah ditutup memuat 11 `.ktr` dari worktree, 0 path Temp). Tangkapan memakai `scripts/uas/runtime/ambil_bukti_gui.ps1` (PrintWindow per jendela); pemilik mengklik, Claude menangkap dan memeriksa. Data analisis adalah data sintetis. Identifier teknis (mis. `jb_demo_muat_penuh`, koneksi `DW_DEMO`, file `udd_dw_demo.xml`) sengaja tidak diganti.

| Kode | File | SHA-256 | Sumber | Isi |
|---|---|---|---|---|
| SF01 | `spoon_final/SF01_job_muat_penuh.png` | `28c44ba7c430e856` | `etl/pentaho/jb_demo_muat_penuh.kjb` | job utama: 6 dimensi/peta, 3 fakta, rekonsiliasi, selesai |
| SF02 | `spoon_final/SF02_tr_dim_waktu.png` | `0c73e76f8371c666` | `etl/pentaho/tr_dim_waktu.ktr` | dimensi waktu, SK yyyymmdd |
| SF03 | `spoon_final/SF03_tr_dim_wilayah.png` | `69e8affef7383ecf` | `etl/pentaho/tr_dim_wilayah.ktr` | dimensi wilayah: 4 Table Input, 3 Stream Lookup induk, Insert/Update |
| SF04 | `spoon_final/SF04_tr_dim_profil.png` | `ef1a0244bcf976c6` | `etl/pentaho/tr_dim_profil.ktr` | dimensi profil, SK deterministik |
| SF05 | `spoon_final/SF05_tr_dim_golongan.png` | `20cfb201c3757b3b` | `etl/pentaho/tr_dim_golongan.ktr` | dimensi golongan |
| SF06 | `spoon_final/SF06_tr_dim_komponen.png` | `aa080c6d59cb22fa` | `etl/pentaho/tr_dim_komponen.ktr` | dimensi komponen |
| SF07 | `spoon_final/SF07_tr_peta_pendonor.png` | `0ff97b64ebdf7081` | `etl/pentaho/tr_peta_pendonor.ktr` | kunci pseudonim pendonor |
| SF08 | `spoon_final/SF08_tr_fact_pelayanan.png` | `5e8b36fbad33189f` | `etl/pentaho/tr_fact_pelayanan.ktr` | fakta pelayanan: 3 lookup SK, validasi wilayah, Insert/Update |
| SF09 | `spoon_final/SF09_tr_fact_penyumbangan.png` | `c0ced07ccac5eae2` | `etl/pentaho/tr_fact_penyumbangan.ktr` | fakta penyumbangan: 3 lookup SK |
| SF10 | `spoon_final/SF10_tr_fact_persediaan_harian.png` | `70bce4f436c570e4` | `etl/pentaho/tr_fact_persediaan_harian.ktr` | fakta persediaan harian (snapshot semi-aditif) |
| SF11 | `spoon_final/SF11_lookup_sk_wilayah.png` | `665c283568fb0ec9` | `etl/pentaho/tr_fact_pelayanan.ktr (langkah sk_wilayah)` | lookup SK: kode_kelurahan_saat_pesan -> kode_kelurahan, default -1 |
| SF12 | `spoon_final/SF12_mapping_input_pemesanan_oltp.png` | `5ae986698db0defc` | `etl/pentaho/tr_fact_pelayanan.ktr (langkah pemesanan OLTP)` | SQL sumber OLTP |
| SF13 | `spoon_final/SF13_mapping_output_fact_pelayanan_donor.png` | `c0295c89e1b3432c` | `etl/pentaho/tr_fact_pelayanan.ktr (langkah fact_pelayanan_donor)` | kunci id_pemesanan dan pemetaan kolom fakta |
| SF14 | `spoon_final/SF14_koneksi_variabel_sandi_tersamar.png` | `9db08371dfe0ec11` | `koneksi DW_DEMO (identifier teknis)` | host/port/user berupa variabel; kolom sandi tersamar, nilai di .ktr = ${DEMO_ETL_PASSWORD} |
| SF15 | `spoon_final/SF15_execution_job_metrics.png` | `9920551fcf9a3842` | `run job dari Spoon 30-11-2026 00.07` | semua entri Success; kolom Filename = folder UAS_BASDAT_... |
| SF16 | `spoon_final/SF16_execution_logging_rekonsiliasi.png` | `5f5caa8229fbfe26` | `run job dari Spoon 30-11-2026 00.07` | jumlah baris per langkah (F3 W=34016), rekonsiliasi 12 baris ke lulus, etl_run O=1, result=true |
| SF18 | `spoon_final/SF18_tr_cek_rekonsiliasi.png` | `e18cc9a32e75d3cd` | `etl/pentaho/tr_cek_rekonsiliasi.ktr` | rekonsiliasi R1-R11: selisih != 0 -> STOP, lainnya lulus |
| SF19 | `spoon_final/SF19_tr_etl_selesai.png` | `9381320a4c309ccc` | `etl/pentaho/tr_etl_selesai.ktr` | pencatatan etl_run |
| WF01 | `workbench_final/WF01_schema_nama_sistem.png` | `cf28e44bc7b90e0c` | `olap/mondrian/udd_dw_demo.xml` | name schema = Sistem Informasi Manajemen Donor dan Persediaan Darah UDD; 3 cube; 5 dimensi |
| WF02 | `workbench_final/WF02_WF05_cube_pelayanan_measure_caption.png` | `1dd9f6f65fe81880` | `olap/mondrian/udd_dw_demo.xml` | cube Pelayanan Donor, Table fact_pelayanan_donor, measure Jumlah Pemesanan caption Jumlah Pendaftaran Jadwal Donor |
| WF03 | `workbench_final/WF03_WF04_hierarki_wilayah_waktu.png` | `50066fe6be4eca7f` | `olap/mondrian/udd_dw_demo.xml` | hierarki Waktu (Tahun..Tanggal) dan Wilayah (Cakupan..Kelurahan), level Cakupan |
| WF06 | `workbench_final/WF06_cube_penyumbangan_persediaan.png` | `f9e7893cee303aeb` | `olap/mondrian/udd_dw_demo.xml` | cube Penyumbangan dan Persediaan Harian; calculated member Stok Akhir Periode |
| WF07 | `workbench_final/WF07_mdx_penyumbangan_golongan_2025.png` | `4fcde2628d45cd66` | `kueri MDX sesi (lihat 06_PANDUAN_PRESENTASI_DEMO.md)` | A 70/27,800; AB 21/8,550; B 57/21,850; O 100/39,400 |

Catatan kode gabungan: satu file dapat memuat dua kode. `WF02_WF05_...png` = WF02 (cube Pelayanan Donor, Table) dan WF05 (measure + caption); `WF03_WF04_...png` = WF03 (hierarki Wilayah) dan WF04 (hierarki Waktu). Jadi WF01-WF07 lengkap dalam 5 file.

## Simulasi dari folder UTS utama (30-11-2026 01.02-01.07 WIB, sesudah merge lokal `main` = `e99b227`)
| Kode | File | SHA-256 | Isi |
|---|---|---|---|
| SIM01 | `simulasi_main/SIM01_spoon_job_dari_folder_utama.png` | `e166d17b7d03c9ee` | job `jb_demo_muat_penuh` dibuka lewat File > Open dari folder utama dan dijalankan; 10 entri Success; kolom Filename `file:///C:/Users/fawwaz/On...` (OneDrive, bukan worktree) |
| SIM02 | `simulasi_main/SIM02_workbench_mdx_dari_folder_utama.png` | `9596130ddc580af4` | kueri MDX WF07 pada `udd_dw_demo.xml` folder utama (daftar file terakhir Workbench `lastUsedUrl1` = folder utama): A 70/27,800; AB 21/8,550; B 57/21,850; O 100/39,400 |
| SIM03 | `simulasi_main/SIM03_spoon_dibuka_ulang_tanpa_tab_lama.png` | `40d8dad2309e9e34` | Spoon dibuka ulang dengan path folder utama sesudah `OpenLastFile=N`: hanya tab Welcome + job |

Tangkapan pertama SIM01 (00.59) tidak dipakai karena Spoon memulihkan tab worktree lama (kolom Filename menunjuk worktree).

Tidak diambil, dengan alasan:
- SF17 (Step Metrics transformasi tunggal): jumlah baris per langkah sudah tampil di SF16; menjalankan transformasi fakta terpisah hanya menulis ulang DW tanpa bukti baru.
- Dialog koneksi Workbench: berisi sandi pembaca; sengaja tidak ditangkap.
- Arsip lama: `spoon/` (29-11-2026, lokasi Temp) dan W01-W06 lama tidak dipakai sebagai bukti final.

## Dashboard Analisis Donor sesudah perapian UI (30-11-2026, Laravel dari folder utama, `php artisan serve` port 8000)
Diambil dengan `scripts/uas/e2e/shot_final_ui.py` (Playwright, login ADMIN sintetis; sandi dibaca dari folder rahasia dan tidak tampil). Tidak memuat identitas pendonor. Arsip tampilan sebelumnya: `ui_dashboard_final/sebelum/` (F01, F04, F05, F06; screenshot lama di `laravel/` tidak diubah).

| Kode | File | SHA-256 | Isi |
|---|---|---|---|
| D01 | `ui_dashboard_final/sesudah/D01_bagian_atas_ringkas.png` | `a867696c9480e60c` | judul "Analisis Donor", baris "Data sintetis · Diperbarui 30 November 2026, 01.01 WIB", filter, KPI pelayanan |
| D02 | `ui_dashboard_final/sesudah/D02_kecamatan_kota_surabaya.png` | `3a1fe5a505a10b38` | 31 kecamatan Kota Surabaya tampil sendiri (termasuk Sambikerep 1/1/0), tanpa baris digabung |
| D03 | `ui_dashboard_final/sesudah/D03_kelurahan_rungkut.png` | `404bf49fb2bb1d54` | 6 kelurahan Rungkut, jumlah pendaftaran 45 (= SQL warehouse) |
| D04 | `ui_dashboard_final/sesudah/D04_persediaan_2026-10-31_tanpa_bintang.png` | `9aab3b4120fafc27` | persediaan 31-10-2026 tanpa tanda `*` dan tanpa kotak badge; stok rendah = angka merah, ambang belum ditetapkan = angka bergaris titik (tooltip) |
| F01 | `ui_dashboard_final/sesudah/F01_analisis_semua_tahun.png` | `db24855720f8b7c3` | halaman penuh, semua tahun (dari E2E 57/57, sesudah perapian teks 01-12-2026) |
