# Panduan presentasi dan demonstrasi (Senin, 30 November 2026)

Sebutkan sejak awal: **seluruh data analisis adalah data sintetis** (generator berseed 7), bukan data pendonor UDD nyata.
Lokasi demo final (diuji 30-11-2026 dari kondisi semua layanan mati): folder UTS utama `C:\Users\fawwaz\OneDrive\Dokumen\SEMESTER 5\Basis Data\UTS\Sistem_Donor_Darah_UDD` (`main` = `e99b227`) dengan MySQL TEST 3307. Database operasional lama 3306 tidak dipakai.
Angka acuan berikut berasal dari log uji (`docs/uas/evidence/hasil_uji_main/`): 1.266 pendaftaran oleh 408 pendonor, 1.038 hadir, 831 donor berhasil, 331.450 mL; Kota Surabaya 799, luar kota 339, belum terpetakan 128; tahun 2025: 389 pendaftaran, 248 donor berhasil; stok FFP 31-10-2026: 49.

## A. Startup (5 menit sebelum presentasi)
1. Buka **Laragon** > **Start All**. Laragon otomatis menyalakan MySQL TEST 3307 dan Tomcat/JPivot 8090 (Procfile, lihat `03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md` bagian 1a).
2. VS Code > Open Folder (folder UTS utama) > Terminal:
```powershell
php artisan serve
```
3. Pemeriksaan cepat: `http://127.0.0.1:8000/login` terbuka; `http://127.0.0.1:8090/mondrian/testpage.jsp?query=demo_pelayanan` menampilkan tabel. Sandi akun sintetis ada di `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\sintetis_passwords.txt` (buka di Notepad, jangan diproyeksikan).
4. Bila login gagal karena database: klik dua kali `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\START_UAS_TEST.cmd` (cadangan, aman diulang).
5. Sesudah presentasi: Ctrl+C pada `php artisan serve`, tutup Spoon/Workbench tanpa menyimpan, klik dua kali `STOP_UAS_TEST.cmd` (shutdown bersih), baru Stop Laragon.

Buka Spoon dan Workbench lebih awal karena lambat (lihat langkah 8 dan 12).

## B. Urutan demonstrasi
| No | Yang dilakukan | Path / klik | Yang harus terlihat | Referensi screenshot | Kalimat penjelasan |
|---|---|---|---|---|---|
| 1 | Database | Laragon menyala; sebut instance TEST 3307 | - | - | "OLTP sintetis dan warehouse berada di instance MySQL TEST terpisah dari database operasional." |
| 2 | Laravel | `php artisan serve`, buka `http://127.0.0.1:8000/login` | halaman login | - | "Aplikasi UTS yang sama, sudah ditambah fitur UAS." |
| 3 | Login ADMIN | `admin@udd.test` | dashboard admin, menu Analisis Donor | R03 | "Peran dibatasi middleware: ADMIN, PETUGAS, PENDONOR." |
| 4 | CRUD UTS | menu Jadwal (`/admin/jadwal`): lihat daftar, buka form tambah | daftar jadwal, form | R03, R04 | "CRUD UTS tetap berjalan; suite MySQL 499/499, SQLite 498 lulus + 1 khusus MySQL, dan E2E 57/57." |
| 5 | Pendaftaran donor + domisili | jendela privat: `/register`; pilih Provinsi Jawa Timur > Kota Surabaya > Rungkut > Kalirungkut (jangan kirim) | dropdown terisi bertingkat | W01, R01, W02 | "Master wilayah dari Kepmendagri 300.2.2-2138/2025; domisili saat mendaftar disimpan sebagai snapshot." |
| 6 | Dashboard analitik | ADMIN > Analisis Donor (`/admin/analitik`); filter Tahun 2025, Golongan O; klik rincian Kota Surabaya > Kota Surabaya > Rungkut (sampai kelurahan) | 1.266 / 408 / 831; 2025: 389; semua kecamatan dan kelurahan tampil sendiri; persediaan tanpa tanda bintang | F01-F05, `ui_dashboard_final/sesudah/D01-D04` | "Angka dashboard dibaca dari data warehouse lewat SQL, bukan dari tabel OLTP." |
| 7 | Desain dimensional | buka `database/warehouse/01_ddl_dw_demo.sql` di VS Code | 5 `dim_*`, 3 `fact_*` | - | lihat bagian C |
| 8 | Job Pentaho | `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\gui\spoon_open.cmd" "C:\Users\fawwaz\OneDrive\Dokumen\SEMESTER 5\Basis Data\UTS\Sistem_Donor_Darah_UDD\etl\pentaho\jb_demo_muat_penuh.kjb"` | diagram job | SF01, SIM03 | "Satu job memuat dimensi dulu, lalu fakta, lalu rekonsiliasi." |
| 9 | Transformasi | File > Open `tr_dim_wilayah.ktr` dan `tr_fact_pelayanan.ktr` | diagram langkah | SF03, SF08 | "Extract dari OLTP, transform lookup, load Insert/Update." |
| 10 | Lookup surrogate key | di `tr_fact_pelayanan`, klik ganda `sk_wilayah` | field kunci dan SK | SF11 | "Kode kelurahan diganti surrogate key dimensi; kode tak dikenal menghentikan ETL." |
| 11 | Hasil ETL + rekonsiliasi | tunjukkan SF15/SF16/SIM01; menjalankan job (Run > Execution Results) opsional: Insert/Update idempoten, isi DW tetap, hanya `etl_run` bertambah | semua Success, 0 error | SF15, SF16, SIM01; log `hasil_uji_main/09_r2_etl_kitchen_main.txt` | "Di dalam job, `tr_cek_rekonsiliasi` menjalankan 12 cek DW terhadap SQL independen ke OLTP; bila ada selisih job berhenti. Di luar ETL, skrip `integritas.py` membandingkan 15 KPI DW vs OLTP; selisih 0." |
| 12 | Schema Workbench | `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\gui\workbench_open.cmd"`; Options > Connection; File > Open `C:\Users\fawwaz\OneDrive\Dokumen\SEMESTER 5\Basis Data\UTS\Sistem_Donor_Darah_UDD\olap\mondrian\udd_dw_demo.xml` | nama schema sistem, 3 cube | WF01 | "Schema Mondrian memetakan tabel fakta dan dimensi menjadi cube." |
| 13 | Cube, hierarchy, level, measure | expand Wilayah > Hierarchy; cube Pelayanan Donor > measure | 4 level wilayah; caption measure | WF03, WF05 | "Hierarki memungkinkan drill-down dari cakupan ke kelurahan." |
| 14 | MDX | File > New > MDX Query, kueri WF07 (bagian F) | A 70, AB 21, B 57, O 100 | WF07, SIM02; `olap/mondrian/hasil/` | "Total 248 sama dengan drill tahun 2025 di JPivot dan SQL." |
| 15 | JPivot | `http://127.0.0.1:8090/mondrian/testpage.jsp?query=demo_pelayanan`: klik + pada Semua Wilayah, Kota Surabaya, lalu - (roll-up); ikon MDX untuk slice 2025; `?query=demo_unit_darah` untuk unit darah per komponen 2025 | 799/339/128; Rungkut 45; 2025 = 389; O 2025 = 100 | J01-J07, J08-J11 | "Drill-down, roll-up, slice, dice, dan pivot pada cube yang sama." |
| 16 | Hubungan DW dengan grafik Laravel | bandingkan F01/F03 dengan J02/J11 | angka identik | F01, F03, J02, J11 | "Laravel dan Mondrian membaca warehouse yang sama; diuji identik." |

## C. Penjelasan singkat
- **Mengapa data warehouse**: analisis lintas waktu dan wilayah tanpa membebani OLTP (Week 11 OLAP hal. 6).
- **Fakta dan grain**: `fact_pelayanan_donor` 1 baris per pendaftaran; `fact_unit_darah` 1 baris per unit komponen darah (didistribusikan, kedaluwarsa, tidak lulus pelulusan, atau masih tersedia, dinilai pada tanggal acuan); `fact_persediaan_harian` 1 baris per tanggal x komponen x golongan (snapshot periodik yang direkonstruksi dari riwayat unit, bukan stok yang dicatat setiap hari; tidak dijumlah antarhari).
- **Batas data sintetis**: 19 dari 20 aturan bisnis tanpa pelanggaran; 2 donor berhasil melanggar interval 2 bulan kalender sebanyak 1 hari (generator memakai 60 hari). Ini temuan kualitas data; dataset dipertahankan agar angka demo konsisten, bukan karena pelanggaran dianggap benar. Aplikasi sendiri menolak pemesanan seperti itu (`08_DATA_SINTETIS_DAN_ALUR_OLTP_DW.md` bagian 4).
- **Asal data operasional**: generator Python (seed 7) -> CSV -> importer PHP mengisi OLTP `udd_g2_test`; Laravel membaca dan menulis database yang sama; Pentaho mengambil dari OLTP itu ke warehouse. Tidak ada input manual ratusan pendonor lewat website, dan generator/importer/seeder/ETL tidak perlu dijalankan untuk membuka website.
- **Transaksi baru dari CRUD** masuk ke OLTP seketika, tetapi baru muncul di dashboard analitik dan JPivot sesudah job Pentaho dijalankan lagi (warehouse tidak real-time).
- **Contoh lineage**: unit #51 dari penyumbangan #25 (OLTP -> `fact_unit_darah` -> sel TC x 2026), lihat `08` bagian 5.
- **Dimensi**: waktu, wilayah, profil (usia, jenis kelamin), golongan, komponen.
- **ETL**: transkrip dosen baris 177-184 (extract, transform, load; Pentaho disebut sebagai alat).
- **Surrogate key**: keputusan desain kelompok (bukan isi materi dosen).
- **OLAP**: drill-down/roll-up (Week 11 hal. 14-16), slice-dice (hal. 18-19), cube (hal. 9).
- **Data sintetis**: `scripts/uas/sintetis/gen_dummy_oltp_v2.py --seed 7` (Python -> CSV) lalu importer PHP ke OLTP `udd_g2_test`; Pentaho membaca OLTP itu. Dua kali dibangkitkan hasilnya identik. Jawaban presentasi dan hasil verifikasi: `docs/uas/08_DATA_SINTETIS_DAN_ALUR_OLTP_DW.md`.
- **Rekonsiliasi**: `database/warehouse/20_rekonsiliasi_mdx_dw_oltp.sql` dan `tr_cek_rekonsiliasi.ktr`.
Matriks lengkap dengan halaman/slide: `docs/uas/05_MATRIKS_MATERI_KULIAH.md`.

## D. Pemulihan cepat
| Masalah | Tindakan |
|---|---|
| Login gagal / error koneksi database | klik dua kali `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\START_UAS_TEST.cmd` (crash recovery otomatis bila perlu) |
| Port 8000 dipakai | `php artisan serve --port=8001` dan buka port itu |
| Dashboard menampilkan "Data analisis sedang tidak dapat dibaca" | MySQL TEST mati atau akun DW bermasalah; `START_UAS_TEST.cmd`; CRUD tetap berjalan (diuji 10/10) |
| JPivot tidak terbuka | `START_UAS_TEST.cmd`; tunggu sampai 60 detik |
| Spoon/Workbench tidak terbuka | pakai skenario cadangan E |

## E. Skenario cadangan (bukan eksekusi live)
Katakan dengan jelas: "Berikut screenshot dan log dari eksekusi nyata pada 29-30 November 2026", lalu tunjukkan:
- Laravel: `docs/uas/evidence/laravel/` (F01-F07, R01-R07, W01-W03).
- JPivot: `docs/uas/evidence/jpivot/` (J01-J11).
- Spoon: `docs/uas/evidence/spoon_final/` (SF01-SF16, SF18, SF19; diambil dari file worktree yang isinya sama dengan `main`) dan `docs/uas/evidence/simulasi_main/` (SIM01, SIM03 dari folder utama); log `docs/uas/evidence/hasil_uji_main/09_r2_etl_kitchen_main.txt`.
- Workbench: `docs/uas/evidence/workbench_final/` (WF01-WF07) dan `docs/uas/evidence/simulasi_main/SIM02_workbench_mdx_dari_folder_utama.png`; hasil MDX `olap/mondrian/hasil/MDX_hasil_mondrian314.txt`.
- Pengujian: `docs/uas/04_HASIL_PENGUJIAN_FINAL.md`; data sintetis: `docs/uas/08_DATA_SINTETIS_DAN_ALUR_OLTP_DW.md`.

## F. Kueri MDX WF07 (Schema Workbench, tanpa titik koma)
```
select {[Measures].[Jumlah Unit], [Measures].[Didistribusikan], [Measures].[Kedaluwarsa]} on columns,
  {[Komponen].Children} on rows
from [Unit Darah]
where ([Waktu].[2025])
```
Hasil (data A1, SQL DW 8-12-2026): FFP 115 / 99 / 13; PRC 209 / 189 / 11; TC 123 / 92 / 25; WB 53 / 52 / 1. Screenshot WF07 dan SIM02 diambil ulang sesudah A1.
