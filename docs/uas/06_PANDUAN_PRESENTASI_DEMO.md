# Panduan presentasi dan demonstrasi (Senin, 30 November 2026)

Sebutkan sejak awal: **seluruh data analisis adalah data sintetis** (generator berseed 7), bukan data pendonor UDD nyata.
Lokasi demo yang sudah diuji (29-11-2026): aplikasi dari worktree branch integrasi `C:\Users\fawwaz\UAS_BASDAT_INTEGRASI_REPO` dengan MySQL TEST 3307. Database operasional 3306 (Laragon) tidak dipakai; **jangan menekan Stop di Laragon** karena ikut mematikan MySQL TEST.
Angka acuan berikut berasal dari log uji (`docs/uas/evidence/hasil_uji_worktree/`): 1.266 pendaftaran oleh 408 pendonor, 1.038 hadir, 831 donor berhasil, 331.450 mL; Kota Surabaya 799, luar kota 339, belum terpetakan 128; tahun 2025: 389 pendaftaran, 248 donor berhasil; stok FFP 31-10-2026: 49.

## A. Startup aman (15 menit sebelum presentasi)
PowerShell 1:
```powershell
& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\poc_mysql.ps1" start
```
Hasil: `listen=127.0.0.1:3307` (bila "port 3307 sudah dipakai", MySQL TEST sudah menyala).
PowerShell 2 (biarkan terbuka):
```powershell
cd "C:\Users\fawwaz\UAS_BASDAT_INTEGRASI_REPO"; php artisan serve --host=127.0.0.1 --port=8010
```
PowerShell 3:
```powershell
& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\poc_tomcat.ps1" start
```
Pemeriksaan cepat: `http://127.0.0.1:8010/login` terbuka; `http://127.0.0.1:8090/mondrian/testpage.jsp?query=demo_pelayanan` menampilkan tabel. Sandi akun sintetis ada di `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\sintetis_passwords.txt` (buka di Notepad, jangan diproyeksikan).
Buka Spoon dan Workbench lebih awal karena lambat (lihat langkah 8 dan 12).

## B. Urutan demonstrasi
| No | Yang dilakukan | Path / klik | Yang harus terlihat | Referensi screenshot | Kalimat penjelasan |
|---|---|---|---|---|---|
| 1 | MySQL TEST | perintah A.1 | `listen=127.0.0.1:3307` | - | "Demo memakai instance TEST terpisah dari database operasional." |
| 2 | Laravel | perintah A.2, buka `http://127.0.0.1:8010/login` | halaman login | - | "Aplikasi UTS yang sama, sudah ditambah fitur UAS." |
| 3 | Login ADMIN | `sintetis.admin@contoh.test` | dashboard admin, menu Analisis Donor | R03 | "Peran dibatasi middleware: ADMIN, PETUGAS, PENDONOR." |
| 4 | CRUD UTS | menu Jadwal (`/admin/jadwal`): lihat daftar, buka form tambah | daftar jadwal, form | R03, R04 | "CRUD UTS tetap berjalan; suite MySQL 492/492, SQLite 491 lulus + 1 khusus MySQL, dan E2E 54/54." |
| 5 | Pendaftaran donor + domisili | jendela privat: `/register`; pilih Provinsi Jawa Timur > Kota Surabaya > Rungkut > Kalirungkut (jangan kirim) | dropdown terisi bertingkat | W01, R01, W02 | "Master wilayah dari Kepmendagri 300.2.2-2138/2025; domisili saat mendaftar disimpan sebagai snapshot." |
| 6 | Dashboard analitik | ADMIN > Analisis Donor (`/admin/analitik`); filter Tahun 2025, Golongan O; klik rincian Kota Surabaya > Rungkut | 1.266 / 408 / 831; 2025: 389; rincian kecamatan | F01-F05 | "Angka dashboard dibaca dari data warehouse lewat SQL, bukan dari tabel OLTP." |
| 7 | Desain dimensional | buka `database/warehouse/01_ddl_dw_demo.sql` di VS Code | 5 `dim_*`, 3 `fact_*` | - | lihat bagian C |
| 8 | Job Pentaho | `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\gui\spoon_open.cmd" "C:\Users\fawwaz\UAS_BASDAT_INTEGRASI_REPO\etl\pentaho\jb_demo_muat_penuh.kjb"` | diagram job | SF01 (bila sudah diambil) | "Satu job memuat dimensi dulu, lalu fakta, lalu rekonsiliasi." |
| 9 | Transformasi | File > Open `tr_dim_wilayah.ktr` dan `tr_fact_pelayanan.ktr` | diagram langkah | SF03, SF08 | "Extract dari OLTP, transform lookup, load Insert/Update." |
| 10 | Lookup surrogate key | di `tr_fact_pelayanan`, klik ganda `sk_wilayah` | field kunci dan SK | SF11 | "Kode kelurahan diganti surrogate key dimensi; kode tak dikenal menghentikan ETL." |
| 11 | Hasil ETL + rekonsiliasi | Run job > Execution Results | semua Success, 0 error | SF15, SF16; log `09_etl_kitchen_worktree.txt`, `10_integritas_rekonsiliasi.txt` | "Rekonsiliasi membandingkan 15 angka DW dengan SQL independen ke OLTP; selisih 0." |
| 12 | Schema Workbench | `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\dw_demo\gui\workbench_open.cmd"`; Options > Connection; File > Open `C:\Users\fawwaz\UAS_BASDAT_INTEGRASI_REPO\olap\mondrian\udd_dw_demo.xml` | nama schema sistem, 3 cube | WF01 | "Schema Mondrian memetakan tabel fakta dan dimensi menjadi cube." |
| 13 | Cube, hierarchy, level, measure | expand Wilayah > Hierarchy; cube Pelayanan Donor > measure | 4 level wilayah; caption measure | WF03, WF05 | "Hierarki memungkinkan drill-down dari cakupan ke kelurahan." |
| 14 | MDX | File > New > MDX Query, kueri WF07 (lihat `PANDUAN_SESI_GUI_FINAL.md`) | A 70, AB 21, B 57, O 100 | WF07; `olap/mondrian/hasil/` | "Total 248 sama dengan drill tahun 2025 di JPivot dan SQL." |
| 15 | JPivot | `http://127.0.0.1:8090/mondrian/testpage.jsp?query=demo_pelayanan`: klik + pada Semua Wilayah, Kota Surabaya, lalu - (roll-up); ikon MDX untuk slice 2025; `?query=demo_penyumbangan` untuk dice 2025 x O | 799/339/128; Rungkut 45; 2025 = 389; O 2025 = 100 | J01-J07, J08-J11 | "Drill-down, roll-up, slice, dice, dan pivot pada cube yang sama." |
| 16 | Hubungan DW dengan grafik Laravel | bandingkan F01/F03 dengan J02/J11 | angka identik | F01, F03, J02, J11 | "Laravel dan Mondrian membaca warehouse yang sama; diuji identik." |

## C. Penjelasan singkat
- **Mengapa data warehouse**: analisis lintas waktu dan wilayah tanpa membebani OLTP (Week 11 OLAP hal. 6).
- **Fakta dan grain**: `fact_pelayanan_donor` 1 baris per pendaftaran; `fact_penyumbangan` 1 baris per penyumbangan; `fact_persediaan_harian` 1 baris per tanggal x komponen x golongan (snapshot, tidak dijumlah antarhari).
- **Dimensi**: waktu, wilayah, profil (usia, jenis kelamin), golongan, komponen.
- **ETL**: transkrip dosen baris 177-184 (extract, transform, load; Pentaho disebut sebagai alat).
- **Surrogate key**: keputusan desain kelompok (bukan isi materi dosen).
- **OLAP**: drill-down/roll-up (Week 11 hal. 14-16), slice-dice (hal. 18-19), cube (hal. 9).
- **Data sintetis**: `scripts/uas/sintetis/gen_dummy_oltp_v2.py --seed 7`; dua kali dibangkitkan hasilnya identik.
- **Rekonsiliasi**: `database/warehouse/20_rekonsiliasi_mdx_dw_oltp.sql` dan `tr_cek_rekonsiliasi.ktr`.
Matriks lengkap dengan halaman/slide: `docs/uas/05_MATRIKS_MATERI_KULIAH.md`.

## D. Pemulihan cepat
| Masalah | Tindakan |
|---|---|
| Login gagal / error koneksi database | `& "C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\poc_mysql.ps1" status`; bila mati, `start` (crash recovery otomatis) |
| Port 8010 dipakai | jalankan `php artisan serve --host=127.0.0.1 --port=8012` dan buka port itu |
| Dashboard menampilkan "Data analisis sedang tidak dapat dibaca" | MySQL TEST mati atau akun DW bermasalah; nyalakan MySQL; CRUD tetap berjalan (diuji 10/10) |
| JPivot tidak terbuka | `poc_tomcat.ps1 stop` lalu `start`; tunggu 20 detik |
| Spoon/Workbench tidak terbuka | pakai skenario cadangan E |

## E. Skenario cadangan (bukan eksekusi live)
Katakan dengan jelas: "Berikut screenshot dan log dari eksekusi nyata pada 29 November 2026", lalu tunjukkan:
- Laravel: `docs/uas/evidence/laravel/` (F01-F07, R01-R07, W01-W03).
- JPivot: `docs/uas/evidence/jpivot/` (J01-J11).
- Spoon: `docs/uas/evidence/spoon_final/` (SF01-SF19, sesi 29/30-11-2026 dari file worktree) dan log `docs/uas/evidence/hasil_uji_worktree/09_etl_kitchen_worktree.txt`.
- Workbench: `docs/uas/evidence/workbench_final/` (WF01-WF07); hasil MDX `olap/mondrian/hasil/MDX_hasil_mondrian314.txt`.
- Pengujian: `docs/uas/04_HASIL_PENGUJIAN_FINAL.md`.
