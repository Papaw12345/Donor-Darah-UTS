# Audit UI/UX Dashboard Analisis Donor (8 Desember 2026)

Status: AUDIT SAJA. Belum ada kode yang diubah. Menunggu persetujuan arah desain dari pemilik.

Lingkup: `resources/views/admin/analitik.blade.php` (517 baris), `resources/views/layouts/app.blade.php`, `public/css/app.css` (1.591 baris). Halaman lain (petugas, pendonor) belum diaudit.

## 1. Sumber yang dipakai

| Kode | Sumber | Isi yang relevan |
|---|---|---|
| RUB | `_uas_sources/01_RUBRIK_UAS/Penilaian UAS BD.pdf` hlm. 1 | Antarmuka (UI/UX) dan Visualisasi Data 15%: jenis grafik tepat, dashboard informatif, mudah dipahami, responsif. Laporan: ketajaman interpretasi wawasan (business insight). |
| CB | catatan masukan dosen di chat kelompok (`basdat_full.txt`) | 1526 nama ambigu; 1528 tabel teratas digabung dengan bar chart; 1530 tren jangan kebanyakan; 1539 bahasa jangan "LLM banget"; 1540 bahasa yang representatif dan informatif; 1542 tidak perlu yang redundan, bar chart yang ada angkanya. |
| OWN | arahan pemilik 8 Desember 2026 | label lebih pendek, keterangan dikurangi, tabel hanya untuk informasi yang tidak ada di grafik, gaya bersih seperti contoh dashboard yang diberikan. |
| SKILL | impeccable (audit, distill, operate), hallmark (app screen), frontend-design, emil-design-eng | aturan desain layar kerja: label pendek, satu sistem warna, tanpa label huruf kapital berjarak, tanpa angka karangan, fokus keyboard terlihat. |

## 2. Bukti

- FAKTA dari kode: semua temuan berlabel `kode` di bawah dibaca langsung dari file dengan nomor baris.
- FAKTA dari tampilan: screenshot E2E hari ini `C:/Users/fawwaz/UAS_BASDAT_DEV_RUNTIME/bukti_e2e_20261208/F01_analisis_semua_tahun.png`, lebar 1280 px, tinggi halaman 9.139 px (sekitar 11 layar setinggi 800 px).
- BELUM DIVERIFIKASI: tampilan di lebar ponsel (375 px) dan tablet. Temuan responsif di bawah berasal dari kode dan perlu dicek di browser.

## 3. Skor audit (impeccable)

| # | Dimensi | Skor | Temuan utama |
|---|---|---|---|
| 1 | Aksesibilitas | 2 | Label KPI dan kepala tabel huruf kapital berjarak 0,76 rem, label panjang terpotong jadi 3 baris |
| 2 | Performa | 3 | SVG dibuat di server, tanpa JavaScript; halaman sangat panjang |
| 3 | Theming | 2 | Warna grafik ditulis di `<style>` dalam Blade, bukan token di `app.css` |
| 4 | Responsif | 2 | SVG `min-width:560px` dan tabel `min-width:620/760px` memaksa geser horizontal di ponsel (perlu cek browser) |
| 5 | Integritas implementasi | 2 | Angka jujur dan bersumber DW, tetapi informasi yang sama diulang 3 sampai 4 kali dan seluruh isi ditumpuk dalam satu kolom |
| | Total | 11/20 | Cukup, perlu perbaikan berarti |

## 4. Temuan menurut prioritas

### P1. Informasi diulang (redundan)

Sumber: CB 1528, 1542; OWN.

| Bagian | Baris | Yang diulang | Usulan |
|---|---|---|---|
| Tahapan pendaftaran (D2) | 121–128, 134–147 | Angka dan persen di label batang, di tooltip, lalu di tabel yang isinya sama persis | Hapus tabel. Label batang cukup angka; persen hanya di 4 tahap utama |
| Pendaftaran per tahun/bulan (D4) | 182–207 | Tabel mengulang angka batang; satu-satunya kolom baru adalah status periode, yang sudah tertulis di bawah batang (baris 195–197) | Hapus tabel |
| Frekuensi donor (D5) | 216–229 | Baris "0 kali" di grafik sama dengan "Belum pernah donor berhasil" di tabel | Satu grafik; kelompok 1-5, 6-10, lebih dari 10 ditandai sebagai pengelompokan pada sumbu, tabel dihapus |
| Profil umur (D6) | 243–259 | Tabel memuat kolom pendaftaran yang sudah ada di grafik | Tabel hanya kolom yang tidak tergambar: pendonor (orang), donor berhasil, seleksi ditunda |
| Status unit per komponen | 284–316 | Tabel 9 kolom mengulang seluruh isi grafik bertumpuk | Tabel hanya unit dibuat dan rata-rata hari sampai didistribusikan; angka per status masuk ke label segmen |
| Pendonor per golongan | 323–338 | Tabel mengulang kolom pendonor | Unit darah ditulis di samping batang, tabel dihapus |
| Persediaan per bulan | 453–474 | Empat grafik lalu tabel berisi angka yang sama | Hapus tabel |
| Sering rendah (D11) | 483–498 | Tabel mengulang hari dan persen; kolom "hari berdata" bernilai sama (341) untuk semua baris | Hapus tabel, tulis sekali "dari 341 hari berdata" di judul |

Catatan: test `AdminAnalitikDwTest` dan E2E memeriksa beberapa tabel ini (misalnya tabel tahapan, baris "1-5 kali"). Menghapus tabel berarti test ikut diubah lewat TDD.

### P1. Teks penjelasan terlalu banyak

Sumber: CB 1539, 1540; OWN; RUB (wawasan dibahas di laporan).

Hitungan FAKTA: 21 elemen `section-description` atau `analisis-catatan` di Blade.

| Jenis | Contoh (baris) | Usulan |
|---|---|---|
| Deskripsi section yang mengulang judul | 91, 268, 352, 405 | Hapus. Periode dan golongan yang aktif cukup tampil sekali di bar filter |
| Instruksi yang bisa diganti bentuk tampilan | 179 ("Pilih tahun pada grafik") | Tahun pada sumbu dibuat jelas dapat diklik (gaya tautan + kursor), kalimat dihapus |
| Sitasi Permenkes dan definisi metode | 148, 164, 230, 261, 317, 503 | Pindah ke laporan (Bab visualisasi) atau satu panel "Catatan data" yang tertutup di bawah halaman |
| Keterangan yang wajib supaya angka tidak salah baca | 395–396 (privasi, pendonor tidak dijumlah), 421 (rekonstruksi), 447 (arti angka merah) | Tetap ada, dipendekkan menjadi satu baris atau legenda |
| Catatan data sintetis | 508–510 | Keputusan lama pemilik (D11 "apa adanya + catatan") meminta catatan ini. PERLU KEPUTUSAN PEMILIK apakah tetap |

### P1. Label dan judul panjang atau ambigu

Sumber: CB 1526, 1539, 1540; OWN.

| Sebelum | Usulan | Alasan |
|---|---|---|
| Tingkat pendaftaran yang berakhir dengan donor berhasil | Donor berhasil, dengan angka kecil "855 dari 1.278 pendaftaran" | Pendek dan pembaginya tetap jelas. "Tingkat pendonor berhasil" tidak dipakai karena angkanya dihitung per pendaftaran, bukan per orang (411 orang), sehingga artinya berubah |
| Tingkat kehadiran pendonor (check-in) | Kehadiran | Kata check-in sudah dijelaskan pada tahapan |
| Total pendaftaran donor darah | tetap (lihat bagian 10) | Nama ini diminta dosen (CB 1535), jadi tidak dipendekkan |
| Masih tersedia atau menunggu pelulusan | Belum keluar | Satu frasa; rincian ada di grafik status |
| Pilih Periode dan Golongan Darah (h2) | tanpa judul, cukup bar filter | Filter bukan bagian analisis |
| Sebaran Pendonor Berdasarkan Domisili | Domisili Pendonor | |
| Persediaan Darah Berdasarkan Riwayat Unit | Persediaan Darah | Keterangan rekonstruksi sudah ada di catatan baris 421 |
| Komponen dan golongan darah yang paling sering persediaannya rendah, tahun 2026 | Paling sering stok rendah, 2026 | |
| Persediaan Darah UDD Kota Surabaya per bulan, tahun 2026 | Stok per bulan, 2026 | "Surabaya" diminta dosen (CB 1532). Usul: tulis sekali di judul section Persediaan |
| Profil Pendaftar menurut kelompok umur dan jenis kelamin | Umur dan jenis kelamin | |

Semua usulan label di atas adalah REKOMENDASI; label akhir diputuskan pemilik.

### P1. Satu kolom panjang, tanpa pengelompokan visual

Sumber: RUB (mudah dipahami); OWN (rujukan gaya grid).

FAKTA: seluruh grafik dan tabel ditumpuk vertikal penuh lebar (`.container` 1180 px). Grafik batang horizontal dengan 4 sampai 8 baris memakai lebar 1180 px padahal batangnya pendek, sehingga banyak ruang kosong dan halaman jadi 9.139 px.

Usulan tata letak (REKOMENDASI):

```
[Analisis Donor]   Data sintetis, diperbarui 8 Des 2026      [Tahun v] [Golongan v] [Tampilkan]
[Pelayanan] [Unit darah] [Domisili] [Persediaan]   <- tautan lompat ke section

PELAYANAN DONOR
[Pendaftaran 1.278] [Pendonor 411] [Kehadiran 81,8%] [Donor berhasil 66,9%]
[ Tahapan pendaftaran ........................ ] [ Sebab tidak lolos ]
[ Pendaftaran per tahun ] [ Frekuensi donor ]
[ Umur dan jenis kelamin ] [ Pendonor per golongan ]

UNIT DARAH
[5 kartu angka]
[ Status unit per komponen ........................................ ]

DOMISILI PENDONOR          tabel + jalur wilayah (tetap)
PERSEDIAAN DARAH, KOTA SURABAYA   [tanggal]
[ Matriks komponen x golongan ..................................... ]
[ FFP per bulan ] [ PRC per bulan ]
[ TC per bulan  ] [ WB per bulan  ]
[ Paling sering stok rendah ....................................... ]
```

- Setiap grafik dalam panel putih (satu jenis panel, satu radius) dengan judul pendek; dua panel per baris di layar lebar, satu per baris di bawah 900 px.
- Tidak ada panel di dalam panel.
- Perkiraan tinggi halaman turun sekitar separuh: ANALISIS, belum diukur.

### P2. Label huruf kapital berjarak

`public/css/app.css` baris 274–285 (`.summary-label`: `text-transform: uppercase; letter-spacing: .08em; font-size: .76rem; font-weight: 800`) dan baris 1152–1161 (`.data-table th` uppercase). Di screenshot, label KPI panjang pecah menjadi 3 baris. Huruf kapital berjarak juga termasuk pola "template" yang dilarang hallmark (Floor 9). Usulan: huruf biasa, 0,875 rem, berat 600, warna muted. Perubahan ini berlaku untuk semua halaman yang memakai kelas tersebut (petugas, pendonor), jadi perlu dicek di halaman lain juga.

### P2. Warna grafik di luar token

Baris 14 Blade: `--series-1:#2a78d6; --series-2:#eb6834; --series-3:#7a4fb5`. Token utama ada di `app.css` baris 2–22. Usulan: pindahkan ke `:root` di `app.css` sebagai token data. Pertahankan aturan yang sudah baik: merah hanya untuk stok rendah, biru untuk data biasa.

### P2. Responsif (perlu cek browser)

- Blade baris 23: `.viz-scroll svg { min-width:560px }`. Di ponsel 375 px grafik digeser ke samping.
- `app.css` baris 1139 dan tabel compact: `min-width:760px` dan `620px`.
- Usulan: grafik batang horizontal tidak perlu lebar minimum; biarkan SVG mengecil dan label kiri memakai ukuran tetap. Matriks persediaan tetap boleh digeser karena 10 kolom.

### P2. Fokus keyboard

`app.css` hanya memberi `outline` untuk tautan navigasi (baris 601–604) dan dropdown (654). Tautan tahun di dalam SVG (Blade baris 193), `summary`, dan tombol memakai fokus bawaan browser; baris 918 mematikan outline input dan menggantinya dengan border. Perlu cek browser apakah fokus pada tautan SVG terlihat.

### P3

- Tooltip `<title>` pada batang tidak muncul di layar sentuh. Tidak masalah bila angka sudah tertulis di batang.
- `body::before` (app.css 47–57) membuat gradasi dekoratif di bagian atas. Tidak mengganggu data; boleh dihapus supaya lebih bersih.

## 5. Yang sudah baik (pertahankan)

- Semua angka berasal dari DW dan sudah dicocokkan dengan SQL/MDX (bukti 10–16). Tidak ada KPI atau tren karangan.
- Grafik SVG dibuat di server, punya `role="img"` dan `aria-label`, angka tertulis di batang, sehingga dapat dibaca tanpa JavaScript dan dapat diuji PHPUnit.
- Angka memakai `tabular-nums` dan rata kanan di tabel.
- Status kosong dan DW mati sudah punya pesan sendiri (baris 51–56, 93, 270, 366–368, 416–418).
- Merah dipakai khusus untuk stok rendah.

## 6. Dari gambar rujukan: yang diambil dan yang tidak

| Diambil | Tidak diambil | Alasan |
|---|---|---|
| Grid 2 kolom panel grafik, judul pendek, angka besar label kecil | Persen kenaikan "since last week" dan panah tren | Angka pembanding belum ada di DW dan belum punya sumber; menambahkannya berarti KPI baru (perlu kartu alasan) |
| Panel putih dengan jarak konsisten | Ikon di setiap kartu, foto avatar, sapaan, ilustrasi | Dekoratif, tidak membantu keputusan, mengurangi ruang data |
| Tautan lompat antar-section | Sidebar | Menu admin hanya 6 tujuan, cukup bar atas |
| | Donut untuk golongan darah | 8 kategori dengan nilai kecil (3, 4, 5) sulit dibaca di donut; batang lebih tepat (RUB: jenis grafik tepat) |

## 7. Teknologi: tetap Blade + CSS atau tambah bahasa lain

REKOMENDASI: tetap Blade + CSS + SVG yang dibuat di server. Tidak menambah bahasa atau pustaka grafik.

| Pertimbangan | Blade + CSS + SVG (sekarang) | Pustaka grafik JS (Chart.js, ApexCharts) |
|---|---|---|
| Bisa dicapai tampilan seperti rujukan | Ya. Rujukan pada dasarnya grid, panel, dan grafik batang; semuanya CSS Grid + SVG | Ya |
| Test yang ada | Tetap jalan; angka grafik ada di HTML (`.angka-batang`) | Angka digambar di canvas lewat JavaScript, sehingga PHPUnit tidak bisa membaca angka grafik; test D2, D4, D5, D11 dan E2E harus ditulis ulang |
| Yang harus dijelaskan kelompok ke dosen | Perulangan PHP: lebar batang = nilai / nilai terbesar x lebar area. Masih materi Laravel/MVC | Konfigurasi pustaka JavaScript, pengiriman data ke JS, build Vite |
| Risiko waktu (pengumpulan sekitar 13 Desember menurut chat kelompok) | Rendah: perubahan di 1 Blade dan 1 CSS | Tinggi |
| Tanpa JavaScript / DW mati | Tetap tampil | Grafik kosong tanpa JS |

Catatan teknis: `package.json` sudah berisi Vite dan Tailwind 4, dan `resources/css/app.css` berisi impor Tailwind, tetapi layout memuat `public/css/app.css` secara langsung dan tidak ada `@vite` di view. Jadi Tailwind terpasang tetapi tidak dipakai. Usulan: tidak mengaktifkannya sekarang.

Perbaikan struktur kode yang ikut diusulkan: enam grafik batang horizontal memakai kode yang hampir sama (baris 117–132, 216–223, 243–252, 323–330, 483–490). Usul dijadikan satu komponen Blade (`<x-grafik-batang>`) supaya ukuran, warna, dan label seragam dan Blade lebih pendek. Perhitungan angka tidak berubah.

## 8. Batas perubahan

Tidak diubah: aturan bisnis, database, route, autentikasi, query OLAP di `AnalitikDw`, ETL, Mondrian. Hanya Blade, CSS, dan test tampilan.

## 9. Keputusan yang diminta dari pemilik

1. Arah tata letak grid 2 kolom pada bagian 4 (setuju / ubah).
2. Daftar label baru pada bagian 4 (setujui per baris).
3. Catatan metodologi dan sitasi Permenkes: pindah ke laporan, atau ke satu panel "Catatan data" tertutup di bawah halaman.
4. Catatan data sintetis D11 (keputusan lama): tetap atau dihapus.
5. Teknologi: tetap Blade + CSS + SVG.

## 10. Status implementasi (8 Desember 2026)

Arah disetujui pemilik. Yang dikerjakan:

- Label kartu: "Total pendaftaran donor darah" dan "Total pendonor" tetap, karena keduanya nama yang diminta dosen (CB 1535). "Tingkat kehadiran" dan "Tingkat donor berhasil" memakai angka kecil "N dari M pendaftaran". "Belum didistribusikan" menggantikan "Masih tersedia atau menunggu pelulusan".
- Grid dua kolom; grafik batang horizontal disatukan di komponen `resources/views/components/grafik-batang.blade.php`.
- Enam tabel yang mengulang angka grafik dihapus. Tabel umur dan tabel status unit dilipat (`<details>`) dan hanya berisi kolom yang tidak ada di grafik.
- Profil umur dan jenis kelamin menjadi piramida penduduk (satu skala untuk kedua sisi).
- Catatan metodologi dan sitasi Permenkes dipindah ke satu panel terlipat di akhir halaman.
- Label huruf kapital berjarak diganti sentence case; warna grafik menjadi token CSS; fokus keyboard terlihat. Perubahan CSS dibatasi `.viz-root`, sehingga halaman petugas dan pendonor tidak berubah.
- Tidak ada animasi baru.

Hasil (bukti `evidence/ui_dashboard_final/17_revisi_ui_ringkas.txt`): PHPUnit SQLite 529 lulus, 2 dilewati, exit 0; MySQL TEST 531/531, exit 0; E2E 63 PASS / 0 FAIL. Tinggi halaman pada lebar 1280 turun dari 9.139 px menjadi 5.041 px; pada lebar 390 px halaman tidak melebar.

MENUNGGU REVIEW PEMILIK — BELUM COMMIT — BELUM PUSH
