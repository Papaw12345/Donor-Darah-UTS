# Audit Sumber Penilaian, Dim/Fact, dan Dashboard per Peran

Tanggal: 8 Desember 2026. Status: DRAF UNTUK REVIEW PEMILIK. Belum ada kode, skema, atau data yang diubah berdasarkan dokumen ini.

Label: FAKTA (ada bukti), ANALISIS, REKOMENDASI, BELUM DIVERIFIKASI.

## 1. Sumber yang dibaca penuh

| Kode | Sumber | Cakupan baca |
|---|---|---|
| R-BD | `Penilaian UAS BD (1).pdf` (1 halaman) | seluruh teks |
| R-NLP | `Penilaian UAS NLP (2).pdf` | seluruh teks (dibaca sebelum ringkasan sesi) |
| FMT | `Format UAS FP Paper (1).docx` | seluruh teks |
| TPL | `LAPORAN PROJECT BASIS DATA (2).docx` | seluruh teks |
| TR | `_uas_sources/03_DATA_WAREHOUSE_OLAP/TRANSKRIP DATA WAREHOUSE BU MAR.txt` | baris yang dikutip di bawah |
| CB | chat grup Basis Data (`_chat.txt`, salinan tanpa media 1.572 baris) | baris 1–1572 |
| CD | chat grup Data Mining II (1.934 baris) | baris 1–1934 |
| CN | chat grup NLP (1.197 baris) | baris 1–1197 |
| FB | 5 teks umpan balik NLP Bu Mar yang ditempel pemilik | seluruh teks (3 di antaranya juga ada di CN 1075–1114) |
| AR | `ARSIP_GABUNGAN_METODOLOGI_DAN_SKRIPSI` VOLUME_1 (1.733 baris) dan VOLUME_2 (1.420 baris) | seluruh teks |
| PMK | Permenkes 91/2015 | hlm. 7, 34, 36, 52–56 |

Catatan tentang AR: arsip ini berisi utas X/Twitter tentang penulisan skripsi. Isinya bukan sumber penilaian dosen. Yang dipakai hanya pola penulisan yang sejalan dengan arahan dosen (lihat 2.3). AR sendiri menulis bahwa isinya "bukan validasi ilmiah" (VOLUME_1 baris 14, VOLUME_2 baris 7).

## 2. Pola penilaian yang berlaku untuk Basis Data

### 2.1 Yang dinilai (R-BD)

| Aspek | Bobot | Kalimat kunci di R-BD | Akibat untuk proyek |
|---|---|---|---|
| Perumusan masalah & kebutuhan bisnis | 10% | "tujuan pembangunan data warehouse, dan definisi KPI" | setiap KPI di dashboard harus tertulis definisinya di laporan |
| Desain arsitektur & pemodelan data | 15% | "Ketepatan skema dimensional ... penentuan tabel fakta dan tabel dimensi" | alasan setiap fact dan dim harus tertulis |
| Dokumentasi ETL | 10% | "pembersihan data, penanganan missing value, transformasi tipe data" | ETL Pentaho per fact dijelaskan |
| Dokumentasi website | 10% | "integrasi antara database/data warehouse dengan backend/frontend, serta penjelasan fitur visualisasi" | setiap grafik dijelaskan fungsinya |
| Tata tulis & analisis hasil | 5% | "ketajaman interpretasi wawasan (business insight)" | setiap grafik punya kalimat insight dari angka |
| Fungsionalitas & akurasi data | 20% | "sesuai dengan hasil kueri data warehouse (mendukung operasi OLAP seperti drill-down, roll-up, atau slicing/dicing)" | angka dashboard = angka MDX/SQL; tunjukkan drill-down saat demo |
| UI/UX & visualisasi | 15% | "Pemilihan jenis grafik tepat ... informatif, mudah dipahami ... responsif" | jenis grafik dipilih dengan alasan |
| Penguasaan materi & tanya jawab | 15% | "alasan pemilihan skema data, alur ETL, logika kueri" | semua anggota bisa menjawab alasan |

### 2.2 Arahan dosen untuk proyek ini (CB)

| No | Arahan | Sumber | Status sekarang |
|---|---|---|---|
| A1 | Jangan pakai istilah "pemesanan", pakai "pendaftaran donor" | CB 979–990 | sebagian; dicek ulang di tahap bahasa |
| A2 | Kuesioner yang tidak memenuhi syarat bisa menolak donor | CB 1151 | sudah ada di OLTP |
| A3 | "Minimal data warehouse yang dibuat adalah 3" | CB 1159 | 3 fact (F1, F2, F3) |
| A4 | Fact pelayanan perlu tahu yang mendaftar dari dim mana; pakai pendonor/pendaftaran sebagai ukuran, bukan jenis kelamin | CB 1251 | F1 grain = pendaftaran, ada `kunci_pendonor` |
| A5 | Dim waktu: kuartal atau tahun harus ada alasannya | CB 1252 | alasan belum tertulis di laporan |
| A6 | Fact komponen disederhanakan ke golongan dan rhesus, komponen tetap ada | CB 1254 | F2 memakai dim_golongan + dim_komponen |
| A7 | "Buat tabelnya harus langsung 3d" | CB 1255 | 3 dim per fact |
| A8 | Kelompok umur harus punya dasar | CB 1257, 1463 | dasar belum tertulis; dim_profil belum tampil |
| A9 | Lokasi untuk melihat daerah yang minim, untuk sosialisasi | CB 1258–1259 | dim_wilayah sampai kelurahan |
| A10 | Visualisasi drill-down (tahun, kuartal) | CB 1460 | ada di JPivot; di Laravel terbatas |
| A11 | "1 fact jgn 1 visualisasi" | CB 1461 | F1 dan F2 lebih dari 1; F3 perlu dicek |
| A12 | Visualisasi banyak pendonor per golongan darah | CB 1462 | BELUM TERPENUHI, lihat 4.2 |
| A13 | Setiap interval harus ada alasannya | CB 1463 | belum tertulis lengkap |
| A14 | Revisi dashboard 1 Desember (9 butir + 8 butir) | CB 1526–1543 | sebagian besar belum, lihat bagian 6 |

### 2.3 Pola umpan balik Bu Mar dari mata kuliah lain (FB, CN, CD)

Bu Mar adalah PJMK Basis Data (CB 1098) dan juga menilai NLP serta Data Mining. Pola yang berulang di umpan balik beliau:

| Pola | Bukti | Penerapan di laporan BD |
|---|---|---|
| Urgensi wajib didukung referensi, kalau tidak terkesan subjektif | CN 1076, 1084; FB | latar belakang memakai data donor nasional dan Permenkes, dengan sitasi |
| Urgensi harus terkait kasus di Indonesia | CD 1264 | pakai data Kemenkes/PMI dan UDD |
| Flowchart wajib Start dan End, tahap mirip digabung | CN 1078, 1088, 1111 | satu flowchart ETL dan satu flowchart alur donor |
| Setiap gambar dijelaskan, bukan pajangan | CN 1089 | setiap grafik dashboard diberi paragraf "apa yang terlihat → artinya → keputusan" |
| Tampilkan screenshot website | CN 1079 | screenshot sesuai `09_RENCANA_SCREENSHOT_LAPORAN.md` |
| Tabel hasil diberi kolom Keterangan (benar/salah dan alasan) | CN 1079, 1090 | tabel uji kueri DW (template BAB pengujian) diberi kolom Keterangan |
| Diskusi berdasarkan bukti di hasil, lalu jadi future work | CN 1080, 1091, 1114 | bagian insight dan keterbatasan (misalnya data sintetis) |
| Bahasa semi formal dinilai "AI"; nilai 83 karena itu | CN 1035–1054 | bahasa laporan dan label dashboard ditulis ulang manual |
| Gambar tidak boleh blur | CN 1113 | ekspor grafik resolusi cukup |
| Referensi minimal 30, 2022–2026 | CN 1092; TPL | daftar pustaka |
| "Saya tidak paham kenapa ini perlu" | FB | setiap elemen punya alasan (bagian 4–6 dokumen ini) |

Pola penulisan dari AR yang sejalan dengan arahan di atas: rumusan masalah sebagai "kesenjangan antara harapan dan kenyataan" (VOLUME_1 baris 1106), pembahasan selalu "mengacu pada data" (baris 1433), kesimpulan menjawab tujuan (VOLUME_2 baris 1238), dan pertanyaan penguji tentang urgensi (VOLUME_2 baris 718). Ini hanya untuk gaya penulisan, bukan sumber penilaian.

## 3. Siapa pengguna dashboard analitik

FAKTA dari TR:
- baris 119: data warehouse "digunakan untuk manajer eh eksekutif dan seterusnya yang bagian atas-atas".
- baris 259: "penggunanya kan nanti kan direktur dan manajer-manajer yang atas ... atau stakeholder".
- baris 66: data warehouse "untuk mendukung keputusan manajerial".
- baris 28–29: contoh Indomie, dari penjualan per bulan diputuskan "meningkatkan stok".

ANALISIS dan REKOMENDASI per peran:

| Peran | Halaman | Sumber data | Alasan |
|---|---|---|---|
| ADMIN (pimpinan UDD) | `/admin/analitik` | DW (F1, F2, F3) | keputusan jangka menengah: jadwal, sosialisasi wilayah, target golongan; sesuai TR 119, 259 |
| PETUGAS | dashboard, persediaan, persediaan rendah, pemanggilan | OLTP | pekerjaan harian. Data yang dibutuhkan adalah data saat ini, bukan data historis. DW tidak real time (TR baris 113) |
| PENDONOR | dashboard, riwayat, donor berikutnya | OLTP | data pribadi pendonor. DW memakai pseudonim `kunci_pendonor`, jadi tidak cocok untuk tampilan per orang |

Rekomendasi: analitik DW tetap hanya di ADMIN. Petugas dan pendonor tidak diberi dashboard DW. Satu pengecualian bisa dibahas: petugas melihat ringkasan stok bulanan F3 untuk perencanaan pemanggilan. Ini BELUM ADA SUMBER dosen yang memintanya, jadi tidak diusulkan.

## 4. Uji setiap fact

Format: pertanyaan → ukuran → grafik → keputusan → sumber.

### 4.1 F1 `fact_pelayanan_donor` (grain: 1 pendaftaran)

| Pertanyaan | Ukuran | Grafik | Keputusan | Sumber |
|---|---|---|---|---|
| Berapa pendaftaran dan berapa pendonor berbeda? | jumlah baris; jumlah `kunci_pendonor` berbeda | kartu KPI dengan label "Total pendaftaran donor darah", "Total pendonor" | target kapasitas jadwal | CB 1526, 1535 |
| Di tahap mana pendaftar berhenti? | hadir, lolos seleksi, berhasil, ditunda, ditolak, batal | satu bar chart tahapan dengan angka; hasil akhir digabung, tanpa batang "Menjalani seleksi" | perbaikan pengingat atau tahap seleksi | CB 1538, 1541; PMK hlm. 52–54 |
| Kenapa ditunda? | sebab Hb, tekanan darah, berat badan | tabel penyebab | edukasi Hb sebelum donor | PMK hlm. 53 |
| Bulan apa pendaftaran turun? | pendaftaran per bulan/kuartal | bar chart dengan angka, drill-down tahun → kuartal → bulan | jadwal tambahan atau kampanye sebelum bulan rendah | CB 1460, 1542; TR 28 |
| Wilayah mana yang minim? | pendaftaran per kecamatan/kelurahan | bar chart, drill-down kota → kecamatan → kelurahan | lokasi sosialisasi | CB 1258–1259 |
| Berapa kali tiap pendonor donor? | distribusi frekuensi donor berhasil per `kunci_pendonor` | bar chart 0×, 1×, 2×, ... dengan angka | program pendonor tetap | CB 1527, 1536–1537 |
| Kelompok umur dan jenis kelamin mana yang kurang? | pendaftaran dan sebab tunda per profil | bar chart | sasaran sosialisasi | CB 1257 |

FAKTA data (query sesi ini): 1.278 pendaftaran, 411 pendonor; frekuensi berhasil 0× = 49, 1× = 132, 2× = 86, 3× = 66, 4× = 46, 5× = 24, 6× = 7, 7× = 1. Penurunan Maret 2025 (20) dan Desember 2025 (27).

Masalah:
- Angka di revisi dosen (1.266 dan 420, CB 1535) berbeda dengan data sekarang (1.278 dan 411) karena data sintetis sudah diperbarui. Label dipakai, angka mengikuti data.
- Ada 75 pendaftaran kelompok 65+ dan kelompok 55–64. PMK hlm. 56 membolehkan donor >60 (pertama kali) dan >65 (ulang) hanya dengan pertimbangan medis khusus. Data sintetis perlu dicek atau diberi catatan.

### 4.2 F2 `fact_unit_darah` (grain: 1 unit komponen)

| Pertanyaan | Ukuran | Grafik | Keputusan | Sumber |
|---|---|---|---|---|
| Darah yang sudah didonorkan dipakai atau tidak? | dibuat, didistribusikan, kedaluwarsa, tidak lulus pelulusan, belum keluar | 5 kartu + bar status per komponen | komponen yang sering kedaluwarsa dikurangi produksinya | CB 1531; PMK hlm. 36 |
| Komponen mana yang paling banyak kedaluwarsa? | persentase kedaluwarsa per komponen | tabel | penyesuaian pengolahan komponen | PMK hlm. 36 |
| Golongan apa yang paling banyak? | pendonor berbeda per golongan (`COUNT(DISTINCT kunci_pendonor)`), unit per golongan di tabel | bar chart dengan angka + tabel | sasaran pemanggilan | CB 1462 |

Masalah A12: dosen meminta "banyak pendonor di gol darah apa" (CB 1462). F2 menghitung unit, bukan pendonor. Satu donor bisa menghasilkan beberapa unit komponen, jadi grafik unit per golongan tidak sama dengan pendonor per golongan. F1 tidak punya dim golongan dan sudah 3 dim, jadi dim keempat tidak boleh ditambah.
- FAKTA: F2 tidak punya kolom penyumbangan atau pendonor (`database/warehouse/01_ddl_dw_demo.sql:59-64`). Jumlah pendonor berbeda per golongan tidak bisa dihitung dari F2.
- Pilihan 1 (REKOMENDASI): hitung donor berhasil per golongan dari satu jenis komponen yang selalu dibuat di setiap donor. Contohnya PRC, kalau setiap donor berhasil memang menghasilkan tepat satu PRC. Syarat ini BELUM DIVERIFIKASI di data. Tabel tidak diubah.
- Pilihan 2: grafik tetap "unit darah per golongan", dengan catatan di laporan bahwa yang dihitung unit, bukan orang.
- Diputuskan pemilik 8 Desember 2026: pilihan lain (B), kolom `kunci_pendonor` ditambahkan ke F2 sebagai atribut pseudonim, bukan dimension. F2 tetap 3 dimension. FAKTA hasil (Kitchen tag `a12_kunci_f2`): 1.708 dari 1.708 unit terisi; pendonor per golongan DW sama dengan OLTP untuk 8 golongan (A+ 93, A- 3, B+ 95, B- 4, AB+ 21, AB- 5, O+ 136, O- 5). Bukti: `docs/uas/evidence/ui_dashboard_final/10_a12_pendonor_per_golongan.txt`.

### 4.3 F3 `fact_persediaan_harian` (grain: tanggal × komponen × golongan)

FAKTA (query sesi ini):
- Stok total 2025 hanya 24–33 unit per hari.
- 20 dari 32 kombinasi berstatus rendah setiap hari.
- Jumlah status rendah per bulan datar, 556–651.
- Dengan data ini F3 tidak menghasilkan insight.

Pertanyaan yang seharusnya dijawab F3 (TR 28–29, contoh Indomie: stok dinaikkan berdasarkan pola bulanan; CB 1532–1533, 1543):

| Pertanyaan | Ukuran | Grafik | Keputusan |
|---|---|---|---|
| Berapa stok tiap bulan per komponen dan golongan di UDD Kota Surabaya? | stok pada hari terakhir yang ada datanya tiap bulan, 0 kalau tidak ada | bar/line per bulan dengan angka, judul "Persediaan Darah UDD Kota Surabaya" | bulan mana pemanggilan pendonor harus dimulai lebih awal |
| Golongan dan komponen mana yang paling sering di bawah minimum? | jumlah hari rendah per bulan | bar chart | prioritas pemanggilan golongan |

REKOMENDASI:
- F3 dipertahankan dengan dua syarat: (a) tampilan bulanan sesuai revisi dosen, dan (b) data dan ambang dikalibrasi supaya ada variasi.
- Mengubah grain F3 ke snapshot bulanan adalah perubahan tabel. Ini perlu persetujuan pemilik.
- Alternatif yang lebih kecil: grain harian dipertahankan, lalu tampilan bulanan dihitung lewat kueri (roll-up). Ini sesuai istilah roll-up di R-BD dan tidak mengubah tabel. Pilihan ini yang saya rekomendasikan.

## 5. Uji setiap dimension

| Dim | Dipakai oleh | Fungsi | Atribut tanpa fungsi | Sumber |
|---|---|---|---|---|
| dim_waktu | F1, F2, F3 | tren, drill-down tahun → kuartal → bulan | `hari_dalam_minggu`, `is_akhir_pekan` (jadwal hanya Selasa/Kamis/Sabtu, tidak ada insight) | CB 1252, 1460 |
| dim_wilayah | F1 | wilayah minim untuk sosialisasi | tidak ada | CB 1258–1259 |
| dim_profil | F1 | umur dan jenis kelamin untuk sasaran sosialisasi | belum tampil di dashboard; dasar interval belum tertulis | CB 1257, 1463 |
| dim_golongan | F2, F3 | target pemanggilan per golongan | tidak ada | CB 1254, 1462 |
| dim_komponen | F2, F3 | pemakaian dan stok per komponen | tidak ada | CB 1254 |

Alasan kuartal (A5) untuk laporan: pola pendaftaran mengikuti bulan puasa dan akhir tahun (data: Maret dan Desember turun). Klaim musiman perlu referensi donor darah Indonesia. BELUM ADA SUMBER.

Dasar kelompok umur (A8): batas 17 tahun dan 60/65 tahun dari PMK hlm. 53 dan 56. Interval 5 tahun di dalamnya BELUM ADA SUMBER.

## 6. Daftar analisis dashboard ADMIN yang diusulkan

| No | Elemen | Fact | Status | Sumber |
|---|---|---|---|---|
| D1 | Kartu "Total pendaftaran donor darah", "Total pendonor" | F1 | selesai (label) | CB 1526, 1535 |
| D2 | Tahapan pendaftaran digabung dengan hasil akhir, tanpa batang "Menjalani seleksi", angka di batang | F1 | selesai | CB 1528, 1538, 1541; PMK 52–54 |
| D3 | Penyebab ditunda/ditolak | F1 | tetap | PMK hlm. 53 |
| D4 | Pendaftaran per bulan (bar chart dengan angka, drill-down) | F1 | selesai (drill-down dan roll-up) | CB 1530, 1542 |
| D5 | Distribusi frekuensi donor dan kelompok frekuensi (tanpa istilah loyal) | F1 | selesai | CB 1527, 1536–1537 |
| D6 | Profil umur dan jenis kelamin | F1 | selesai (5 tahunan) | CB 1257 |
| D7 | Sebaran wilayah sampai kelurahan | F1 | tetap | CB 1258 |
| D8 | Pemakaian unit darah (status per komponen) | F2 | selesai (A1) | CB 1531; PMK hlm. 36 |
| D9 | Unit atau pendonor per golongan | F2 | selesai (A12, `kunci_pendonor`) | CB 1462 |
| D10 | Persediaan Darah UDD Kota Surabaya per bulan | F3 | selesai (roll-up kueri) | CB 1532–1533, 1543 |
| D11 | Golongan/komponen paling sering persediaannya rendah | F3 | selesai (data apa adanya + catatan) | TR 28–29 |
| — | Tren donor berhasil | — | sudah dihapus | CB 1542 |
| — | Kata "penyumbangan" di halaman | — | ganti "donor" | CB 1529 |

## 7. Temuan lain

1. Keamanan: chat NLP (CN baris 936) memuat API key OpenAI dalam teks terbuka. Key itu tidak saya salin ke dokumen mana pun. Pemiliknya sebaiknya mencabut key tersebut. Ekspor chat ini jangan dimasukkan ke repository.
2. Chat juga memuat email dan NIM orang lain. File chat tetap di Downloads dan tidak dimasukkan ke repository.

## 8. Keputusan yang menunggu pemilik

1. SUDAH DIPUTUSKAN (8 Desember 2026): F3 tetap grain harian. Tampilan bulanan dibuat lewat roll-up kueri, tabel tidak diubah.
2. SUDAH DIPUTUSKAN (8 Desember 2026): ambang sintetis dihitung dengan rumus Permenkes 91/2015 hlm. 191–192 metode 2 (rerata distribusi harian × 3 hari, minimal 1).
3. SUDAH DIPUTUSKAN (8 Desember 2026): `hari_dalam_minggu` dan `is_akhir_pekan` dihapus dari dim_waktu.
4. SUDAH DIPUTUSKAN (8 Desember 2026): D6 ditampilkan dengan kelompok umur 5 tahunan (BPS) dan catatan Permenkes hlm. 56; kelompok lebar tidak ditampilkan.
5. SUDAH DIPUTUSKAN (8 Desember 2026): A12 dijawab dengan kolom `kunci_pendonor` di F2 (atribut pseudonim, bukan dimension); grafik golongan menampilkan jumlah orang. Cube Mondrian tidak diberi measure distinct-count pendonor (keputusan pemilik, 8 Desember 2026).
6. SUDAH DIPUTUSKAN (8 Desember 2026): data pendaftar 65+ tidak dikoreksi, diberi catatan pertimbangan medis khusus (Permenkes hlm. 56).
7. SUDAH DIPUTUSKAN (8 Desember 2026): urutan D1, D2, D4, D5, D11, lalu sisa kecil dan screenshot. D1, D2, D4, D5, D11 selesai; D11 memakai data sintetis apa adanya dengan catatan keterbatasan.

MENUNGGU REVIEW PEMILIK — BELUM COMMIT — BELUM PUSH
