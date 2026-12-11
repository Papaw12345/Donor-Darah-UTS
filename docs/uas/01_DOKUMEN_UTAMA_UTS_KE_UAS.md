> Salinan dokumen utama untuk repository (versi final 29-11-2026). Sumber penyusunan: `_uas_sources/00_HANDOFF_AUDIT/` (tidak di-commit). Data analisis adalah DATA SINTETIS.

# Pengembangan Sistem Informasi Manajemen Donor dan Persediaan Darah dari UTS ke UAS

Dokumen utama UAS Basis Data. Versi: 29 November 2026 (checkpoint J). Semua angka analisis berasal dari **DATA SINTETIS** yang dibangkitkan program, bukan data pendonor nyata UDD.

Acuan kode:
- UTS (baseline): repository `Papaw12345/Donor-Darah-UTS`, branch `main`, commit `d6cd6dd28d67c79f4673353240cb4d92609699f5` (diverifikasi `git ls-remote` 29-11-2026).
- UAS (DEVELOPMENT): `main@d6cd6dd` + patch G2 v5 + patch dashboard v4 + patch K + patch G2-UI. Bukti bahwa salinan DEVELOPMENT identik dengan hasil penerapan keempat patch: Lampiran F.
- **Status final (30-11-2026):** perubahan UAS menjadi 9 commit (`63bb742` ... `e99b227`) dan di-merge lokal secara fast-forward ke `main` oleh pemilik; HEAD `main` = `e99b227`; belum di-push ke GitHub. Istilah "DEVELOPMENT" dan "salinan integrasi" di dokumen ini menunjuk lingkungan sebelum merge (riwayat). Uji final dari folder UTS utama: `docs/uas/04_HASIL_PENGUJIAN_FINAL.md` bagian STATUS FINAL.
- Diagram dalam dokumen ini adalah **diagram dokumentasi** (Mermaid), bukan screenshot aplikasi. Screenshot aplikasi tercantum di Lampiran A dengan ID bukti.

---

## Peta lokasi (berlaku untuk seluruh dokumen ini)
| Rujukan lama di dokumen | Lokasi sekarang |
|---|---|
| `_demo_evidence/...`, `udd_g2_dev/_demo_evidence/...` | runtime `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\udd_g2_dev\_demo_evidence` (bukti per tahap, tidak di-commit) |
| `DEMO_PAKET/...`, `DEMO_PAKET_2026-11-29/...` | arsip `_uas_sources/00_HANDOFF_AUDIT/DEMO_PAKET_2026-11-29/` dan `C:\Users\fawwaz\UAS_BASDAT_DEMO_ARSIP_2026-11-29` (tidak di-commit) |
| bukti final | `docs/uas/evidence/` |
| `dw_demo/...` | `database/warehouse/`, `etl/pentaho/`, `olap/mondrian/` (lihat `docs/uas/ARTEFAK_INDEX.md`) |

## Bab 1. Pendahuluan dan masalah bisnis
UDD mengelola pendonor, jadwal pelayanan, kuesioner pradonasi, seleksi, penyumbangan, unit komponen darah, dan persediaan (`docs/01_PROJECT_CONTEXT.md`, bagian Permasalahan dan Tujuan Sistem). Sistem UTS menjawab kebutuhan **operasional** (mencatat dan memproses transaksi). Ia belum menjawab pertanyaan **analitik** lintas waktu dan wilayah, misalnya:
1. Berapa pendaftaran jadwal donor dan berapa yang benar-benar hadir, lolos seleksi, dan berhasil?
2. Dari wilayah mana pendonor berasal, khususnya Kota Surabaya sebagai kota fokus, dibanding luar kota?
3. Berapa donor berhasil, berapa orang berbeda, dan berapa volume darah per golongan dan per periode?
4. Bagaimana persediaan per komponen dan golongan berubah, dan kapan berada pada atau di bawah jumlah minimum?

## Bab 2. Sistem UTS sebagai baseline
### 2.1 Arsitektur
Laravel 13 (PHP 8.3), MySQL (operasional, port 3306, Laragon), tiga peran: PENDONOR, PETUGAS, ADMIN. Satu database OLTP `db_donor_darah_udd`.

### 2.2 Tabel yang sudah ada sejak UTS (17 migration, semuanya di `main@d6cd6dd`)
`akun`, `golongan_darah`, `jenis_komponen_darah`, `jadwal_pelayanan`, `pertanyaan_kuesioner`, `pendonor`, `petugas`, `pemesanan_donor`, `kuesioner_pradonasi`, `jawaban_kuesioner`, `seleksi_donor`, `penyumbangan`, `ambang_persediaan`, `unit_komponen_darah`, `pemberitahuan` (`database/migrations/2026_09_13_000000` s.d. `000014`), ditambah revisi UTS tinjauan kuesioner pradonasi `2026_11_28_000001_add_tinjauan_kuesioner_columns` dan `2026_11_28_000002_add_dihentikan_praseleksi_to_status_pemesanan`.
**Catatan:** dua migration 2026-11-28 adalah revisi UTS (permintaan dosen pada tahap UTS), sudah ada di `main`, **bukan** perubahan UAS.

### 2.3 Fitur yang sudah ada sejak UTS (tidak diklaim sebagai fitur UAS)
Registrasi pendonor, profil, jadwal pelayanan, pendaftaran jadwal donor (tabel `pemesanan_donor`), kuesioner pradonasi dan tinjauan petugas, kode check-in, seleksi donor, penyumbangan, unit komponen, pelulusan, distribusi, persediaan dan persediaan rendah (dihitung, tanpa tabel stok), pemanggilan pendonor, pemberitahuan, dashboard per peran.

## Bab 3. Analisis kebutuhan UAS dan KPI
| Pertanyaan | KPI | Definisi | Sumber |
|---|---|---|---|
| Pelayanan | Total pendaftaran donor darah | COUNT pemesanan_donor | F1 |
| | Total pendonor | COUNT DISTINCT pendonor (kunci pseudonim) | F1 |
| | Tingkat kehadiran pendonor (check-in) | pendaftaran dengan waktu_checkin terisi / pendaftaran | F1 |
| | Tingkat pendaftaran yang berakhir donor berhasil | pendaftaran berhasil / pendaftaran | F1 |
| Domisili | Sebaran pendaftaran per cakupan, kab/kota, kecamatan, kelurahan | snapshot domisili saat mendaftar | F1 + dim_wilayah |
| Pemakaian unit darah | Unit darah dibuat; persentase didistribusikan; persentase kedaluwarsa; persentase tidak lulus pelulusan; rata-rata hari sampai didistribusikan | per unit komponen darah, tanggal pembuatan unit | F2 |
| Persediaan | Jumlah persediaan per tanggal, komponen, golongan; golongan dengan persediaan rendah | stok efektif as-of 23:59:59; rendah = stok <= jumlah minimum | F3 |
Matriks lengkap masalah -> KPI -> fakta -> visual: `DEMO_PAKET_2026-11-29/00_dokumen/F_MATRIKS_ISTILAH_DAN_KPI.md`.

## Bab 4. Pengembangan CRUD dan struktur wilayah (G2)
### 4.1 Perubahan database OLTP
| Objek | Sebelum (UTS) | Sesudah (UAS G2) | Alasan bisnis | File |
|---|---|---|---|---|
| Tabel `wilayah_administrasi` | tidak ada | `kode` varchar(13) PK, `nama`, `tingkat` ENUM(PROVINSI, KABUPATEN_KOTA, KECAMATAN, KELURAHAN_DESA), `kode_induk` FK ke dirinya (RESTRICT), `sumber_data` | domisili terstruktur sesuai kode resmi agar dapat dianalisis per wilayah | `database/migrations/2026_11_29_000001_create_wilayah_administrasi_table.php` |
| `pendonor.kode_kelurahan` | alamat hanya teks | kolom nullable + FK ke `wilayah_administrasi` | domisili terkini pendonor | `2026_11_29_000002_add_domisili_kelurahan_columns.php` |
| `pemesanan_donor.kode_kelurahan_saat_pesan` | tidak ada | kolom nullable + FK | **snapshot** domisili saat pendaftaran jadwal | sama |
Kolom baru nullable: data UTS lama tetap sah (domisili "belum terpetakan"). Uji migration pada salinan skema UTS: Lampiran F.4.

### 4.2 Relasi
```mermaid
erDiagram
  wilayah_administrasi ||--o{ wilayah_administrasi : "kode_induk"
  wilayah_administrasi ||--o{ pendonor : "kode_kelurahan"
  wilayah_administrasi ||--o{ pemesanan_donor : "kode_kelurahan_saat_pesan"
  pendonor ||--o{ pemesanan_donor : "id_pendonor"
```

### 4.3 Perubahan form dan alur
| Fitur | Sebelum | Sesudah | Lokasi kode (DEVELOPMENT) | Bukti |
|---|---|---|---|---|
| Registrasi | alamat teks | + pilihan bertingkat Provinsi > Kabupaten/Kota > Kecamatan > Kelurahan/Desa (opsional selama masa transisi `udd.domisili_wajib`) | `app/Http/Controllers/AuthController.php:29,78`; `resources/views/auth/register.blade.php:98-102`; `resources/views/partials/wilayah-select.blade.php` | C01 (sebelum) vs C02 (sesudah) |
| Profil | alamat teks | + domisili administratif; pesan bila belum terpetakan | `PendonorProfileController.php:24,48`; `pendonor/profile.blade.php:56-62` | test `G2WilayahDomisiliTest` |
| Pendaftaran jadwal | tanpa wilayah | menyimpan `kode_kelurahan_saat_pesan` = domisili pendonor saat itu | `PendonorPemesananController.php:153` | test G2 |
| Validasi | - | kode harus tingkat kelurahan, ada di master, dan rantai induk konsisten | `app/Support/DomisiliWilayah.php:38-65` | 5 test registrasi G2 |
| API pilihan | - | `GET /wilayah/anak` (baca-saja) | `routes/web.php:39-42`, `WilayahController` | test race AJAX |
Perapian tampilan registrasi (patch G2-UI): judul bagian "Kontak dan pekerjaan (lanjutan)" diganti; bagian kini Alamat > Domisili administratif > Kontak dan pekerjaan (test `test_registration_sections_are_ordered_without_continuation_heading`).

### 4.4 Mengapa menyimpan snapshot domisili saat pendaftaran
Pendonor dapat pindah domisili. Analisis "dari mana pendonor yang dilayani pada tanggal X" harus memakai domisili **pada saat** pendaftaran, bukan domisili terkini. Karena itu `pemesanan_donor` menyimpan kode kelurahan saat mendaftar, dan ETL memakai kolom ini, tidak pernah `pendonor.kode_kelurahan` terkini. Pendaftaran lama (sebelum G2) bernilai NULL dan masuk anggota "Domisili belum terpetakan" (SK -1).

### 4.5 Fokus Surabaya tanpa melarang pendonor luar kota
Validasi registrasi menerima seluruh kode kelurahan nasional (test `test_registration_accepts_donor_outside_udd_area`). Fokus Kota Surabaya (35.78) hanya **parameter analitik** ETL (`KODE_FOKUS`, tabel `etl_parameter`), yang membentuk atribut `cakupan_analitik` (kota fokus / luar kota fokus / belum terpetakan) pada `dim_wilayah`. Status: kandidat, belum keputusan resmi UDD.

## Bab 5. Sumber master wilayah dan preprocessing
| No | Butir | Jawaban (diverifikasi ulang 29-11-2026) |
|---|---|---|
| 1 | Dokumen resmi | Keputusan Mendagri No. 300.2.2-2138 Tahun 2025 (lampiran kode dan data wilayah); perubahan: Kepmendagri No. 300.2.2-2430 Tahun 2025. Halaman JDIH BPK: https://peraturan.bpk.go.id/Details/322942/keputusan-mendagri-no-nomor-30022-2138-tahun dan https://peraturan.bpk.go.id/Details/322912/keputusan-mendagri-no-30022-2430-tahun-2025 |
| 2 | Berkas | `lampiran_kepmendagri_300.2.2-2138_2025.pdf` (55.489.113 byte, 4.413 halaman); `kepmendagri_300.2.2-2430_2025.pdf` (11.026.133 byte) |
| 3 | Hash | 2138: `ac13b5a57358fcec0503429bb06b2d6b4e5572f65fd0162979b87a79863b1de6`; 2430: `b5ea05544536335ee567a2a7b871a9c4325c1ba437a200d7698b6faff7a2ba1e` (dihitung ulang, sama dengan catatan `05_master_wilayah/sha256_pdf_sumber.txt`) |
| 4 | Halaman berisi kode | seluruh lampiran 2138 halaman 1-4.413 (tabel kode per provinsi; rekap Lampiran A; Kota Surabaya pada bagian B halaman 1869) |
| 5 | Metode | **unduh PDF resmi lalu ekstraksi teks berbasis koordinat**; bukan scraping situs per halaman |
| 6 | Alat | Python + `pdfplumber` (pdfminer) untuk ekstraksi utama; `pdftotext -table` (xpdf) sebagai mesin independen untuk uji silang |
| 7 | Teks -> data | `scripts/uas/wilayah/parse_kepmendagri.py`: kata dan koordinat per halaman; regex kode `^\d{2}\.\d{2}(\.\d{2}(\.\d{4})?)?$`; nama = kata pada baris visual yang sama dengan kode (metode `SAMA_BARIS`), nama yang terbungkus dua baris digabung dalam batas sel (`SAMA_BARIS+SAMBUNG`, 927 nama) |
| 8 | Normalisasi | nomor urut di depan nama dihapus; pemutus nama berbasis jarak antar-kata (v5) agar kolom angka di kanan tidak ikut; nama hanya-angka ditolak; 3 apostrof rusak diganti hasil xpdf |
| 9 | Induk-anak | `kode_induk` = prefiks kode (PP, PP.KK, PP.KK.CC); divalidasi `validasi.py`: 0 induk hilang, 0 format salah, kode unik |
| 10 | Anomali | 31 nama berawalan/berakhiran angka dipulihkan (`koreksi_v4_ke_v5.csv`, berhalaman PDF); 3 nama kosong diperbaiki dengan bukti visual; 16 pasangan nama kembar: 14 kelurahan vs desa (sah), 2 desa-desa sesuai PDF dicatat `ANOMALI_SUMBER`, tidak dikoreksi |
| 11 | CSV final | `database/data/wilayah/kandidat_wilayah_final.csv`, kolom `kode,nama,tingkat,kode_induk,sumber_data`, 91.599 baris, SHA-256 `3531d646b636fb5810d5dfe7cd4dc756508c0e652005b7dd9f189600fedb2a6b` |
| 12 | Jumlah | 38 provinsi, 514 kab/kota, 7.285 kecamatan, 83.762 kelurahan/desa; 38/38 provinsi cocok dengan Rekap Lampiran A; Kota Surabaya 31 kecamatan dan 153 kelurahan |
| 13 | Ke MySQL | `database/seeders/WilayahKepmendagriSeeder.php`: baca CSV, cek SHA-256, validasi seluruh baris, upsert dalam transaksi |
| 14 | Perlindungan | default-deny: seeder menolak bila `UDD_WILAYAH_TARGET` tidak sama dengan identitas koneksi (`mysql@port/database`); produksi juga memerlukan `UDD_WILAYAH_IZIN_PRODUKSI=true` (test `G2WilayahKepmendagriSeederTest`, 9 test) |
| 15 | Keterbatasan | ejaan diverifikasi otomatis dua mesin (0 beda) dan visual 21 kasus; **bukan** verifikasi manual 83.762 nama; perubahan sesudah 2430/2025 belum diperiksa; sekitar 1.700 baris teks tanpa kode belum ditelaah per baris |
Database TEST memuat 91.599 baris resmi + 15 baris `KHUSUS_TEST` dari `WilayahKhususTestSeeder` (hanya untuk test) = 91.614.

## Bab 6. Pembuatan dan pemuatan data sintetis
| No | Butir | Implementasi (diverifikasi ulang) |
|---|---|---|
| 1 | Alasan | data pendonor nyata bersifat pribadi/kesehatan; analisis UAS membutuhkan volume dan variasi |
| 2 | Tabel diisi | golongan_darah, jenis_komponen_darah, akun, petugas, pendonor, jadwal_pelayanan, ambang_persediaan, pemesanan_donor, kuesioner_pradonasi, jawaban_kuesioner, seleksi_donor, penyumbangan, unit_komponen_darah, pemberitahuan (+ master wilayah dari seeder resmi, + pertanyaan kuesioner dari seeder) |
| 3 | Generator | Python `scripts/uas/sintetis/gen_dummy_oltp_v2.py`, mode `--wilayah-resmi` |
| 4 | Parameter | `--seed 7`, 400 pendonor dasar + fixture tepi (total 412), jadwal 2024-01-01 s.d. 2026-10-31 plus fixture jadwal mendatang, tanggal acuan 2026-11-28 |
| 5 | Relasi | ID dibangkitkan berurutan per tabel; setiap anak merujuk induk yang sudah dibuat |
| 6 | Usia | tanggal lahir dibangkitkan sehingga usia >= 17 tahun pada tanggal jadwal (aturan `AuthController`/`PetugasSeleksiController`) |
| 7 | Konsistensi alur | kapasitas jadwal dihormati; check-in hanya jam_mulai..jam_selesai; seleksi LAYAK hanya bila vital memenuhi kriteria; volume 350 mL untuk >= 45 kg, 450 mL untuk >= 55 kg |
| 8 | Donor berulang | 231 pendonor berulang; jarak antar-donor dijaga |
| 9 | Unit komponen | hanya dari penyumbangan BERHASIL; golongan unit = golongan pendonor |
| 10 | Urutan waktu | pengambilan -> pelulusan -> distribusi sebelum kedaluwarsa (masa simpan ilustratif WB 35, PRC 42, TC 5, FFP 365 hari) |
| 11 | Stok rendah/nol | ambang 26 kombinasi; distribusi dan kedaluwarsa menghasilkan hari dengan stok rendah dan nol |
| 12 | Wilayah | kode kelurahan **resmi** dari CSV master: seluruh kelurahan Kota Surabaya (bobot 65%) + 12 kode pertama dari Kab. Sidoarjo, Kab. Gresik, Kota Malang, Kab. Bangkalan (35%, semua di Jawa Timur sebagai pembanding) |
| 13 | Pemuatan | CSV -> importer PHP `scripts/uas/sintetis/import_sintetis.php`: guard identitas DB (`udd_g2_test` @3307, datadir TEST), mengosongkan 16 tabel TEST, memuat master wilayah lewat seeder resmi, lalu insert CSV. **Bukan** Laravel seeder untuk data transaksi |
| 14 | Row count | pendonor 412, akun 419, petugas 6, jadwal 365, pemesanan 1.266, kuesioner 1.175, jawaban 48.175, seleksi 1.038, penyumbangan 877, unit 1.691, ambang 26, pemberitahuan 30, wilayah 91.614 |
| 15 | Integritas | 12 pemeriksaan importer = 0 (orphan, snapshot bukan kelurahan, rantai wilayah tidak 4 tingkat, check-in di luar jam, golongan unit beda pendonor, dst.) |
| 16 | Determinisme | dibangkitkan ulang 29-11-2026: 13/13 CSV identik byte dengan `out_demo_seed7`; unit test generator 22 jalan, 0 skip pada tata letak runtime; sesudah dipindah ke repo 4 test sempat di-skip karena path CSV lama, diperbaiki sehingga 22 jalan, 0 gagal, 0 skip (`docs/uas/evidence/hasil_uji_worktree/23_generator_path_final.txt`) |
| 17 | Bangkit ulang | `python -I gen_dummy_oltp_v2.py --out <dir> --seed 7 --wilayah-resmi <kandidat_wilayah_final.csv>` lalu `php import_sintetis.php <dir> <laporan> <csv_master> <sha256>` |
| 18 | Pemulihan | dump OLTP TEST dipulihkan ke DB baru dan dibandingkan: 17/17 tabel identik (Lampiran E) |

## Bab 7. Perancangan dimensional
### 7.1 Tiga fakta yang diimplementasikan
| Fakta | Grain | Tanggal acuan | Isi | Tidak redundan karena |
|---|---|---|---|---|
| F1 `fact_pelayanan_donor` | 1 baris per pendaftaran jadwal | tanggal jadwal | tahapan pelayanan (hadir, seleksi, layak, berhasil, batal, tidak hadir, dihentikan) + snapshot wilayah | satu-satunya fakta yang memuat wilayah dan tahapan |
| F2 `fact_unit_darah` | 1 baris per unit komponen darah | tanggal pembuatan unit | status akhir unit (menunggu pelulusan, tidak lulus pelulusan, didistribusikan, kedaluwarsa, tersedia), hari sampai distribusi | satu-satunya fakta per unit; menjawab berapa unit didistribusikan, kedaluwarsa, dan tidak lulus pelulusan |
| F3 `fact_persediaan_harian` | 1 baris per tanggal x komponen x golongan | tanggal persediaan | stok efektif, jumlah minimum, flag rendah | snapshot periodik; tidak dapat diturunkan dari F1/F2 |
Revisi A1 (8-12-2026): fakta penyumbangan (F4) diganti F2 `fact_unit_darah` karena isinya sudah tercakup F1 (kolom berhasil dan volume per pendaftaran). F1 ditambah kolom `seleksi_ditunda`, `seleksi_ditolak`, `sebab_hb`, `sebab_tekanan_darah`, `sebab_berat_badan`, `sebab_lain` (batas seleksi Permenkes 91/2015). Setiap fakta tetap 3 dimensi. Status unit F2 dinilai pada parameter `tgl_acuan` (tabel `etl_parameter`); kedaluwarsa = masih TERSEDIA dan tanggal kedaluwarsa sebelum tanggal acuan.

### 7.2 Dimensi, SK, dan BK
| Dimensi | Surrogate key | Business key | Baris | Catatan |
|---|---|---|---|---|
| dim_waktu | yyyymmdd (deterministik) | tanggal | 1.127 | hierarki Tahun > Kuartal > Bulan > Tanggal |
| dim_wilayah | AUTO_INCREMENT, -1 untuk belum terpetakan | kode_kelurahan (UNIQUE) | 200 | Type 1; hierarki Cakupan > Kab/Kota > Kecamatan > Kelurahan |
| dim_profil | urut_5 x 10 + jenis kelamin (1/2) | (kelompok_5, jenis_kelamin) | 22 | usia dihitung pada tanggal jadwal/pengambilan |
| dim_golongan | = id OLTP | id_golongan_darah | 8 | hierarki ABO > Golongan |
| dim_komponen | = id OLTP | id_jenis_komponen | 4 | |
Pendonor tidak menjadi dimensi; distinct-count memakai `kunci_pendonor` pseudonim (UUID) dari tabel pemetaan di skema terpisah `udd_dw_demo_kunci`.

### 7.3 Star schema
```mermaid
erDiagram
  dim_waktu ||--o{ fact_pelayanan_donor : sk_waktu
  dim_wilayah ||--o{ fact_pelayanan_donor : sk_wilayah
  dim_profil ||--o{ fact_pelayanan_donor : sk_profil
  dim_waktu ||--o{ fact_unit_darah : sk_waktu
  dim_komponen ||--o{ fact_unit_darah : sk_komponen
  dim_golongan ||--o{ fact_unit_darah : sk_golongan
  dim_waktu ||--o{ fact_persediaan_harian : sk_waktu
  dim_komponen ||--o{ fact_persediaan_harian : sk_komponen
  dim_golongan ||--o{ fact_persediaan_harian : sk_golongan
```

### 7.4 Aturan NULL, UNKNOWN, historisasi, persediaan
- Snapshot domisili NULL -> `sk_wilayah = -1` ("Domisili belum terpetakan"); kode yang tidak ada di dimensi menghentikan ETL (langkah Abort).
- Historisasi: dimensi Type 1 (nama wilayah diperbarui berdasarkan kode); perubahan domisili pendonor tidak memengaruhi fakta lama karena F1 memakai snapshot.
- Persediaan harian = unit TERSEDIA/DIDISTRIBUSIKAN dengan waktu pelulusan <= tanggal 23:59:59, belum didistribusikan pada saat itu, dan belum kedaluwarsa; sama dengan `PersediaanDarahQuery` aplikasi (test T-F3-8).
- **Rekonstruksi:** seluruh 34.016 baris F3 (1.063 tanggal x 32 kombinasi) berjenis `REKONSTRUKSI_MODEL`, yaitu dihitung ulang dari riwayat unit, bukan pencatatan stok harian. Ditampilkan pada aplikasi sebagai "Dihitung dari riwayat unit darah".
- Rendah: `stok <= jumlah_minimum`; ambang NULL -> flag NULL (tidak dinilai rendah).
- Measure: aditif (jumlah pendaftaran, berhasil, volume); non-aditif (pendonor berbeda: distinct-count); semi-aditif (persediaan: tidak dijumlah antarhari; per bulan memakai tanggal data terakhir atau rata-rata harian).

## Bab 8. Implementasi Pentaho (PDI 9.4)
Job `etl/pentaho/jb_demo_muat_penuh.kjb` (semua `.ktr` di `etl/pentaho/`): START -> tr_dim_waktu -> tr_dim_profil -> tr_dim_golongan -> tr_dim_komponen -> tr_dim_wilayah -> tr_peta_pendonor -> tr_fact_pelayanan -> tr_fact_unit_darah -> tr_fact_persediaan_harian -> tr_cek_rekonsiliasi -> tr_etl_selesai -> Success. Satu koneksi `DW_DEMO` berparameter variabel (`${DEMO_DB_HOST}`, `${DEMO_ETL_USER}`, `${DEMO_ETL_PASSWORD}` dari `kettle.properties` di luar repo).

| Transformasi | Sumber | Langkah utama | Kunci / SK | Output | Baris | Bukti diagram |
|---|---|---|---|---|---|---|
| tr_dim_waktu | kalender SQL | Table Input -> Select Values -> Insert/Update | SK yyyymmdd | dim_waktu | 1.127 | S02 |
| tr_dim_profil | daftar kelompok usia x JK | sama | SK deterministik | dim_profil | 22 | S04 |
| tr_dim_golongan | golongan_darah | sama | SK = id | dim_golongan | 8 | S05 |
| tr_dim_komponen | jenis_komponen_darah | sama | SK = id | dim_komponen | 4 | S06 |
| tr_dim_wilayah | wilayah_administrasi (4 Table Input) | 3 Stream Lookup induk -> Select -> Insert/Update kunci kode_kelurahan | AUTO_INCREMENT stabil | dim_wilayah | 200 | S03 |
| tr_peta_pendonor | pendonor baru | Insert ke peta pseudonim | UUID | peta_pendonor | 412 | S07 |
| tr_fact_pelayanan | pemesanan + jadwal + kuesioner + seleksi + penyumbangan | 3 Stream Lookup SK -> Filter validasi wilayah (Abort) -> Select -> Insert/Update id_pemesanan | sk_waktu (tanggal_jadwal), sk_wilayah (kode_kelurahan_saat_pesan, default -1), sk_profil (kelompok_5, JK) | fact_pelayanan_donor | 1.266 | S08, S20-S23, S31, S32 |
| tr_fact_unit_darah | unit_komponen_darah + penyumbangan, parameter TGL_ACUAN | 3 Stream Lookup -> Select -> Insert/Update kunci id_unit | sk_waktu (tanggal pembuatan), sk_komponen, sk_golongan | fact_unit_darah | 1.708 (A1) | diambil ulang |
| tr_fact_persediaan_harian | unit_komponen_darah + kalender + ambang | as-of SQL -> 3 Stream Lookup -> Insert/Update tanpa update | sk_waktu, sk_komponen, sk_golongan | fact_persediaan_harian | 34.016 | S10 |
| tr_cek_rekonsiliasi | SQL independen OLTP vs DW | 12 pemeriksaan -> Filter selisih != 0 -> Abort / lulus | - | - | 12 lulus | S11, S30b |
| tr_etl_selesai | ringkasan | Table Output | - | etl_run (hanya bila lulus) | +1 | S12 |
Eksekusi dari Spoon (S30, S30b, S31, S32), 29-11-2026: semua langkah Finished, Errors 0; fact Output 0 / Updated 0 pada run ulang (idempoten). Uji ulang Kitchen: checksum 9 tabel identik sebelum/sesudah. Uji negatif: menghapus 1 baris F1 membuat rekonsiliasi Abort dan `etl_run` tidak bertambah. Pemeriksaan rekonsiliasi: R1 jumlah pendaftaran, R2 donor berhasil (F1 vs OLTP), R3 volume (F1 vs OLTP), R4-R4e jumlah unit per status (F2 vs OLTP pada tanggal acuan), R12-R12c seleksi ditunda/ditolak dan penyebab Hb (F1 vs OLTP), R5 stok F3 vs as-of OLTP, R7 32 baris F3 per tanggal, R10/R10b/R10c snapshot wilayah, R11 fakta tanpa pasangan OLTP.

## Bab 9. Implementasi Mondrian dan OLAP
Skema `olap/mondrian/udd_dw_demo.xml` (Mondrian 3; nama Schema yang tampil: "Sistem Informasi Manajemen Donor dan Persediaan Darah UDD"): 5 dimensi bersama, 3 cube, masing-masing 3 `DimensionUsage`.
| Cube | Fact table | Dimensi | Measure (aggregator) |
|---|---|---|---|
| Pelayanan Donor | fact_pelayanan_donor | Waktu, Wilayah, Profil | Jumlah Pemesanan (sum), Dibatalkan, Tidak Hadir, Dihentikan Praseleksi, Check-in, Penyumbangan Berhasil, Volume mL (sum), Pendonor Unik Memesan (distinct-count) |
| Unit Darah | fact_unit_darah | Waktu, Komponen, Golongan | Jumlah Unit, Didistribusikan, Kedaluwarsa, Tidak Lulus Pelulusan, Masih Tersedia, Menunggu Pelulusan (sum), Rata-rata Hari sampai Distribusi (avg); calculated member Persen Didistribusikan dan Persen Kedaluwarsa |
| Persediaan Harian | fact_persediaan_harian | Waktu, Komponen, Golongan | Stok Jumlah (sum, hanya bermakna per tanggal), Jumlah Hari Data (distinct-count), Kombinasi-hari Rendah, Tanggal Bermasalah, Kombinasi Tanpa Ambang, Hari Rekonstruksi; calculated member Stok Akhir Periode (nilai tanggal terakhir berdata) dan Rata-rata Stok Harian |
Nama tampilan: setiap measure mempunyai `caption` istilah UDD (mis. "Jumlah Pendaftaran Jadwal Donor"); level Cakupan memakai `CaptionExpression` ("Kota Surabaya (kota fokus)", "Luar Kota Surabaya", "Domisili belum terpetakan"). Identifier MDX tidak berubah; 13 query uji menghasilkan angka identik sebelum/sesudah caption pada Mondrian 3.5 dan 3.14.
Operasi OLAP (JPivot, Mondrian 3.5, Tomcat 127.0.0.1:8090): drill-down (J02 cakupan, J03 kecamatan), roll-up (J04), slice tahun 2025 (J06), pivot/swap axes (J05), dice = slice tahun + golongan pada dashboard (F03) dan MDX dengan WHERE. Workbench 3.14 (W01-W06): koneksi, pohon skema, hierarki, measure distinct-count, MDX editor.
**Privasi:** JPivot tidak menyamarkan sel kecil; hanya untuk analis lokal.

## Bab 10. Integrasi Laravel
- Koneksi terpisah `dw` (`config/database.php`), akun **baca-saja** `udd_dw_reader`; diuji: UPDATE ditolak, SELECT ke OLTP ditolak.
- Laravel **tidak** memakai XMLA atau API Mondrian; `app/Support/Dw/AnalitikDw.php` menjalankan query SQL ke tabel fakta/dimensi warehouse. Mondrian adalah mesin OLAP dan bukti analisis; angka keduanya direkonsiliasi (Bab 12).
- Route `GET /admin/analitik` (peran ADMIN; PETUGAS/PENDONOR 403; tamu ke login).
- Warehouse tidak terjangkau -> halaman menampilkan "Data analisis sedang tidak dapat dibaca"; CRUD lain tetap berjalan.

## Bab 11. Visualisasi dan interpretasi
Halaman "Analisis Donor" (sebelum perapian UI 30-11-2026 berjudul "Analisis Pelayanan Donor dan Persediaan Darah"): kartu KPI dan tahapan pelayanan, hasil akhir pendaftaran (7 kategori = total), tren pendaftaran dan kehadiran, penyumbangan per golongan dan tren, sebaran domisili bertingkat sampai kelurahan (kelompok < 5 pendonor digabung, kecuali mode rincian lengkap untuk warehouse data sintetis yang diaktifkan konfigurasi server `UDD_ANALITIK_RINCIAN_LENGKAP`), persediaan per komponen x golongan dan persediaan pada tanggal data terakhir tiap bulan. Interpretasi (data sintetis): 1.266 pendaftaran oleh 408 orang, 82,0% hadir, 65,6% berakhir donor berhasil; 799 pendaftaran dari Kota Surabaya, 339 luar kota, 128 belum terpetakan; 831 donor berhasil oleh 357 orang, 331.450 mL. Screenshot: Lampiran A (F01-F07, H-run, I istilah).

## Bab 12. Pengujian dan rekonsiliasi
| Uji | Hasil terakhir |
|---|---|
| **Final: folder UTS utama, `main@e99b227` (30-11-2026)** | PHPUnit SQLite 492 test: 491 lulus, 1 skip (khusus MySQL); MySQL 492/492; E2E 54/54 (3 putaran, termasuk cold start lewat Laragon); wilayah 6/6; JPivot 7/7 + 4/4; ETL Kitchen exit 0 dengan 12 cek rekonsiliasi lulus. Log `docs/uas/evidence/hasil_uji_main/`. Baris di bawah adalah riwayat tahap sebelumnya |
| Suite SQLite | 483 test: 482 lulus, 1 skip (T-F3-8, khusus MySQL; dijalankan dan lulus di suite MySQL) |
| Suite MySQL (`udd_g2_phpunit` @3307) | **483/483 lulus**, exit 0 (sebelumnya 25 gagal; Lampiran D) |
| Suite pada salinan integrasi `main` + 4 patch + test urutan golongan (final, 29-11-2026) | SQLite 485 test: 484 lulus + 1 skip; MySQL 485/485 (lihat `docs/uas/04_HASIL_PENGUJIAN_FINAL.md`) |
| Regresi pada worktree Git `review/uas-integrasi` (29-11-2026 malam) | PHPUnit 485 (SQLite 484+1 skip, MySQL 485/485); sesudah pengaman koneksi 492 (SQLite 491+1 skip, MySQL 492/492); migration 10 PASS; E2E 54/54, warehouse mati 10/10, wilayah 6/6; ETL exit 0; integritas 30 PASS; MDX identik; JPivot 7/7 + 4/4; cold start lulus. Rinci: `docs/uas/04_HASIL_PENGUJIAN_FINAL.md` |
| E2E browser | 54/54 (DEVELOPMENT, salinan integrasi, cold start 3x), warehouse mati 10/10, JPivot 7/7 |
| Rekonsiliasi | Laravel vs SQL DW vs OLTP vs MDX: 25 KPI selisih 0; DW vs OLTP 15 KPI selisih 0 (skrip independen `integritas.py` + `database/warehouse/20_rekonsiliasi_mdx_dw_oltp.sql`, D1-D9); terpisah dari 12 cek di dalam job ETL (`tr_cek_rekonsiliasi`) |
| Aturan bisnis data sintetis (SQL, 30-11-2026) | 19 dari 20 aturan tanpa pelanggaran; interval donor ulang 2 bulan kalender: 2 pengecualian (generator memakai 60 hari), dipertahankan dan dicatat (`docs/uas/08_DATA_SINTETIS_DAN_ALUR_OLTP_DW.md` bagian 4). Ini pemeriksaan data, bukan uji aplikasi; aplikasi sendiri menolak pemesanan seperti itu (test Phase7D/7H) |
| Privasi wilayah | 40 tampilan, 0 pelanggaran; penjagaan URL wilayah gabungan |
| Restore | dump DW 9/9 tabel data identik; OLTP 17/17 identik; source dari arsip 482 test lulus |
| Determinisme data | 13/13 CSV identik; unit test generator 22 jalan, 0 skip pada tata letak runtime; sesudah dipindah ke repo 4 test sempat di-skip karena path CSV lama, diperbaiki sehingga 22 jalan, 0 gagal, 0 skip (`docs/uas/evidence/hasil_uji_worktree/23_generator_path_final.txt`) |
| Migration G2 pada skema UTS | up, rollback, up: data lama utuh, kolom baru NULL, FK menolak kode asing |

## Bab 13. Panduan menjalankan aplikasi
Acuan prosedur terbaru: `docs/uas/03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md`. Aplikasi dari folder UTS utama memakai MySQL TEST 3307; database operasional 3306 tidak dipakai. Startup final: buka Laragon > Start All (baris `autorun` di Procfile Laragon menyalakan MySQL TEST 3307 dan Tomcat 8090), lalu `php artisan serve`.
**Riwayat (temuan 29-11-2026):** saat itu penghentian Laragon tercatat ikut mematikan MySQL TEST 3307 secara tidak bersih (crash recovery saat start ulang; checksum 9 tabel DW identik, jumlah baris OLTP tetap). **Uji 30-11-2026** sesudah konfigurasi startup diperbarui: Stop All, Exit, dan membuka ulang Laragon tidak mematikan MySQL TEST (PID sama, tanpa entri error baru). Penyebab perbedaan kedua pengamatan belum diketahui, sehingga MySQL TEST tetap dihentikan secara bersih dengan `STOP_UAS_TEST.cmd` sebelum Laragon dihentikan.

## Bab 14. Kesimpulan dan keterbatasan
Tiga fakta, lima dimensi, ETL Pentaho beserta rekonsiliasi, tiga cube Mondrian, dan dashboard Laravel terbentuk dan teruji; suite test lulus pada MySQL (492/492) dan SQLite (491 lulus, 1 test khusus MySQL di-skip). Keterbatasan:
1. F2 Arus Unit belum diimplementasikan.
2. Seluruh data analisis sintetis; persediaan historis hasil rekonstruksi.
3. Master wilayah: verifikasi otomatis dan sampel visual, bukan manual seluruh nama; perubahan sesudah 2430/2025 belum diperiksa.
4. Kota Surabaya masih parameter kandidat.
5. JPivot tanpa penyamaran sel kecil.
6. Perbaikan urutan golongan (Lampiran D) mengubah urutan tampilan di MySQL operasional agar sesuai spesifikasi; perlu persetujuan pemilik.
7. 9 pesan UTS yang memakai kata "pemesanan" masih usulan.
8. Runtime TEST (datadir MySQL 3307, rahasia, Tomcat) berada di luar Git pada `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME` (Lampiran G).
9. Sudah di-merge lokal ke `main` (`e99b227`), belum di-push; migration G2 belum diterapkan ke database operasional 3306.
10. Data sintetis memuat 2 pengecualian interval donor ulang 2 bulan kalender (penyumbangan #75 dan #187, kurang 1 hari) karena generator memakai jeda 60 hari. Tetap temuan kualitas data; dataset dipertahankan sebagai keputusan konservatif agar demo dan bukti konsisten, bukan karena pelanggaran dianggap benar.
11. Restart Windows belum diuji (cold start dari semua layanan mati sudah diuji).
12. Profil lokal Schema Workbench menyimpan sandi akun baca-saja dalam obfuskasi yang dapat dibalik (di luar repository); pembersihan menunggu keputusan pemilik.

---

## Lampiran A. Register bukti screenshot
| ID | File | Versi aplikasi | Objek | Tujuan | Hasil aktual | Bab |
|---|---|---|---|---|---|---|
| C01 | `_demo_evidence/C_sebelum_sesudah/C01_registrasi_sebelum_main_d6cd6dd.png` | main@d6cd6dd (SQLite sementara) | form registrasi | kondisi sebelum G2 | tanpa domisili | 4 |
| C02 | `.../C02_registrasi_sesudah_dev_g2.png` | DEV (G2 v5, sebelum patch G2-UI) | form registrasi | kondisi sesudah G2 | 4 dropdown domisili; judul "(lanjutan)" | 4 |
| C03 | `.../C03_registrasi_sesudah_g2_ui.png` | DEV + patch G2-UI | form registrasi | judul bagian dirapikan | Alamat > Domisili administratif > Kontak dan pekerjaan | 4 |
| J-final | `_demo_evidence/J_final/` | DEV final | E2E, warehouse mati, JPivot | regresi akhir | 54/54, 10/10, 7/7 | 12 |
| S01-S12 | arsip `DEMO_PAKET/04_pentaho/screenshot_spoon/`; digantikan SF01-SF19 di `docs/uas/evidence/spoon_final/` | ktr final (posisi gambar v2) | diagram job dan 11 transformasi | proses ETL | lengkap | 8 |
| S20-S24, S30, S30b, S31, S32 | `DEMO_PAKET/04_pentaho/screenshot_spoon_gui_pemilik/` | ktr final, run 29-11-2026 10.21-10.34 | dialog lookup SK, Insert/Update, koneksi (sandi tersamar), job metrics, log | konfigurasi dan eksekusi | sesuai; Errors 0 | 8 |
| W01-W06 | arsip lama, TIDAK dipakai sebagai bukti final (nama Schema lama); digantikan WF01-WF07 di `docs/uas/evidence/workbench_final/` | Workbench 3.14, skema sebelum caption | koneksi, skema, hierarki, measure, MDX | Mondrian GUI | 1,266/408/831/331,450; 799/339/128 | 9 |
| J01-J07 (F) | `DEMO_PAKET/05_mondrian/jpivot_F/` | Mondrian 3.5, sebelum caption | drill, roll-up, pivot, slice, persediaan | OLAP | 7/7 | 9 |
| J01-J07 (I) | `DEMO_PAKET/09_istilah_I/jpivot_istilah/` | Mondrian 3.5, caption UDD | sama, nama tampilan baru | OLAP | 7/7, angka sama | 9 |
| F01-F07, F10 | `DEMO_PAKET/03_screenshot_laravel/F/` | dashboard v2 | halaman analisis | UI | 54/54 | 11 |
| H run1-3 | `DEMO_PAKET/08_rehearsal_final_H/` | dashboard v2 + label bulan berjalan | cold start | UI | 54/54 x3 | 11-12 |
| I istilah | `DEMO_PAKET/09_istilah_I/e2e_istilah/` | dashboard v3 (istilah) | halaman analisis | UI | 54/54 | 11 |
Bukti final di repository: `docs/uas/evidence/` (laravel F01-F07 dan R01-R07, jpivot J01-J07 dengan nama Schema final, spoon_final SF01-SF19 dan workbench_final WF01-WF07 dari sesi GUI 29/30-11-2026 dengan file worktree, lihat `docs/uas/evidence/GUI_FINAL_MANIFEST.md`; arsip spoon S01-S32). Screenshot lama dipertahankan dengan folder per versi di arsip; tidak ada screenshot yang diedit.

## Lampiran B. Matriks lineage
| KPI Laravel | Query (AnalitikDw) | Kolom DW | Transformasi | Kolom OLTP | Cube/measure |
|---|---|---|---|---|---|
| Total pendaftaran donor darah | `pelayanan()` SUM(jumlah_pemesanan) | fact_pelayanan_donor.jumlah_pemesanan | tr_fact_pelayanan | 1 per pemesanan_donor | Pelayanan Donor / Jumlah Pemesanan |
| Total pendonor | COUNT DISTINCT kunci_pendonor | kunci_pendonor | tr_fact_pelayanan + tr_peta_pendonor | pemesanan_donor.id_pendonor | Pendonor Unik Memesan |
| Tingkat kehadiran | SUM(checkin)/SUM(jumlah) | checkin | tr_fact_pelayanan | pemesanan_donor.waktu_checkin IS NOT NULL | Check-in |
| Unit darah dibuat dan didistribusikan | `unitDarah()` SUM(jumlah_unit), SUM(didistribusikan) | fact_unit_darah.jumlah_unit, didistribusikan | tr_fact_unit_darah | unit_komponen_darah.status_unit | Unit Darah / Jumlah Unit, Didistribusikan |
| Sebaran domisili | `wilayah()` | sk_wilayah -> dim_wilayah | tr_dim_wilayah + tr_fact_pelayanan | pemesanan_donor.kode_kelurahan_saat_pesan | Wilayah.Cakupan > ... |
| Persediaan per tanggal | `persediaan()` | fact_persediaan_harian.stok_efektif | tr_fact_persediaan_harian | unit_komponen_darah (as-of) | Persediaan Harian / Stok Jumlah |

## Lampiran C. Contoh penelusuran satu record
Pendaftaran `id_pemesanan = 377` (data sintetis; identitas tidak ditampilkan):
- OLTP: tanggal jadwal 2024-07-23; `kode_kelurahan_saat_pesan` 35.78.03.1001; check-in terisi; seleksi LAYAK; penyumbangan BERHASIL 450 mL pada 2024-07-23 18.54.
- ETL `tr_fact_pelayanan`: lookup `sk_waktu` 20240723; `sk_wilayah` 57 (Kalirungkut, Kec. Rungkut, Kota Surabaya, cakupan kota fokus); `sk_profil` 81 (50-54 tahun, laki-laki); kunci pendonor pseudonim (8 karakter awal `08304cc0`).
- F1: jumlah_pemesanan 1, checkin 1, seleksi_layak 1, penyumbangan_berhasil 1, volume_ml_berhasil 450.
- Ditampilkan: ikut dalam "Total pendaftaran donor darah" (1.266), baris Kota Surabaya (799) dan kecamatan Rungkut (45) pada sebaran domisili, dan JPivot J03 (Rungkut 45).

## Lampiran D. Kegagalan suite MySQL: klasifikasi dan perbaikan
| Kelompok | Jumlah | Penyebab | Perbaikan | Bukti |
|---|---|---|---|---|
| F04MySqlRepresentabilityTest | 13 | **test hanya mengizinkan SQLite** pada setUp | penjaga diperluas ke DB uji terisolasi SQLite `:memory:` atau MySQL `udd_g2_phpunit`; tanpa melepas assertion | 13/13 lulus di MySQL sebenarnya dan SQLite |
| KuesionerPemicuMigrationSeederTest | 1 | **sintaks khusus SQLite** `PRAGMA foreign_key_check` | helper setara per driver: MySQL memeriksa setiap FK dari information_schema | helper terbukti mendeteksi baris yatim (uji sementara) |
| Phase12BatchF (urutan ambang) | 1 | **perbedaan format**: pencarian teks SQL memakai tanda kutip SQLite | tanda kutip dinormalkan sebelum dicari | 14/14 dua driver |
| Phase8C/8D/8G/8H | 8 | **perbedaan format DATE** (SQLite `Y-m-d H:i:s`, MySQL `Y-m-d`) karena snapshot "sebelum" diambil dari model di memori | snapshot "sebelum" diambil dari database (`fresh()`), sama seperti "sesudah" | 43/43 dua driver |
| Phase8I/8J (urutan persediaan) | 2 | **bug aplikasi nyata di MySQL**: ENUM `abo`/`rhesus` diurutkan menurut indeks definisi (A,B,AB,O; POSITIF,NEGATIF), bertentangan dengan `docs/04_BUSINESS_RULES.md` Phase 8I/8J ("menaik", tanpa urutan ABO khusus) | `orderByRaw('CAST(... AS CHAR)')` pada 4 controller (Persediaan, Persediaan Rendah, Dashboard Petugas, Pemanggilan); test baru urutan ABO teks | test baru RED di MySQL lalu GREEN. **Koreksi 29-11-2026 malam:** uji mutasi membuktikan perubahan pada Dashboard Petugas dan Pemanggilan belum tertangkap test mana pun; ditambah 2 test (RED di MySQL dengan perilaku `main`, GREEN sesudahnya) |
Hasil akhir (29-11-2026 malam, sesudah 2 test urutan tambahan): MySQL 485/485, SQLite 484 + 1 skip. **Perubahan perilaku:** urutan daftar persediaan di MySQL operasional berubah menjadi urutan teks sesuai spesifikasi (A, AB, B, O; NEGATIF sebelum POSITIF). Dropdown golongan pada Seleksi (`PetugasSeleksiController.php:62-63`) tidak diatur spesifikasi tersebut dan **tidak diubah**.

## Lampiran E. Uji pemulihan (instance TEST 3307)
Log: `udd_g2_dev/_demo_evidence/K_test/B_uji_restore.log`. Dump DW dari arsip: 9 tabel data identik; `etl_run` berbeda karena dua run tambahan dari Spoon sesudah dump. Dump OLTP: 17/17 tabel identik (berkas dump dihapus sesudah uji karena memuat hash akun). Source dari arsip nonrahasia + `.env` baru: 482 test lulus. Database uji dihapus kembali.

## Lampiran F. Gladi integrasi (tanpa mengubah repository)
**Pembaruan final (29-11-2026 malam):** keempat patch diterapkan bersama pada `git archive main@d6cd6dd` (tanpa `.rej`); isi identik dengan DEVELOPMENT (3 file dashboard hanya berbeda akhir baris CRLF/LF; repo memakai `eol=lf`). SQLite 482+1 skip dan MySQL 483/483 sebelum test tambahan; uji migration 10 PASS / 0 gagal (koreksi: sebelumnya tertulis 12/12); E2E 54/54 dan warehouse mati 10/10; screenshot final 5/5. Log: `docs/uas/evidence/hasil_uji/`.

Catatan gladi sebelumnya:
1. Salinan bersih `main@d6cd6dd` (`git archive`, baca-saja).
2. Patch berurutan (alat `patch`, bukan git): G2 v5 `-p2` OK; dashboard v4 `-p1` OK; K `-p1` OK. Tanpa `.rej`.
3. Hasil dibandingkan dengan DEVELOPMENT: identik (kecuali cache test). (Patch G2-UI dibuat sesudah gladi ini; diuji terpisah pada DEVELOPMENT.)
4. Migration pada salinan skema UTS di instance TEST: 17 migration UTS, isi data lama, migrate G2, rollback 2, migrate ulang: baris tetap, kolom baru NULL, FK menolak kode asing.
5. Test pada salinan integrasi: SQLite 481+1 skip, MySQL 482/482; E2E 54/54.

## Lampiran G. Relokasi lingkungan DEVELOPMENT (SELESAI 29-11-2026)
Dilaksanakan atas izin pemilik: backup `mysqldump --single-transaction`, shutdown bersih (`innodb_fast_shutdown=0`, log "Shutdown complete"), salin ke `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME` (ACL: pemilik, Administrators, SYSTEM), verifikasi SHA-256 per file, checksum 67 tabel identik, integritas 30 PASS / 0 gagal (koreksi: sebelumnya tertulis 29/29), E2E 54/54, ETL, JPivot 7/7, cold start. Folder Temp lama tidak dihapus. Rencana awal:
Isi yang dipindah (sekitar 0,8 GB) dari folder sementara ke lokasi lokal permanen di luar repository dan OneDrive, misalnya `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME`: `udd_g2_dev` (termasuk `.env`), `poc` (skrip, `mysql\data` datadir TEST, `secrets`, `tomcat-base`), `dw_demo`, `generator`, `wilayah_parser`, `ref_wilayah`, `e2e`.
Langkah (setelah izin): hentikan layanan TEST; salin; batasi akses folder hanya untuk akun Windows pemilik (`icacls <folder> /inheritance:r /grant:r "%USERNAME%:(OI)(CI)F"`); ubah 5 jalur absolut di `poc\mysql\poc-my.ini`; buat ulang `spoon_open.cmd` lewat skrip; jalankan cold start dan E2E dari lokasi baru; folder lama tidak dihapus sampai pemilik memutuskan.
