# Dasar Data Dummy (versi 5 tahun)

Disusun 12 Desember 2026. Data tetap sintetis; angka sumber dipakai hanya untuk bentuk pola, bukan untuk meniru jumlah.

## Rentang dan skala
- 1 Jan 2022 sampai 6 Des 2026 (hampir 5 tahun), 1.000 pendonor, sekitar 2.000 pendaftaran. Skala sengaja jauh lebih kecil dari UDD sungguhan (PMI Surabaya mengumpulkan puluhan ribu kantong per tahun) supaya bisa dimuat dan diperiksa di kelas.
- Kegiatan donor tumbuh pelan antartahun (faktor 0,85 naik 0,06 per tahun). Ini asumsi ilustratif, tanpa sumber.

## Pola yang punya sumber
| Pola di dummy | Dasar | Sumber |
|---|---|---|
| Ramadan sampai seminggu setelah Idul Fitri: kegiatan donor setengahnya (faktor 0,5), tiap tahun 2022-2026 | PMI daerah melaporkan penurunan donor saat Ramadan 30% (Bandung), 40% (Bekasi, Tulungagung), 50% (Malang), 60-70% (Yogyakarta). Angka 50% adalah nilai tengah. Tanggal: Ramadan 2022 mulai 2 April, 2023 mulai 23 Maret, 2024 mulai 11 Maret, 2025 mulai 1 Maret, 2026 mulai 18 Februari | Republika, 9 Mei 2019 ("PMI: saat Ramadhan stok darah turun 30 persen"); Antara Megapolitan "PMI Bekasi antisipasi krisis darah saat Ramadhan"; Antara Jatim "PMI Tulungagung intensifkan donor darah jemput bola"; Republika, 6 Mei 2019 |
| Libur akhir tahun (20 Des sampai 5 Jan): faktor 0,7 | Stok menipis saat libur panjang dan mudik dilaporkan PMI | Metro TV "Stok darah menipis selama mudik" (angka 0,7 adalah asumsi) |
| Laki-laki sekitar 75% pendonor | UDD PMI Kota Yogyakarta 2023: laki-laki 74,56%. UDD PMI Bojonegoro 2022: 449 dari 668 (67%) | Skripsi dan KTI di repositori UGM, Poltekkes Malang, Unjaya |
| Laki-laki maksimal 6 donor per tahun, perempuan 4; jarak 2 bulan | Aturan PMI; generator memakai jarak 2 bulan kalender | Rujukan skripsi yang sama |
| Sebagian besar pendonor datang sekali, minoritas rutin (48% sekali, 22% dua kali, 13% tiga kali, sisanya 4-9 kali) | Tidak ada data nasional proporsi donor ulang. Nilai ini asumsi ilustratif | Tanpa sumber, ditandai asumsi |
| Kebutuhan darah nasional sekitar 2% penduduk | Standar WHO, dikutip Kemenkes (5,1 sampai 5,6 juta kantong per tahun) | Kemenkes |
| Produksi nasional 2023: 3,4 juta donasi menjadi 4,1 juta kantong komponen | Kemenkes | Kemenkes, Hari Donor Darah Sedunia 2023 |
| Batas minimum persediaan = rerata pemakaian harian x hari stok | Permenkes 91/2015 hlm. 191-192 | Permenkes 91/2015 |
| Batas minimum diisi untuk semua 32 pasangan komponen-golongan (minimal 1) | Admin menetapkan semua pasangan di sistem | Perilaku admin |

## Yang tidak punya sumber (jujur)
Proporsi donor ulang, laju pertumbuhan tahunan, faktor libur akhir tahun, dan porsi penyebab tunda selain Hb (tekanan darah 45%, berat badan 25%, suhu 18%, nadi 12%) adalah asumsi yang masuk akal, bukan angka resmi. Kalau dosen bertanya, sebut sebagai asumsi.

## Cara membuat ulang
```
python3 scripts/uas/sintetis/gen_dummy_oltp_v2.py --out <folder> --pendonor 1000 --mulai 2022-01-01 --wilayah-resmi database/data/wilayah/kandidat_wilayah_final.csv
```
Parameter ETL diubah di `etl/pentaho/gen_pdi_demo.py`: `TGL_AWAL` 2021-12-01 dan `F3_AWAL` 2022-01-01. File `.ktr` dan `.kjb` di repo belum disentuh; buat ulang setelah Fawwaz commit `.ktr`-nya.

## Hasil cek kepatuhan terhadap aturan aplikasi (dijalankan 12 Des 2026 pada salinan OLTP)

Aturan diambil dari kode: `PendonorDonorBerikutnyaCalculator.php` (jeda 2 bulan sejak donor BERHASIL terakhir, batas 6 per tahun kalender untuk laki-laki dan 4 untuk perempuan, penolakan permanen), `PendonorPemesananController.php` (usia minimal 17 tahun pada tanggal jadwal), `PetugasSeleksiController.php` (kriteria LAYAK: berat >= 45 kg, tekanan 90-160 / 60-100 dengan selisih > 20, nadi 50-100, suhu 36,5-37,5, Hb 12,5-17), `AuthController.php` (NIK 16 digit unik, email unik, usia minimal 17) dan alur kuesioner. Kueri ada di `scripts/uas/sintetis/cek_aturan_data_dummy.sql`.

| Aturan | Pelanggaran |
|---|---|
| Jarak antar donor berhasil kurang dari 2 bulan | 0 (terpendek 61 hari) |
| Pendaftaran kurang dari 2 bulan setelah donor berhasil sebelumnya | 0 |
| Lebih dari 6 donor per tahun (laki-laki) atau 4 (perempuan) | 0 |
| Usia kurang dari 17 tahun pada tanggal jadwal | 0 (termuda 17) |
| Mendaftar lagi setelah ditolak permanen | 0 |
| Keputusan LAYAK padahal ada kriteria objektif tidak terpenuhi | 0 |
| Kantong 450 mL dari pendonor berat kurang dari 55 kg (PMK 91/2015 hlm. 56-57) | 0 |
| Kuesioner, tinjauan, kode check-in, seleksi, penyumbangan tidak sinkron | 0 pada 9 pemeriksaan |
| NIK bukan 16 digit, NIK ganda, email ganda | 0 |

Catatan jujur: aplikasi tidak punya batas usia atas, sedangkan PMK 91/2015 hlm. 56 meminta pertimbangan medis khusus bila usia lebih dari 60 tahun (donor pertama) atau lebih dari 65 (donor ulang). Pada dummy ada 14 pendaftaran berusia di atas 60 tahun dan 1 di atas 65 (usia tertua 67). Data mengikuti aplikasi, bukan menyalahi aplikasi, tetapi layak diputuskan kelompok.

## Cara menjalankan dari hasil clone (tanpa menghasilkan ulang)

CSV siap pakai ada di `database/data/dummy_uas_5tahun/` (13 berkas, sekitar 1 MB). Berkas itu identik dengan keluaran generator seed 7 (sudah diuji dengan `diff`).

Untuk database OLTP lokal milik sendiri (jangan database yang datanya mau dipertahankan, karena isi tabel dihapus):

```bash
composer install && cp .env.example .env && php artisan key:generate   # lalu isi DB_* di .env
php artisan migrate --force
php artisan db:seed --class=WilayahKepmendagriSeeder --force
php artisan db:seed --class=PertanyaanKuesionerSeeder --force
php artisan db:seed --class=KonfigurasiPemicuDraftSeeder --force
php scripts/uas/sintetis/muat_csv_salinan.php NAMA_DATABASE --hapus-isi-tabel
mysql NAMA_DATABASE < scripts/uas/sintetis/cek_aturan_data_dummy.sql      # semua n harus 0 (kecuali baris informasi)
```

Setelah itu jalankan ETL Pentaho ke DW (`database/warehouse/01_ddl_dw_demo.sql` lalu job `jb_demo_muat_penuh`). `gen_pdi_demo.py` sudah memakai `TGL_AWAL` 2021-12-01 dan `F3_AWAL` 2022-01-01, tetapi berkas `.ktr` dan `.kjb` di repo harus dibuat ulang dari skrip itu setelah versi Fawwaz di-commit. Parameter job: `TGL_AWAL=2021-12-01`, `TGL_AKHIR=2026-12-31`, `F3_AWAL=2022-01-01`, `F3_AKHIR=2026-12-07`, `TGL_ACUAN=2026-12-07`. Pemuat Fawwaz (`import_sintetis.php`) tetap bisa dipakai pada `udd_g2_test` port 3307, dengan folder CSV yang sama.
