# Alur sistem OLTP ke ETL ke DW ke OLAP ke Laravel

Data analisis adalah **data sintetis** (dibangkitkan dengan seed 7), bukan data pendonor UDD yang nyata.

```mermaid
flowchart LR
  A[Aplikasi Laravel UTS + G2<br/>OLTP MySQL udd_g2_test] -->|Extract: Table Input SQL| B[Pentaho PDI 9.4<br/>job jb_demo_muat_penuh]
  B -->|Transform: lookup SK, validasi wilayah, hitung ukuran| B
  B -->|Load: Insert/Update| C[(Data warehouse MySQL<br/>udd_dw_demo: 5 dimensi, 3 fakta)]
  B -->|tr_cek_rekonsiliasi: 12 cek, Abort bila selisih| C
  C -->|SQL, akun baca-saja udd_dw_reader| D[Laravel /admin/analitik<br/>AnalitikDw.php]
  C -->|ROLAP| E[Mondrian schema udd_dw_demo.xml]
  E --> F[Schema Workbench 3.14: desain + MDX]
  E --> G[Tomcat + JPivot: drill-down, roll-up, slice, pivot]
```

## 1. OLTP (aplikasi UTS)
Pendonor mendaftar jadwal donor (`pemesanan_donor`), mengisi kuesioner, check-in, seleksi, penyumbangan, unit komponen, pelulusan, distribusi, persediaan. G2 menambah master wilayah resmi (`wilayah_administrasi`, Kepmendagri 300.2.2-2138/2025) dan domisili tingkat kelurahan pada pendonor serta salinan domisili saat mendaftar (`kode_kelurahan_saat_pesan`).

## 2. ETL (Pentaho)
`etl/pentaho/jb_demo_muat_penuh.kjb` menjalankan berurutan: dimensi waktu, profil, golongan, komponen, wilayah, peta pseudonim pendonor, tiga fakta, rekonsiliasi, dan pencatatan `etl_run`. Koneksi memakai variabel `${DEMO_*}` dari `kettle.properties` di folder rahasia, jadi file `.ktr` tidak memuat sandi. Run ulang tidak menggandakan data (Insert/Update dengan kunci alami).

## 3. Data warehouse
| Fakta | Grain | Ukuran utama |
|---|---|---|
| `fact_pelayanan_donor` | 1 pendaftaran jadwal donor | pendaftaran, check-in, seleksi layak, berhasil, gagal, dibatalkan, tidak hadir, volume |
| `fact_unit_darah` | 1 unit komponen darah | dibuat, didistribusikan, kedaluwarsa, ditolak pelulusan, tersedia, menunggu pelulusan, hari sampai distribusi; `kunci_pendonor` untuk jumlah pendonor per golongan |
| `fact_persediaan_harian` | tanggal x komponen x golongan | stok efektif (semi-aditif: tidak dijumlah antarhari), jumlah minimum, penanda rendah |
Dimensi: waktu, wilayah (Cakupan > Kab/Kota > Kecamatan > Kelurahan), profil (kelompok usia, jenis kelamin), golongan, komponen.

## 4. OLAP (Mondrian)
Tiga cube pada `olap/mondrian/udd_dw_demo.xml` di atas tabel MySQL (ROLAP). Nama tampilan memakai istilah UDD (atribut `caption`), sedangkan identifier MDX tetap sehingga query dan rekonsiliasi tidak berubah. JPivot (Tomcat 8.5, port 8090) dipakai untuk demonstrasi operasi OLAP.

## 5. Laravel
`/admin/analitik` (peran ADMIN) membaca warehouse langsung dengan **SQL** melalui koneksi `dw`; Laravel **tidak** memakai XMLA atau API Mondrian. Angka dashboard, SQL DW, MDX, dan OLTP direkonsiliasi dan sama. Bila warehouse tidak terjangkau, halaman menampilkan pesan terkendali dan fitur CRUD lain tetap berjalan.

## 6. Penjelasan singkat setiap teknologi (untuk tanya jawab)
| Pertanyaan dosen yang mungkin | Jawaban singkat |
|---|---|
| Mengapa star schema? | Pertanyaan bisnis berpusat pada tiga proses (pelayanan, penyumbangan, persediaan); star schema membuat join sederhana dan dimensi dapat dipakai bersama. |
| Apa grain tiap fakta? | Tabel di atas. Grain ditentukan dulu agar ukuran tidak ganda. |
| Mengapa persediaan tidak dijumlah antarhari? | Stok adalah saldo pada satu tanggal (snapshot), sehingga yang benar adalah nilai akhir periode atau rata-rata, bukan jumlah. |
| Bagaimana data kosong ditangani? | Pendaftaran tanpa domisili masuk anggota "Domisili belum terpetakan" (`sk_wilayah = -1`), tetap dihitung. |
| Bagaimana membuktikan ETL benar? | `tr_cek_rekonsiliasi` membandingkan 12 angka DW dengan SQL independen ke OLTP; bila ada selisih job berhenti dan `etl_run` tidak ditulis. |
| Apakah dashboard memakai Mondrian? | Tidak. Dashboard memakai SQL ke warehouse yang sama; Mondrian dipakai untuk cube, MDX, dan JPivot. Angkanya identik. |
| Mengapa ada data sintetis? | Data operasional nyata tidak boleh dipakai; generator berseed membuat data yang dapat direproduksi. |
| Apa itu Python/Playwright di proyek? | Alat uji browser dan pembangkit data sintetis saja; bukan bagian aplikasi. |
