# Matriks keterlacakan: fitur UAS ke materi kuliah

Sumber dibuka langsung pada 29-11-2026 (teks halaman via `pdftotext`, slide PPTX via XML, transkrip per baris). File sumber berada di `_uas_sources/` (tidak di-commit). Nomor halaman = halaman PDF; slide = urutan slide PPTX; transkrip = nomor baris dan stempel waktu pada file.
Kolom "Dasar": **D** = materi dosen; **K** = keputusan desain kelompok; **R** = dokumentasi resmi teknologi. Baris berlabel K/R tidak diklaim sebagai isi materi dosen.

## A. Rubrik (prioritas tertinggi)
`01_RUBRIK_UAS/Penilaian UAS BD.pdf` hal. 1:
| Aspek rubrik (bobot) | Dipenuhi oleh | Bukti |
|---|---|---|
| Perumusan masalah dan KPI (10%) | `docs/uas/01_DOKUMEN_UTAMA_UTS_KE_UAS.md` Bab 1 dan 3 | KPI dan lineage: Lampiran B |
| Desain arsitektur dan pemodelan data: star schema, fakta, dimensi, ERD (15%) | `database/warehouse/01_ddl_dw_demo.sql`; Bab 4 dan 7 | diagram Bab 4.2 dan 7 |
| Dokumentasi ETL: cleaning, missing value, tipe data, pemuatan (10%) | `etl/pentaho/*.ktr`, `.kjb`; Bab 8 | `docs/uas/evidence/spoon/`, rekonsiliasi |
| Dokumentasi website: arsitektur, integrasi DW dengan backend, visualisasi (10%) | `app/Support/Dw/AnalitikDw.php`, `AdminAnalitikController.php`, `resources/views/admin/analitik.blade.php`; Bab 10 dan 11 | `docs/uas/evidence/laravel/` |
| Tata tulis, lampiran query, insight (5%) | dokumen utama + lampiran; query di `database/warehouse/` dan `olap/mondrian/` | - |
| Fungsionalitas dan akurasi data, operasi OLAP (20%) | dashboard dan JPivot; rekonsiliasi Laravel/SQL/MDX selisih 0 | `04_HASIL_PENGUJIAN_FINAL.md` |
| UI/UX dan visualisasi (15%) | Blade + CSS existing, tanpa framework JS baru | F01-F07 |
| Penguasaan materi dan tanya jawab (15%) | `02_ALUR_SISTEM_DAN_TEKNOLOGI.md`, `06_PANDUAN_PRESENTASI_DEMO.md` | - |

## B. Matriks fitur ke materi
| Fitur UAS | Konsep | File sumber kuliah | Halaman/slide/baris | Dasar | Implementasi | Bukti |
|---|---|---|---|---|---|---|
| Aplikasi UDD berlapis MVC | Model-View-Controller | `05_MVC_LARAVEL_DESAIN/4. Web programming MVC.pptx` | slide 3-5, 9-11 (Model, View, Controller), 19 (Laravel MVC PHP) | D | `app/Models`, `app/Http/Controllers`, `resources/views` | R03-R07 |
| Template tampilan | Blade | `4. Web programming MVC.pptx` | slide 32 | D | `resources/views/**/*.blade.php` | F01, R01 |
| Struktur folder, migration, routing | Struktur Laravel | `4. Web programming MVC.pptx` | slide 24-25, 28-30 | D | `database/migrations`, `routes/web.php` | uji migration 10 PASS |
| CRUD dan peran pengguna | CRUD, user roles | `05_MVC_LARAVEL_DESAIN/6. CRUD in Laravel.pptx` | slide 2-3, 5-8 | D | CRUD jadwal/petugas existing; middleware `role:` | R03, R04, E2E 54/54 |
| Master wilayah relasional (G2) | Desain basis data, PK/FK | `5. Case Study Database Design.pptx` | slide 2 (ERD, physical design) | D | `wilayah_administrasi` + FK `kode_kelurahan` | uji FK menolak kode asing |
| OLTP sebagai sumber, DW terpisah | DW menampung data dari OLTP, analisis offline | `03_DATA_WAREHOUSE_OLAP/Week 11 OLAP (2).pdf` | hal. 6 | D | DB OLTP `udd_g2_test` terpisah dari `udd_dw_demo` | Bab 7 |
| Langkah desain dimensional | proses bisnis, granularity, dimensi, fakta (Kimball & Ross) | `TRANSKRIP DATA WAREHOUSE BU MAR.txt` | baris 474-478 (19:01-19:24); granularity baris 493-506 | D | grain F1 = 1 pendaftaran; F4 = 1 penyumbangan; F3 = tanggal x komponen x golongan | Bab 7 |
| Tabel fakta | fact table | `Week 11 OLAP (2).pdf` | hal. 8 | D | `fact_pelayanan_donor`, `fact_penyumbangan`, `fact_persediaan_harian` | DDL |
| Dimensi menjelaskan fakta | dimension table | transkrip | fakta baris 392-400 (7:36-8:46); dimensi baris 403-418 (9:09-11:12) | D | `dim_waktu`, `dim_wilayah`, `dim_profil`, `dim_golongan`, `dim_komponen` | DDL |
| Star schema | star schema | `Week 11 OLAP (2).pdf`; transkrip | hal. 11; baris 270 (35:39) | D | 3 star berbagi dimensi | Bab 7 |
| Primary key fakta | PK gabungan atau kunci tunggal | transkrip | baris 419-422 (11:25-11:53) | D | PK natural `id_pemesanan`/`id_penyumbangan`; F3 PK komposit | DDL |
| Surrogate key dimensi | SK | - | - | K | SK `yyyymmdd` (waktu), AUTO_INCREMENT stabil (wilayah) | S20-S23 |
| ETL | extract, transform (filter, cleaning, join, sort), load; Pentaho sebagai alat | transkrip | baris 177-184 (23:38-24:30), 279 (36:54) | D | job `etl/pentaho/jb_demo_muat_penuh.kjb` | S01-S12, S30-S32 |
| Missing value domisili | penanganan data tidak lengkap | - | - | K | `sk_wilayah = -1` "Domisili belum terpetakan" | J01-J04 |
| Cube | data cube N-dimensi | `Week 11 OLAP (2).pdf` | hal. 9 | D | 3 cube di `olap/mondrian/udd_dw_demo.xml` | J01 |
| Hierarki dan drill-down | hierarki agregasi, drilling down | `Week 11 OLAP (2).pdf` | hal. 14-15 | D | Wilayah: Cakupan > Kota > Kecamatan > Kelurahan; Waktu: Tahun > Kuartal > Bulan > Tanggal; Profil: Kelompok Lebar > Kelompok 5 Tahun > Jenis Kelamin | J02, J03 |
| Roll-up | rolling up | `Week 11 OLAP (2).pdf`; transkrip | hal. 16; baris 548 (28:29) | D | collapse ke Kota | J04 |
| Slice dan dice, pivot | slicing-and-dicing, pivot | `Week 11 OLAP (2).pdf` | hal. 18-19 | D | slice tahun 2025 (J06); swap axes (J05); filter tahun + golongan di dashboard (F03) | J05, J06, F03 |
| ROLAP | OLAP di atas basis data relasional | `Week 11 OLAP (2).pdf` | hal. 25 | D | Mondrian membaca MySQL `udd_dw_demo` | MDX 13 query |
| Schema Workbench: koneksi, dimensi, hierarki, level, cube, measure, MDX | membuat schema Mondrian | `03_DATA_WAREHOUSE_OLAP/Materi Ajar Proses OLAP (1).pdf` | hal. 2-4 (Workbench, driver, koneksi), 7 (hierarchy dan level dim_waktu), 8-9 (cube, fact table, measure), 10 (MDX Query Editor) | D | `olap/mondrian/udd_dw_demo.xml` | WF01-WF07 (`docs/uas/evidence/workbench_final/`) |
| Mondrian di Tomcat (JPivot) | konfigurasi webapp Mondrian | `Materi Ajar Proses OLAP (1).pdf`; `10. praktikum OLAP.pdf` | MA hal. 10-11; praktikum hal. 1 (XAMPP untuk Tomcat), hal. 2 (Workbench 3.14), hal. 3 (cube, OLAP view, drill) | D | `olap/mondrian/jpivot/*.jsp`, `olap/mondrian/tomcat/mondrian.xml.example` | J01-J07 |
| Dashboard dari data warehouse | tampilan dashboard dari DW | transkrip | baris 281 (37:09) | D | `/admin/analitik` | F01-F07 |
| Laravel membaca DW lewat SQL, bukan XMLA | integrasi | - | - | K | koneksi `dw` + `AnalitikDw` | rekonsiliasi Laravel = SQL = MDX |
| Persediaan harian semi-aditif, rekonstruksi riwayat | periodic snapshot | - | - | K | F3 tidak dijumlah antarhari | F06, J07 |
| Akun least-privilege, privasi wilayah kecil | keamanan data | - | - | K | `udd_dw_reader` SELECT-only; penggabungan kelompok < 5 | AdminAnalitikDwTest |
| MySQL `CAST(... AS CHAR)` untuk urutan ENUM | perilaku ENUM MySQL | dokumentasi MySQL 8.4 (ENUM diurutkan menurut indeks) | - | R | 4 controller petugas | test RED/GREEN |

## C. Teknologi yang dipakai dan alasannya
| Teknologi | Fungsi | Dibahas di materi? |
|---|---|---|
| PHP + Laravel + Blade + CSS | aplikasi UTS existing dan dashboard | ya (MVC, CRUD) |
| MySQL 8.4 | OLTP dan data warehouse | ya (basis data relasional) |
| Pentaho Data Integration 9.4 (Spoon/Kitchen) | ETL | ya, disebut sebagai alat ETL (transkrip baris 184, 279) |
| Mondrian Schema Workbench 3.14 | membuat schema cube dan menguji MDX | ya (Materi Ajar, praktikum) |
| Mondrian 3.5 + JPivot di Tomcat 8.5 (XAMPP) | pivot table, drill-down, roll-up, slice | ya (Materi Ajar hal. 10-11, praktikum hal. 1) |
| Python 3 + Playwright | hanya untuk pengujian E2E dan pembangkit data sintetis; tidak dipakai aplikasi | tidak; alat bantu uji (K) |
| JavaScript kecil (satu `<script>` di `resources/views/partials/wilayah-select.blade.php`, `fetch` ke endpoint wilayah) | dropdown provinsi sampai kelurahan bertingkat | tidak; minimal dan diperlukan browser (K) |
Tidak ditambahkan framework frontend, database lain, machine learning, atau analisis spasial lanjutan.
