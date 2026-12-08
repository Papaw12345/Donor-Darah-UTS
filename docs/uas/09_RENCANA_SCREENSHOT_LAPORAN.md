# Rencana screenshot laporan dan demo

Sumber: `_uas_sources/01_RUBRIK_UAS/Penilaian UAS BD.pdf` (rubrik), `LAPORAN PROJECT BASIS DATA (1).docx` (template bab), `docs/uas/05_MATRIKS_MATERI_KULIAH.md` (halaman materi).
Folder simpan: `docs/uas/evidence/laporan_final/`. Nama file: `<kode>_<isi>.png`, contoh `V2_03_job_kjb.png`.
Semua screenshot diambil SESUDAH A1 selesai (fact_unit_darah), karena angka dan struktur DW berubah.

## Alur pengambilan (sama dengan urutan membangun DW)
1. Desain DW (star schema) -> 2. DDL di MySQL -> 3. ETL Pentaho -> 4. Hasil load dan rekonsiliasi -> 5. OLAP (Workbench, JPivot) -> 6. Dashboard Laravel -> 7. Fitur website per peran -> 8. Pengujian.

## Daftar screenshot

### Bab IV Perancangan sistem (rubrik: desain & pemodelan 15%)
| Kode | Isi | Cara | Catatan |
|---|---|---|---|
| IV_01 | ERD OLTP | MySQL Workbench > Reverse Engineer `udd_g2_test` | tabel inti saja kalau terlalu besar |
| IV_02 | Arsitektur sistem: OLTP -> ETL -> DW -> Laravel / Mondrian | diagram | gambar, bukan screenshot |

### Bab V Implementasi data warehouse
**5.1 Perancangan DW (rubrik 15%)**
| Kode | Isi | Cara |
|---|---|---|
| V1_01 | Star schema F1 pelayanan donor: waktu, wilayah, profil | diagram dari DDL |
| V1_02 | Star schema F2 unit darah: waktu dibuat, komponen, golongan | diagram dari DDL |
| V1_03 | Star schema F3 persediaan harian: waktu, komponen, golongan | diagram dari DDL |
| V1_04 | Tabel di `udd_dw_demo` (daftar tabel + jumlah baris) | HeidiSQL / `SHOW TABLES` |
| V1_05 | Struktur satu fact (kolom, PK, FK) | HeidiSQL tab Struktur `fact_unit_darah` |

Tiap star diberi satu tabel teks: grain, 3 dimensi, measure, pertanyaan bisnis yang dijawab.

**5.2 ETL (rubrik 10%: cleaning, missing value, tipe data, pemuatan)**
| Kode | Isi | Cara |
|---|---|---|
| V2_01 | Job `jb_demo_muat_penuh.kjb` (urutan dimensi -> fact -> rekonsiliasi) | Spoon, kanvas job |
| V2_02 | Transformasi dimensi, mis. `tr_dim_wilayah` | Spoon, kanvas |
| V2_03 | Missing value: domisili kosong -> `sk_wilayah = -1` | Spoon, dialog step yang menanganinya |
| V2_04 | Transformasi tipe data: tanggal -> `sk_waktu` (yyyymmdd), kelompok usia | Spoon, dialog step |
| V2_05 | Transformasi fact F1 (penyebab tidak lolos dari nilai vital) | Spoon, kanvas + dialog |
| V2_06 | Transformasi fact F2 baru `tr_fact_unit_darah` (status kedaluwarsa dihitung dari tanggal) | Spoon, kanvas + dialog |
| V2_07 | Transformasi F3 persediaan harian (snapshot) | Spoon, kanvas |
| V2_08 | Mekanisme load: Table output / Insert-Update dan opsi truncate | Spoon, dialog step output |
| V2_09 | Job berhasil dijalankan (log Kitchen/Spoon, semua step hijau) | Spoon tab Execution / log |
| V2_10 | Tabel `etl_run` status SUKSES | HeidiSQL |
| V2_11 | Rekonsiliasi OLTP = DW (15 KPI, selisih 0) | hasil `tr_cek_rekonsiliasi` / query |

**5.3 OLAP (rubrik demo 20%: drill-down, roll-up, slice/dice)**
| Kode | Isi | Cara |
|---|---|---|
| V3_01 | Schema Workbench: pohon cube, dimensi, hierarki, measure | Workbench |
| V3_02 | MDX Query Editor dengan hasil | Workbench |
| V3_03 | JPivot: tampilan awal cube | Tomcat 8090 |
| V3_04 | Drill-down wilayah: Kota -> Kecamatan -> Kelurahan | JPivot |
| V3_05 | Roll-up kembali ke Kota | JPivot |
| V3_06 | Slice: satu tahun | JPivot |
| V3_07 | Dice / pivot (swap axes) | JPivot |
| V3_08 | Cube unit darah: dipakai vs kedaluwarsa per komponen | JPivot |

### Bab VI Implementasi sistem (rubrik website 10%)
| Kode | Isi | Cara |
|---|---|---|
| VI_01 | Login | browser |
| VI_02..VI_08 | Halaman per peran: Pendonor (daftar jadwal, kuesioner, riwayat), Petugas (check-in, seleksi, pengambilan darah, unit, distribusi, persediaan), Admin (jadwal, petugas, pertanyaan, ambang) | browser, satu screenshot per fitur di tabel 3.1 |
| VI_20 | Dashboard Analisis Donor (bagian atas, penanda data sintetis) | `/admin/analitik` |
| VI_21 | Grafik per pertanyaan pimpinan (lihat audit fact bagian 4, satu grafik per pertanyaan) | `/admin/analitik` |
| VI_22 | Filter tahun / golongan (slice di dashboard) | `/admin/analitik` |
| VI_23 | Rincian wilayah sampai kelurahan (drill di dashboard) | `/admin/analitik` |
| VI_24 | Potongan kode integrasi: koneksi `dw` + query `AnalitikDw` | editor, untuk lampiran |

### Bab VII Pengujian
| Kode | Isi | Cara |
|---|---|---|
| VII_01 | Tabel blackbox (teks, bukan screenshot) + screenshot pesan validasi penting (mis. pengambilan sebelum check-in ditolak) | browser |
| VII_02 | Query DW vs dashboard: angka sama | HeidiSQL berdampingan dengan dashboard |
| VII_03 | Query DW vs MDX: angka sama | HeidiSQL + Workbench |
| VII_04 | PHPUnit lulus | terminal |

### Bab VIII Hasil dan pembahasan (rubrik insight 5%)
Pakai ulang VI_21: tiap grafik diberi satu kalimat insight dan satu keputusan yang didukung.

## Sudah ada vs perlu diambil ulang
- Ada di `docs/uas/evidence/` (spoon, workbench_final, laravel, ui_dashboard_final): versi lama dengan `fact_penyumbangan`, nama akun lama, data sebelum B1. Semua V, VI_2x, dan VII_02/03 harus diambil ulang.
- Bisa dipakai ulang bila tampilan tidak berubah: IV_01 (setelah dicek), VI_01..VI_08 (cek nama akun baru).
