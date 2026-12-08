# Data sintetis dan alur OLTP -> ETL -> Data Warehouse

Diverifikasi 30-11-2026 dengan SQL aktual pada MySQL TEST 3307 (hanya SELECT) dan konfigurasi efektif Laravel dari folder UTS utama. Log: `docs/uas/evidence/hasil_uji_main/15_cek_aturan_oltp.txt`, `16_jejak_oltp_ke_dw.txt`. Seluruh data adalah **sintetis**; tidak ada data pendonor UDD nyata.

## 1. Arsitektur singkat
| Lapisan | Isi | Lokasi |
|---|---|---|
| Aplikasi OLTP | Laravel (CRUD UTS + G2 wilayah) menulis dan membaca `udd_g2_test` | koneksi `mysql` = 127.0.0.1:3307/`udd_g2_test` |
| Data warehouse | star schema terpisah: 5 dimensi, 3 fakta | `udd_dw_demo` (DDL `database/warehouse/01_ddl_dw_demo.sql`) |
| ETL | Pentaho PDI: job `jb_demo_muat_penuh.kjb` + 11 transformasi; extract dari `udd_g2_test`, lookup surrogate key, Insert/Update ke `udd_dw_demo`, rekonsiliasi | `etl/pentaho/` |
| OLAP | Mondrian schema 3 cube, JPivot di Tomcat 8090, Schema Workbench untuk MDX | `olap/mondrian/` |
| Dashboard Laravel | halaman Analisis Donor membaca SQL ke tabel fakta/dimensi lewat koneksi `dw` (akun baca-saja) | `app/Support/Dw/AnalitikDw.php` |

## 2. Cara data masuk ke OLTP
1. **Python** `scripts/uas/sintetis/gen_dummy_oltp_v2.py --seed 7` membangkitkan 400 pendonor utama + 12 pendonor kasus tepi (fixture), jadwal 2024-01-02 s.d. 2026-12-10, dan seluruh riwayat transaksi. Hasil deterministik (dua kali dibangkitkan, 13 CSV identik).
2. **CSV** adalah keluaran generator (satu file per tabel, ID eksplisit).
3. **Importer PHP** `scripts/uas/sintetis/import_sintetis.php` memuat CSV ke `udd_g2_test`. Importer berhenti kecuali koneksi terbukti `udd_g2_test` @ port 3307 dengan datadir runtime TEST; ia mengosongkan isi DB TEST lalu memuat ulang (bukan untuk database lain).
4. **Seeder Laravel** hanya untuk data referensi: master wilayah (`WilayahKepmendagriSeeder` dari CSV Kepmendagri berhash), 41 pertanyaan kuesioner, konfigurasi pemicu. Transaksi **tidak** dimasukkan lewat seeder dan tidak lewat formulir website.
5. **Pentaho** membaca OLTP tersebut dan memuat warehouse.

**Ambang persediaan (diubah 8 Desember 2026).** `jumlah_minimum` di `ambang_persediaan` dihitung dengan Permenkes 91/2015 hlm. 191–192 metode 2: rerata unit didistribusikan per hari per komponen dan golongan (ABO + Rh) dikali 3 hari stok (`N_HARI_STOK`, angka terkecil dari contoh 3, 4, atau 7 hari di hlm. 192), dibulatkan ke atas. Pasangan tanpa riwayat distribusi tidak diberi ambang. Sebelumnya ambang dipilih acak dari 2, 3, 5, atau 8 tanpa sumber. Hlm. 191–192 ditulis untuk BDRS, jadi penerapannya ke UDD adalah analogi. Hasilnya 26 baris ambang, semuanya bernilai 1, karena volume distribusi sintetis kecil (paling banyak sekitar 0,2 unit per hari per pasangan). Di database TEST hanya tabel `ambang_persediaan` yang diganti (tanpa importer penuh), lalu `fact_persediaan_harian` dikosongkan dan dimuat ulang, karena ETL F3 tidak memperbarui baris yang sudah ada. Bukti: `docs/uas/evidence/ui_dashboard_final/07_ambang_permenkes.txt`.

Generator dan importer hanya dijalankan untuk persiapan atau pemulihan. `php artisan serve` tidak menjalankan migration, seeder, importer, atau reset (tidak ada pemanggilan `migrate`/`db:seed`/`truncate` di `app/`, `bootstrap/`, `routes/`, `config/`, `composer.json`). Checksum 67 tabel sebelum dan sesudah seluruh uji 30-11-2026 identik (kecuali log `etl_run`).

## 3. Isi OLTP aktual (`udd_g2_test`, 30-11-2026)
| Tabel | Baris | Distribusi |
|---|---:|---|
| akun | 419 | 412 PENDONOR, 6 PETUGAS, 1 ADMIN; semua email `sintetis.*@contoh.test` |
| pendonor | 412 | 216 LAKI_LAKI, 196 PEREMPUAN |
| jadwal_pelayanan | 365 | 2024-01-02 s.d. 2026-12-10 |
| pemesanan_donor | 1.266 | SELESAI 1.038, DIBATALKAN 91, TIDAK_HADIR 82, DIHENTIKAN_PRASELEKSI 47, TERJADWAL 8 |
| kuesioner_pradonasi / jawaban_kuesioner | 1.175 / 48.175 | 41 jawaban per kuesioner |
| seleksi_donor | 1.038 | LAYAK 877, DITUNDA 121, DITOLAK 40 |
| penyumbangan | 877 | BERHASIL 831, GAGAL 46 |
| unit_komponen_darah | 1.691 | DIDISTRIBUSIKAN 1.158, TERSEDIA 446, DITOLAK 57, MENUNGGU_PELULUSAN 30 |
| wilayah_administrasi | 91.614 | master Kepmendagri + kode khusus uji |

Laravel dari folder utama membaca data yang sama: `php artisan tinker` menunjukkan koneksi `mysql` = 127.0.0.1:3307/`udd_g2_test`, `dw` = 127.0.0.1:3307/`udd_dw_demo`, tanpa config cache; `pendonor` = 412, `fact_pelayanan_donor` = 1.266; kartu dashboard E2E menampilkan 1.266 pendaftaran dan 408 pendonor yang mendaftar (`10_r3_laragon_autorun_e2e_normal.txt`).

## 4. Verifikasi aturan bisnis pada data hasil impor
`scripts/uas/runtime/cek_aturan_oltp.sql` (20 cek, hanya SELECT; setiap baris = jumlah pelanggaran):
| Aturan | Pelanggaran |
|---|---:|
| R1 interval donor ulang Whole Blood >= 2 bulan kalender (antara donor BERHASIL, tanggal jadwal) | **2** |
| R2 frekuensi tahunan <= 6 (laki-laki) / <= 4 (perempuan), tahun kalender | 0 |
| R3 usia >= 17 tahun pada tanggal jadwal | 0 |
| R4-R8 kronologi: pesan sebelum jadwal berakhir; check-in di dalam jam_mulai..jam_selesai; kuesioner sebelum check-in; seleksi sesudah check-in; penyumbangan sesudah seleksi | 0 |
| R9-R11 hasil seleksi: penyumbangan hanya dari LAYAK; setiap LAYAK punya penyumbangan; seleksi hanya pada pemesanan SELESAI | 0 |
| R12-R16 unit: hanya dari penyumbangan BERHASIL; golongan unit = golongan pendonor; kedaluwarsa > pembuatan >= pengambilan; distribusi sesudah pelulusan; setiap BERHASIL punya unit | 0 |
| Foreign key F1, F2, F3: tidak ada baris yatim; kode kelurahan ada di master wilayah | 0 |

**Temuan R1:** generator memakai jeda 60 hari (`gen_dummy_oltp_v2.py` baris 121), bukan 2 bulan kalender seperti aplikasi (`addMonthsNoOverflow(2)`). Akibatnya 2 dari 831 donor berhasil terjadi 1 hari sebelum batas (penyumbangan #75: donor sebelumnya 2025-12-06, jadwal 2026-02-05, batas 2026-02-06; #187: 2024-06-18 -> 2024-08-17, batas 2024-08-18). Aplikasi sendiri menolak pemesanan seperti ini (test `Phase7DPemesananTest`, `Phase7HDonorBerikutnyaTest`). Dataset dipertahankan sebagai keputusan konservatif pemilik (30-11-2026) agar angka demo, KPI, dan screenshot tetap konsisten, **bukan** karena kedua pelanggaran dianggap memenuhi aturan. Keduanya tetap temuan kualitas data yang diketahui (`07_MASALAH_TERBUKA.md` butir 12); data sintetis **tidak** memenuhi seluruh aturan tanpa pengecualian.

## 5. Jejak satu transaksi OLTP -> ETL -> fakta -> OLAP
Revisi A1 (8-12-2026, data sesudah B1 dan ganti nama akun; diperiksa SELECT-only). Contoh: **unit #51** dari penyumbangan #25. Identitas pribadi tidak ditampilkan.

**OLTP (`udd_g2_test`):** penyumbangan #25 BERHASIL dan menghasilkan 2 unit, #50 PRC dan #51 TC, golongan A POSITIF. Unit #51 dibuat 2026-10-06, kedaluwarsa 2026-10-11, lulus pelulusan 2026-10-08, didistribusikan 2026-10-09 (status DIDISTRIBUSIKAN).

**ETL (`tr_fact_unit_darah.ktr`):** Table Input `udd_g2_test.unit_komponen_darah` dengan parameter `TGL_ACUAN` (dari `etl_parameter.tgl_acuan`, 2026-12-07); Stream Lookup `sk_waktu` (tanggal pembuatan), `sk_komponen` (`id_jenis_komponen`), `sk_golongan` (`id_golongan_darah`); Insert/Update ke `fact_unit_darah` dengan kunci `id_unit` (ETL diulang tidak menggandakan baris, status yang berubah ikut diperbarui). Sejak keputusan A12 (8 Desember 2026), Table Input juga menelusuri `penyumbangan` → `seleksi_donor` → `pemesanan_donor` → `udd_dw_demo_kunci.peta_pendonor` untuk mengisi `kunci_pendonor` (pseudonim, bukan dimension), sehingga jumlah orang per golongan darah dapat dihitung dengan `COUNT(DISTINCT kunci_pendonor)`.

| Sisi | id_unit | Waktu | Komponen | Golongan | Status | Hari sampai distribusi |
|---|---|---|---|---|---|---|
| OLTP | 51 | dibuat 2026-10-06 | TC | A POSITIF | DIDISTRIBUSIKAN 2026-10-09 | 3 |
| DW `fact_unit_darah` | 51 | `sk_waktu` 20261006 | `sk_komponen` 3 = TC | `sk_golongan` 1 = A POSITIF | `didistribusikan` 1, lainnya 0 | `hari_sampai_distribusi` 3 |

**OLAP:** unit ini masuk sel TC x 2026 x A pada cube `Unit Darah`. Pembanding yang diuji (D6, `20_rekonsiliasi_mdx_dw_oltp.sql`): TC dibuat 2025 = 123 unit, didistribusikan 92, kedaluwarsa 25; SQL DW = OLTP = MDX Mondrian 3.5 dan 3.14 (`olap/mondrian/hasil/`).

**Rekonsiliasi (dua mekanisme berbeda):**
- Di dalam job ETL, `tr_cek_rekonsiliasi.ktr` menjalankan **18 pemeriksaan** DW terhadap SQL independen ke OLTP (termasuk R4-R4e jumlah unit per status, R4f pendonor per unit, dan R12-R12c penyebab seleksi ditunda); bila ada selisih job berhenti. Run Kitchen tag `a12_kunci_f2`: 18 baris selisih 0.
- Di luar ETL, skrip `scripts/uas/runtime/integritas.py` memeriksa FK fakta, jumlah baris (F1 1.278, F2 1.708, F3 34.304), grain unik F2 dan F3, dan KPI D1-D13 DW vs OLTP: gagal 0 (8-12-2026).

Dashboard Laravel membaca tabel fakta yang sama lewat SQL (koneksi `dw`), bukan lewat Mondrian.

## 6. Transaksi baru dan pembaruan warehouse
Transaksi yang dibuat lewat website (mis. CRUD jadwal, pemesanan) masuk ke OLTP yang sama (`udd_g2_test`). Warehouse **tidak** diperbarui real-time: dashboard dan JPivot baru berubah sesudah job Pentaho dijalankan lagi (Spoon > Run, atau Kitchen lewat `demo_pdi.ps1`). Job memakai Insert/Update berbasis business key sehingga aman dijalankan ulang.

## 7. Jawaban singkat untuk presentasi
- **Mengapa data sintetis?** Analisis DW butuh riwayat bertahun-tahun (2024-2026) dengan ribuan transaksi; data pendonor nyata adalah data kesehatan pribadi dan tidak boleh dipakai.
- **Mengapa tidak input manual?** 1.266 pendaftaran, 1.038 seleksi, 877 penyumbangan, 1.691 unit dengan aturan interval, frekuensi, jadwal dan seleksi; memasukkannya lewat website satu per satu tidak realistis dan sulit diulang.
- **Bagaimana aturan bisnis dipenuhi?** Generator membangkitkan riwayat mengikuti aturan aplikasi (usia, kapasitas, kronologi, seleksi -> penyumbangan -> unit), lalu hasil impor diperiksa dengan SQL: 19 dari 20 aturan tanpa pelanggaran; aturan interval 2 bulan kalender dilanggar 1 hari pada 2 baris karena generator memakai 60 hari. Itu temuan kualitas data yang diketahui; dataset dipertahankan agar demo konsisten, dan aplikasi sendiri menolak pemesanan seperti itu (bagian 4).
- **Bagaimana data masuk ke OLTP?** Python -> CSV -> importer PHP ke `udd_g2_test` (dengan pengaman database TEST); seeder hanya untuk referensi.
- **Mengapa OLTP dan DW dipisah?** OLTP dioptimalkan untuk transaksi harian dan aturan bisnis; DW untuk analisis lintas waktu, wilayah, golongan tanpa membebani OLTP.
- **Bagaimana ETL Pentaho bekerja?** Extract SQL dari OLTP, transform (kelompok usia, lookup surrogate key dimensi, validasi kode wilayah), load Insert/Update ke fakta, lalu 12 pemeriksaan rekonsiliasi di dalam job (berhenti bila selisih). Secara terpisah, `integritas.py` membandingkan 15 KPI DW vs OLTP.
- **Bagaimana hasilnya dipakai?** Mondrian/JPivot untuk OLAP (drill-down, roll-up, slice, dice, pivot) dan MDX di Workbench; Laravel menampilkan KPI dengan SQL ke tabel fakta yang sama. Angka keduanya diuji identik.
