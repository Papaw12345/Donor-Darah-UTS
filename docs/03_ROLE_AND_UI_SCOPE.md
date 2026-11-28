# 03 - Role and UI Scope

## Status Dokumen

Dokumen ini merupakan source of truth untuk pembagian akses, menu, fungsi, dan batasan antarpengguna.

Terdapat tiga peran:

- `PENDONOR`
- `PETUGAS`
- `ADMIN`

Dalam implementasi, tidak boleh:

- memindahkan fungsi dari satu peran ke peran lain tanpa instruksi;
- menambahkan menu baru tanpa kebutuhan yang jelas;
- membuat menu placeholder;
- membuat tombol yang tidak memiliki aksi;
- membuat CRUD untuk setiap tabel hanya karena tabel tersebut ada.

Prinsip utama UI:

**Semua yang terlihat dan dapat diklik harus berfungsi.**

Tidak semua tabel basis data membutuhkan menu tersendiri.

---

# 1. Authentication dan Akses Dasar

## Pendonor

Pendonor dapat melakukan registrasi sendiri melalui aplikasi.

Registrasi meminta NIK tepat 16 digit numerik dan tanggal lahir yang tidak di masa depan; usia minimal 17 tahun. `nomor_donor` diterbitkan server dari `id_pendonor` sebagai `DNR-000001`, immutable, dan tidak diinput pengguna. Usia dihitung saat diperlukan; booking memeriksa ulang usia terhadap tanggal jadwal. Registrasi tidak meminta golongan darah.

Setelah registrasi, Pendonor dapat login menggunakan akun miliknya.

## Petugas

Petugas tidak melakukan registrasi sendiri.

Akun Petugas dibuat dan dikelola oleh Admin.

Petugas login menggunakan akun yang telah dibuat dan masih berstatus aktif. Ketika Admin membuat Petugas, server menerbitkan `nomor_petugas` dari `id_petugas` sebagai `PTG-000001`; nomor immutable dan tidak diinput Admin atau pengguna.

## Admin

Admin tidak melakukan registrasi melalui halaman publik.

Admin login menggunakan akun dengan `akun.peran = ADMIN`.

Cara teknis pembuatan akun Admin awal tidak ditentukan pada dokumen ini dan akan ditetapkan pada tahap implementasi.

## Aturan Umum Login

Setelah login, pengguna diarahkan ke area aplikasi sesuai perannya.

Akun dengan:

`akun.status_akun = NONAKTIF`

tidak boleh menggunakan fungsi aplikasi.

Hak akses tidak boleh hanya disembunyikan dari antarmuka. Route, controller, atau mekanisme otorisasi juga harus membatasi akses berdasarkan peran.

---

# 2. PENDONOR

## Peran

Pendonor merupakan pengguna yang menjalani proses pelayanan donor dari sisi pengguna.

Pendonor hanya boleh mengakses data dan aktivitas yang berkaitan dengan dirinya sendiri.

Pendonor tidak menentukan keputusan medis dan tidak menjalankan fungsi operasional UDD.

## Menu / Fitur

### Dashboard

Menampilkan ringkasan:

- informasi pendonor;
- status pemesanan donor yang sedang aktif;
- informasi donor berikutnya;
- pemberitahuan terbaru.

Dashboard hanya berfungsi sebagai ringkasan dan navigasi.

#### Keputusan Proyek Phase 7 Completion - Ringkasan Pemesanan Aktif

Untuk menutup Gate Phase 7, ringkasan pemesanan aktif pada Dashboard Pendonor menggunakan ketentuan berikut:

- sumber data selalu Pendonor yang terhubung dengan akun `PENDONOR` yang sedang terautentikasi;
- dashboard menampilkan seluruh `pemesanan_donor` milik Pendonor tersebut yang mempunyai `status_pemesanan = TERJADWAL` atau `status_pemesanan = CHECK_IN`;
- `SELESAI`, `DIBATALKAN`, dan `TIDAK_HADIR` tidak ditampilkan sebagai pemesanan aktif;
- ringkasan tidak menambahkan filter berdasarkan tanggal jadwal. Apabila row masih berstatus aktif pada basis data, dashboard menampilkan state tersebut sebagaimana tersimpan;
- karena pemesanan pada `id_jadwal` berbeda dapat sama-sama valid, dashboard tidak memilih satu pemesanan sebagai pemesanan utama dan tidak menyembunyikan pemesanan aktif lain;
- urutan ringkasan adalah `jadwal_pelayanan.tanggal ASC`, `jadwal_pelayanan.jam_mulai ASC`, `pemesanan_donor.waktu_pemesanan ASC`, kemudian `pemesanan_donor.id_pemesanan ASC` sebagai tie-breaker deterministik;
- setiap item ringkasan minimal menampilkan tanggal jadwal, jam pelayanan, dan `status_pemesanan`;
- dashboard menyediakan link nyata menuju halaman `Agenda Donor Saya` untuk tindakan atau informasi lebih rinci;
- dashboard tidak menambahkan tombol buat pemesanan, pembatalan, pengisian kuesioner, pembuatan kode check-in, atau aksi mutasi lain di dalam ringkasan ini;
- apabila tidak ada pemesanan aktif, dashboard menampilkan empty state yang terkendali;
- Dashboard Pendonor tetap menggunakan `GET` dan bersifat hanya-baca. Membuka dashboard tidak mengubah status atau data pemesanan;
- Phase 7 Completion ini tidak menambahkan tabel, kolom, enum, index, status, atau perubahan schema.

### Profil Saya

Pendonor dapat:

- melihat profil sendiri;
- memperbarui data pribadi yang diperbolehkan.

Golongan darah yang sudah dikonfirmasi oleh UDD tidak boleh diubah secara bebas oleh Pendonor.

#### Batas Field Profil

Field yang dapat diperbarui oleh Pendonor:

- `nama_lengkap`;
- `tempat_lahir`;
- `alamat`;
- `nomor_telepon`;
- `pekerjaan`;
- `alamat_kantor`.

Field yang hanya dapat dilihat pada area Profil Saya dan tidak dapat diperbarui oleh Pendonor:

- NIK (`nik`);
- nomor donor (`nomor_donor`);
- jenis kelamin (`jenis_kelamin`);
- tanggal lahir (`tanggal_lahir`);
- golongan darah (`id_golongan_darah`);
- email akun (`akun.email`).

Golongan darah tetap dikendalikan melalui proses konfirmasi UDD. Pengelolaan password tidak menjadi bagian dari menu Profil Saya. Pendonor hanya dapat melihat dan memperbarui profilnya sendiri.

Pembatasan ini menjaga NIK sebagai identitas unik, nomor donor sebagai identitas operasional, serta jenis kelamin dan tanggal lahir sebagai data yang berkaitan dengan identitas atau aturan donor ulang. Golongan darah dikonfirmasi oleh UDD/Petugas, sedangkan email merupakan identitas akun autentikasi. Field yang dapat diperbarui dibatasi pada data profil pribadi, kontak, dan pekerjaan yang tidak mengubah kepemilikan transaksi atau aturan kelayakan donor.

### Jadwal Donor

Pendonor dapat:

- melihat jadwal pelayanan donor yang tersedia;
- melihat jadwal yang masih dibuka;
- melihat jadwal yang masih memiliki kapasitas.

Pada menu Jadwal Donor, jadwal dianggap tersedia untuk ditampilkan apabila:

- `status_jadwal = DIBUKA`;
- `tanggal` sama dengan atau setelah tanggal hari ini menurut waktu operasional WIB (`Asia/Jakarta`); dan
- khusus jadwal pada tanggal hari ini, waktu WIB sekarang belum melewati `jam_selesai` (`now <= jam_selesai`); dan
- sisa kapasitas lebih dari `0`.

Jadwal dengan tanggal sebelum hari ini, jadwal `DIBUKA` pada tanggal hari ini yang sudah melewati `jam_selesai`, jadwal `DITUTUP`, jadwal `DIBATALKAN`, atau jadwal yang sudah penuh tidak ditampilkan sebagai jadwal tersedia. Jadwal masa depan tidak dibatasi oleh jam berjalan pada hari ini.

`status_jadwal` tetap merupakan status administratif yang dikelola Admin. Sistem tidak mengubah `DIBUKA` menjadi `DITUTUP` secara otomatis setelah `jam_selesai`. `jam_mulai` tidak menjadi batas baru sehingga jadwal hari ini tetap dapat dipilih sebelum jam pelayanan dimulai apabila seluruh syarat lain terpenuhi.

Pendonor tidak dapat membuat atau mengubah jadwal pelayanan secara administratif.

### Agenda Donor

[AGREED DECISION] Istilah UI untuk keterikatan Pendonor pada satu jadwal donor adalah **Agenda Donor**. Istilah internal/schema tetap `pemesanan_donor`, `id_pemesanan`, `status_pemesanan`, dan nama teknis terkait; istilah teknis tersebut tidak diubah hanya untuk kebutuhan tampilan aplikasi.

Pendonor dapat:

- memilih jadwal donor;
- mendaftarkan diri pada jadwal donor melalui aksi **Daftar pada Jadwal Ini**;
- melihat agenda donor miliknya melalui halaman **Agenda Donor Saya**;
- membatalkan agenda donor selama masih diperbolehkan oleh aturan aplikasi.

Pendonor tidak boleh melihat atau mengubah agenda donor milik Pendonor lain. Pada penjelasan teknis di dokumen, istilah pemesanan tetap boleh digunakan ketika secara eksplisit merujuk row `pemesanan_donor` atau field lifecycle-nya.

#### Keputusan Terminologi UI Pendonor

[AGREED DECISION]

Terminologi pengguna untuk alur Pendonor adalah:

- daftar kesempatan donor: **Jadwal Donor**;
- aksi memilih satu jadwal: **Daftar pada Jadwal Ini**;
- proses pendaftaran yang berhasil membuat row `pemesanan_donor`: **Pendaftaran Donor**;
- row aktif yang ditampilkan kepada Pendonor: **Agenda Donor**;
- halaman agenda aktif: **Agenda Donor Saya**;
- pembatalan: **Batalkan Agenda Donor**;
- kuesioner Pendonor: **Kuesioner Pra-Donor**;
- kode kehadiran: **Kode Check-in**;
- riwayat transaksi penyumbangan: **Riwayat Donor**;
- identifier operasional Pendonor: **Nomor Donor**.

Istilah `Pemesanan`, `ID Pemesanan`, dan nama field/PK internal tidak digunakan sebagai label utama yang ditampilkan kepada Pendonor. Perubahan istilah UI ini tidak mengubah schema, model, route, controller, enum, lifecycle, authorization, maupun business rule.

#### Keputusan Proyek Phase 7D

Klarifikasi berikut merupakan keputusan proyek Phase 7D untuk bagian alur Pemesanan Donor yang sebelumnya belum ditentukan secara rinci.

- Kepemilikan pemesanan harus ditentukan dari Pendonor yang sedang terautentikasi. Identifier Pendonor yang dikirim oleh client tidak boleh digunakan untuk memberi akses ke pemesanan milik Pendonor lain.
- Pemesanan baru hanya dapat dibuat untuk jadwal `DIBUKA` dengan tanggal hari ini atau setelahnya menurut WIB (`Asia/Jakarta`), sisa kapasitas lebih dari `0`, kelayakan donor ulang terpenuhi terhadap tanggal jadwal yang dipilih, dan aturan pemesanan ulang untuk jadwal yang sama terpenuhi. Khusus jadwal hari ini, pemesanan baru hanya dapat dibuat selama waktu WIB sekarang belum melewati `jam_selesai`; tepat pada `jam_selesai` masih diperbolehkan.
- `jam_mulai` tidak membatasi pemesanan baru. Pemesanan sebelum jam pelayanan dimulai tetap diperbolehkan jika seluruh syarat lain terpenuhi, dan jadwal masa depan tidak dipengaruhi oleh jam berjalan pada hari ini.
- Untuk keperluan workflow dan UI, status pemesanan aktif adalah `TERJADWAL` dan `CHECK_IN`.
- Halaman `Agenda Donor Saya` menampilkan hanya row `pemesanan_donor` aktif tersebut. Row `SELESAI`, `DIBATALKAN`, dan `TIDAK_HADIR` tetap tersimpan sebagai data transaksi tetapi tidak ditampilkan pada daftar proses aktif Pendonor.
- Untuk kombinasi Pendonor dan jadwal yang sama, pemesanan berstatus `TERJADWAL`, `CHECK_IN`, `SELESAI`, atau `TIDAK_HADIR` menghalangi pemesanan baru. Hanya pemesanan berstatus `DIBATALKAN` yang tidak menghalangi pemesanan ulang pada jadwal yang sama.
- Pemesanan pada `id_jadwal` yang berbeda tidak otomatis dilarang oleh aturan duplikasi. Prototype ini tidak menambahkan aturan satu pemesanan per hari, konsep jadwal alternatif, atau pembatalan otomatis atas pemesanan lain.
- Pemesanan yang valid dibuat dengan status `TERJADWAL`; `waktu_pemesanan` diisi pada saat pembuatan menggunakan konvensi timestamp aplikasi; sedangkan `kode_checkin` dan `waktu_checkin` tetap `NULL`.
- Pendonor hanya dapat membatalkan pemesanan miliknya yang berstatus `TERJADWAL` dan tanggal jadwalnya belum lewat menurut WIB (`Asia/Jakarta`). Untuk jadwal hari ini, waktu WIB sekarang harus `<= jam_selesai`. Pembatalan mengubah status `TERJADWAL` menjadi `DIBATALKAN`.
- Pemesanan berstatus `CHECK_IN`, `SELESAI`, `TIDAK_HADIR`, atau `DIBATALKAN` tidak dapat dibatalkan oleh Pendonor.

Pembuatan kode check-in dan proses check-in bukan bagian implementasi Phase 7D.

Cutoff `jam_selesai` pada jadwal hari ini juga membatasi submit kuesioner/pembuatan kode baru dan pembatalan booking `TERJADWAL` oleh Pendonor. Tepat pada `jam_selesai` masih diperbolehkan; setelahnya operasi baru tersebut dan check-in baru ditolak. Kuesioner dan kode historical tetap dapat dilihat. Seleksi setelah check-in valid serta proses hilir tidak diberi cutoff baru.

### Kuesioner Pra-Donor

Pendonor dapat mengisi kuesioner kesehatan pradonasi untuk pemesanan miliknya sendiri.

Kuesioner diisi pada setiap kesempatan donor.

Sumber awal tidak menentukan batas waktu perubahan jawaban. Keputusan proyek Phase 7E kemudian mengunci perilaku prototype sebagai satu kali kirim: setelah submit berhasil, kuesioner dan jawaban yang tersimpan hanya dapat dilihat dan tidak dapat direvisi.

Ketentuan bahwa kuesioner dibuat untuk pemesanan milik Pendonor pada setiap kesempatan donor, hanya pertanyaan aktif yang ditampilkan, jawaban disimpan pada `jawaban_kuesioner`, satu pemesanan maksimal memiliki satu kuesioner, dan satu pertanyaan maksimal memiliki satu jawaban dalam satu kuesioner merupakan aturan yang sudah bersumber dari dokumen awal dan schema. Demikian pula, kuesioner bukan transaksi review medis tersendiri, jawabannya kemudian dapat dilihat Petugas sebagai informasi untuk seleksi, dan pengisian pradonasi yang diperlukan mendahului pembuatan kode check-in. Ketentuan tersebut bukan keputusan baru Phase 7E.

#### Keputusan Proyek Phase 7E

Rincian berikut merupakan keputusan proyek Phase 7E untuk perilaku operasional yang sebelumnya belum ditentukan secara tepat:

- Pendonor hanya dapat membuat dan melihat kuesioner yang terkait dengan `pemesanan_donor` miliknya sendiri. Kepemilikan berasal dari Pendonor yang sedang terautentikasi; identifier Pendonor dari client tidak dapat memberi akses ke pemesanan atau kuesioner Pendonor lain.
- Kuesioner baru hanya dapat dikirim untuk pemesanan milik Pendonor terautentikasi yang berstatus `TERJADWAL`, memiliki tanggal jadwal yang belum lewat menurut WIB (`Asia/Jakarta`), dan tidak terkait dengan jadwal berstatus administratif `DIBATALKAN`. Untuk jadwal hari ini, waktu sekarang harus `<= jam_selesai`. Perubahan jadwal menjadi `DITUTUP` tidak dengan sendirinya membatalkan hak mengisi kuesioner untuk pemesanan yang sudah valid.
- Untuk prototype ini, pengisian kuesioner bersifat satu kali kirim. Setelah berhasil dikirim, Pendonor dapat melihat kuesioner dan jawaban yang tersimpan, tetapi tidak dapat mengubah atau mengganti jawabannya. Prototype tidak menyediakan draft atau riwayat revisi jawaban.
- Form menampilkan seluruh pertanyaan dengan `status_aktif = true`, diurutkan berdasarkan `urutan` lalu `id_pertanyaan` sebagai pembeda deterministik. `kategori` hanya boleh digunakan untuk tampilan atau pengelompokan dan tidak mengubah kewajiban menjawab.
- Setiap pertanyaan aktif wajib memiliki tepat satu jawaban saat pengiriman berhasil. Jawaban `YA_TIDAK` disimpan secara kanonis sebagai tepat `YA` atau `TIDAK`, sedangkan jawaban `TEKS` wajib tidak kosong setelah whitespace awal dan akhir dihapus. Tidak ada jenis jawaban tambahan.
- Server menentukan sendiri himpunan pertanyaan aktif yang berwenang pada saat pengiriman. Key jawaban yang dikirim harus tepat sama dengan himpunan pertanyaan aktif tersebut. Jika himpunan pertanyaan berubah sejak form dimuat, pengiriman ditolak secara terkendali dan Pendonor diminta memuat ulang form; jawaban tak terduga atau jawaban yang hilang tidak boleh diabaikan secara diam-diam.
- Jika tidak ada pertanyaan aktif, kuesioner dinyatakan tidak tersedia bagi Pendonor dan sistem tidak membuat `kuesioner_pradonasi` kosong.
- Pengiriman yang berhasil menyimpan secara atomik satu `kuesioner_pradonasi`, tepat satu `jawaban_kuesioner` untuk setiap pertanyaan aktif, dan satu `kode_checkin` unik pada pemesanan. Kegagalan salah satu langkah membatalkan semuanya. `waktu_pengisian` menyatakan waktu keberhasilan pengiriman menurut konvensi timestamp aplikasi. Setelah berhasil, Pendonor diarahkan ke halaman kode check-in dan dapat melihat kode yang sama kemudian.
- Kuesioner dan jawabannya tetap disimpan sebagai riwayat apabila status pemesanan kemudian berubah atau pemesanan dibatalkan. Pemesanan baru dengan `id_pemesanan` baru merupakan kesempatan donor baru dan mempunyai kuesionernya sendiri.

[SUPERSEDED] Batas Phase 7E lama yang tidak menghasilkan `kode_checkin` diganti oleh transaksi gabungan di atas. Pembuatan kode tidak mengisi `waktu_checkin` atau mengubah `status_pemesanan`. Check-in Petugas, seleksi, dan penyumbangan tetap aksi berikutnya. Tidak ada draft, versioning, snapshot teks pertanyaan, atau perubahan schema; riwayat jawaban tetap mereferensikan row pertanyaan existing.

### Kode Check-in

Pendonor dapat:

- melihat kode check-in unik yang berkaitan dengan pemesanan;
- menunjukkan kode tersebut kepada Petugas ketika datang ke UDD.

Kode check-in bukan QR code atau barcode.

Ketentuan bahwa kode check-in bersifat unik, berupa teks biasa, terkait dengan `pemesanan_donor`, dibuat setelah proses pradonasi yang diperlukan termasuk kuesioner selesai, ditunjukkan Pendonor kepada Petugas, dan kemudian digunakan Petugas untuk menemukan kunjungan terkait merupakan aturan yang sudah bersumber. Ketentuan tersebut bukan keputusan baru Phase 7F.

Keputusan lifecycle Phase 7D juga tetap berlaku: proses check-in Petugas yang berhasil pada phase berikutnya melakukan transisi `TERJADWAL` menjadi `CHECK_IN` dan mengisi `waktu_checkin`. Pembuatan atau penampilan kode pada Phase 7F bukan proses check-in tersebut.

#### Keputusan Kode Check-in Setelah Evaluasi

Pendonor hanya melihat kode milik pemesanannya sendiri. Kode yang sudah diterbitkan tetap sama dan dapat dilihat lagi setelah tanggal jadwal berlalu atau status pemesanan berubah. Format kode `UDD-` diikuti tepat 12 karakter heksadesimal uppercase acak, bukan turunan PK; tabrakan ditangani dengan kandidat baru dan UNIQUE existing tetap berlaku.

[SUPERSEDED] Keputusan Phase 7F lama yang mewajibkan POST generate terpisah diganti oleh pembuatan kode atomik ketika kuesioner berhasil dikirim. Halaman kode hanya menampilkan kode yang tersimpan. Tidak ada regenerate/rotate. Submit kuesioner untuk jadwal hari ini setelah `jam_selesai` tidak boleh membuat kode baru, tetapi kode historical tetap dapat dilihat.

Pembuatan atau penampilan kode tidak mengisi `waktu_checkin` dan tidak mengubah status dari `TERJADWAL` ke `CHECK_IN`. Itu hanya terjadi pada check-in Petugas yang valid. Tidak ada QR/barcode, scanner, field kedaluwarsa kode, tabel token, atau perubahan schema.

### Riwayat Donor

Pendonor dapat melihat riwayat penyumbangannya sendiri.

Riwayat donor tidak dapat diubah oleh Pendonor.

Riwayat donor bersumber dari transaksi `penyumbangan` yang dicatat melalui proses operasional oleh Petugas. Transaksi tersebut dapat mempunyai `hasil_penyumbangan = BERHASIL` atau `hasil_penyumbangan = GAGAL`; penyumbangan gagal dapat tetap tercatat, tetapi tidak diperlakukan sebagai donor berhasil dalam perhitungan interval atau frekuensi donor ulang. Pendonor tidak membuat atau mengubah transaksi penyumbangan.

Ketentuan bahwa Pendonor hanya dapat mengakses datanya sendiri, dapat melihat tetapi tidak mengubah riwayat penyumbangan, riwayat berasal dari transaksi `penyumbangan`, penyumbangan dapat berakhir `BERHASIL` atau `GAGAL`, dan hanya penyumbangan berhasil yang digunakan untuk perhitungan donor ulang merupakan aturan yang sudah bersumber. Informasi Donor Berikutnya tetap merupakan fitur Pendonor yang terpisah.

#### Keputusan Proyek Phase 7G

Ketentuan berikut memformalkan rincian operasional halaman Riwayat Donor yang sebelumnya belum ditentukan secara tepat.

- Riwayat milik Pendonor terautentikasi hanya memuat row `penyumbangan` yang kepemilikannya dapat ditelusuri melalui `penyumbangan.id_seleksi` -> `seleksi_donor.id_seleksi` -> `seleksi_donor.id_pemesanan` -> `pemesanan_donor.id_pemesanan` -> `pemesanan_donor.id_pendonor` -> `pendonor.id_pendonor` milik Pendonor terautentikasi. Identifier Pendonor yang dikirim client tidak boleh menentukan kepemilikan.
- Satu row Riwayat Donor hanya ada apabila row `penyumbangan` yang nyata memang tersimpan. `pemesanan_donor` tanpa penyumbangan, status `CHECK_IN` tanpa penyumbangan, `seleksi_donor` tanpa penyumbangan, keputusan `LAYAK`, `DITUNDA`, atau `DITOLAK`, pemesanan dibatalkan, dan ketidakhadiran tidak boleh disintesis menjadi row riwayat.
- Halaman riwayat umum menampilkan seluruh transaksi penyumbangan milik Pendonor, termasuk hasil `BERHASIL` dan `GAGAL`. Penampilan transaksi gagal ini merupakan keputusan proyek Phase 7G; sumber awal hanya menetapkan bahwa transaksi gagal dapat tetap tercatat dan tidak dihitung sebagai donor berhasil untuk aturan donor ulang.
- Riwayat bersifat hanya-baca. Phase 7G tidak memberi Pendonor aksi untuk membuat, mengubah, atau menghapus penyumbangan; mengubah hasil, volume, waktu pengambilan, atau alasan gagal; maupun mengubah seleksi atau status pemesanan.
- Setiap row minimal menampilkan `waktu_pengambilan`, `volume_ml`, `hasil_penyumbangan`, dan `alasan_gagal` ketika berlaku. `volume_ml` yang `NULL` ditampilkan secara netral, misalnya `-`; `alasan_gagal` yang `NULL` tidak memerlukan isi penjelasan.
- Tampilan tidak membuka pengukuran medis rinci dari seleksi, kredensial Petugas, atau data internal lain yang tidak berkaitan hanya karena data tersebut dapat dijangkau melalui relasi.
- Riwayat diurutkan secara deterministik berdasarkan `waktu_pengambilan` menurun, kemudian `id_penyumbangan` menurun sebagai tie-breaker, sehingga transaksi terbaru tampil lebih dahulu.
- Apabila tidak ada row `penyumbangan` milik Pendonor, halaman menampilkan pesan empty state yang terkendali dan tidak membuat riwayat palsu.
- Akses riwayat menggunakan `GET` dan bersifat hanya-baca: tidak memperbarui row basis data, mengubah status pemesanan, membuat seleksi, penyumbangan, atau unit komponen, menandai proses selesai, maupun mengubah data pemberitahuan.
- Phase 7G tidak menambahkan tabel, kolom, snapshot riwayat, cache riwayat, total donor tersimpan, tanggal donor terakhir tersimpan, tanggal donor berikutnya tersimpan, maupun requirement UNIQUE, foreign key, atau index baru. Relasi transaksi yang sudah ada tetap digunakan.

Phase 7G tidak mengimplementasikan perkiraan tanggal donor berikutnya, ringkasan kelayakan donor ulang saat ini, hitungan penyumbangan berhasil tahunan, interval countdown, atau keputusan dapat donor kembali. Phase ini juga tidak menambahkan ekspor PDF/Excel, grafik atau statistik, sertifikat, badge atau reward, kerangka pencarian/filter, editing, penghapusan, arsitektur pagination, riwayat unit komponen, riwayat medis seleksi yang terperinci, fitur Petugas, atau pemberitahuan. Frontend tetap minimal. Perhitungan Informasi Donor Berikutnya tetap berada pada Phase 7H dan tidak digabungkan ke Phase 7G.

### Informasi Donor Berikutnya

Pendonor dapat melihat perkiraan waktu ketika dirinya telah memenuhi interval dan frekuensi untuk mencoba melakukan donor kembali berdasarkan riwayat penyumbangan.

Informasi ini bukan keputusan kelayakan medis akhir.

#### Keputusan Proyek Phase 7H

Rincian berikut mengunci perilaku Informasi Donor Berikutnya tanpa mengubah aturan donor ulang yang sudah digunakan pada Phase 7D:

- fitur hanya menggunakan data milik Pendonor yang sedang terautentikasi;
- sumber perhitungan adalah penyumbangan dengan `hasil_penyumbangan = BERHASIL` milik Pendonor tersebut;
- penyumbangan `GAGAL` tidak digunakan untuk interval maupun frekuensi donor ulang;
- tanggal acuan informasi adalah tanggal hari ini menurut WIB (`Asia/Jakarta`); tanggal acuan ini khusus untuk informasi kondisi saat ini dan tidak mengubah Phase 7D yang mengevaluasi pemesanan terhadap tanggal jadwal terpilih;
- hanya penyumbangan berhasil dengan tanggal pengambilan sampai dengan tanggal acuan yang diperlakukan sebagai riwayat pada perhitungan saat ini;
- jika terdapat riwayat berhasil, batas interval dihitung dari tanggal penyumbangan berhasil paling akhir ditambah 2 bulan kalender dengan perilaku tanpa overflow yang sama seperti Phase 7D;
- frekuensi tahun berjalan dihitung dari penyumbangan `BERHASIL` dalam tahun kalender tanggal acuan sampai dengan tanggal acuan;
- batas frekuensi tetap 6 kali per tahun untuk `LAKI_LAKI` dan 4 kali per tahun untuk `PEREMPUAN`;
- apabila batas frekuensi tahun berjalan sudah tercapai, batas dari sisi frekuensi baru terbuka pada 1 Januari tahun kalender berikutnya;
- perkiraan tanggal donor berikutnya adalah tanggal paling awal yang tidak lebih awal dari tanggal acuan, memenuhi interval 2 bulan, dan berada pada periode ketika batas frekuensi tahunan belum terlampaui;
- secara operasional, tanggal tersebut merupakan nilai maksimum dari tanggal acuan, tanggal hasil interval 2 bulan bila ada, dan 1 Januari tahun berikutnya bila batas frekuensi tahun berjalan sudah tercapai;
- Pendonor tanpa riwayat penyumbangan `BERHASIL` tidak dikenai pembatasan donor ulang untuk kesempatan pertama dan ditampilkan sebagai dapat mencoba donor pertama sekarang berdasarkan riwayat;
- keputusan seleksi DITUNDA atau DITOLAK dan penyumbangan `GAGAL` tidak menghasilkan tanggal penundaan baru pada fitur ini karena prototype tidak memiliki field `ditunda_sampai`;
- apabila seluruh aturan riwayat sudah terpenuhi pada tanggal acuan, UI menyatakan bahwa Pendonor sudah dapat mencoba donor kembali sekarang;
- apabila belum terpenuhi, UI menampilkan perkiraan tanggal paling awal berdasarkan aturan interval/frekuensi di atas;
- hasil selalu disertai penjelasan bahwa informasi ini bukan keputusan kelayakan medis akhir dan Pendonor tetap harus menjalani proses pradonasi serta seleksi Petugas;
- fitur bersifat read-only dan tidak mengubah riwayat penyumbangan, pemesanan, seleksi, maupun data lain;
- tanggal donor terakhir, jumlah donor, status donor ulang, dan tanggal donor berikutnya tetap merupakan data turunan dan tidak disimpan sebagai field baru.

Dashboard Pendonor menampilkan ringkasan hasil perhitungan donor berikutnya dan menyediakan navigasi menuju informasi yang lebih rinci. Ringkasan dan halaman rinci harus menggunakan aturan perhitungan yang sama.

Phase 7H tidak menambahkan keputusan medis, countdown wajib, field penundaan, tabel baru, kolom baru, atau perubahan schema.

### Pemberitahuan

Pendonor dapat:

- melihat pemberitahuan yang ditujukan kepadanya;
- membaca isi pemberitahuan;
- menandai pemberitahuan sebagai sudah dibaca.

Pemberitahuan hanya berada di dalam aplikasi.

#### Keputusan Proyek Phase 7I

Rincian berikut mengunci perilaku sisi Pendonor untuk fitur Pemberitahuan:

- Pendonor hanya dapat melihat dan menandai pemberitahuan yang ditujukan kepada dirinya sendiri. Kepemilikan berasal dari Pendonor yang terhubung dengan akun yang sedang terautentikasi; identifier Pendonor dari client tidak menentukan kepemilikan.
- Daftar pemberitahuan hanya memuat row `pemberitahuan` milik Pendonor terautentikasi.
- Daftar diurutkan secara deterministik berdasarkan `waktu_dibuat DESC`, kemudian `id_pemberitahuan DESC` sebagai tie-breaker.
- Pendonor dapat membuka halaman detail untuk membaca isi lengkap pemberitahuan miliknya.
- Akses daftar dan detail menggunakan `GET` dan bersifat hanya-baca. Membuka halaman tidak otomatis mengubah `waktu_dibaca`.
- Status tampilan `Belum dibaca` diturunkan dari kondisi `waktu_dibaca IS NULL`, sedangkan `Sudah dibaca` diturunkan dari `waktu_dibaca IS NOT NULL`. Tidak ada field status pemberitahuan tambahan.
- Aksi `Tandai Sudah Dibaca` dilakukan secara eksplisit melalui request mutasi non-GET, yaitu `PATCH`.
- Pada penandaan pertama yang berhasil, `waktu_dibaca` diisi dengan waktu aksi menurut konvensi timestamp aplikasi.
- Penandaan ulang bersifat idempotent. Jika `waktu_dibaca` sudah terisi, request berikutnya mempertahankan timestamp yang sudah ada, tidak membuat row baru, dan tidak menghasilkan error hanya karena pemberitahuan sudah dibaca.
- Request serentak untuk menandai pemberitahuan yang sama harus menghasilkan satu state akhir yang konsisten. Implementasi boleh menggunakan transaction dan row locking sederhana agar timestamp pertama yang berhasil tidak diganti oleh request paralel berikutnya.
- Pemberitahuan milik Pendonor lain tidak boleh dapat dibaca atau diubah melalui manipulasi URL, route parameter, query string, atau request body. Resource harus ditolak secara terkendali melalui ownership server-side.
- Daftar minimal menampilkan waktu dibuat, Petugas pengirim, isi atau ringkasan pesan, dan status baca. Halaman detail menampilkan isi pesan lengkap serta informasi pengirim dan waktu yang relevan.
- Pendonor tidak dapat membuat, mengirim, mengedit, atau menghapus pemberitahuan.
- Pembuatan dan pengiriman pemberitahuan oleh Petugas tetap berada pada Phase 8. Phase 7I hanya mengimplementasikan sisi penerima Pendonor.
- Dashboard Pendonor menampilkan jumlah pemberitahuan yang belum dibaca, maksimal 3 pemberitahuan terbaru milik Pendonor, dan link nyata menuju daftar seluruh pemberitahuan.
- Tiga pemberitahuan terbaru pada dashboard menggunakan urutan yang sama dengan halaman daftar.
- Jika tidak ada pemberitahuan, daftar dan ringkasan dashboard menampilkan empty state yang terkendali.
- Phase 7I tidak menambahkan fitur tandai semua sudah dibaca, tandai belum dibaca, filter, search, arsitektur pagination, delete, edit, email, SMS, WhatsApp, WebSocket, realtime push, Laravel Notification framework, tabel baru, kolom baru, atau perubahan schema.
- Semua tombol dan link yang ditampilkan pada fitur Phase 7I harus mempunyai route dan aksi yang benar-benar berfungsi.

## Batasan Akses Pendonor

Pendonor tidak boleh:

- menentukan hasil seleksi `LAYAK`, `DITUNDA`, atau `DITOLAK`;
- mencatat atau mengubah hasil pemeriksaan seleksi;
- mencatat atau mengubah penyumbangan;
- membuat atau mengubah unit komponen darah;
- melakukan pelulusan unit;
- mencatat distribusi unit;
- mengubah persediaan;
- mengubah ambang persediaan;
- mengelola jadwal pelayanan secara administratif;
- mengelola pertanyaan kuesioner;
- mengelola akun Petugas;
- mengelola hak akses pengguna;
- mengirim pemberitahuan kepada Pendonor lain.

---

# 3. PETUGAS

## Peran

Petugas UDD merupakan pengguna operasional utama.

Petugas menangani proses pelayanan donor setelah Pendonor datang ke UDD serta mengelola unit komponen darah dan pemantauan persediaan.

## Menu / Fitur

Navigasi Petugas pada prototype akhir menggunakan susunan ringkas berikut:

- **Dashboard** tersedia langsung.
- Disclosure **Operasional** memuat Check-in, Seleksi Donor, Penyumbangan, Unit Komponen, Pelulusan, dan Distribusi.
- Disclosure **Monitoring** memuat Jadwal Pelayanan, Riwayat Pelayanan, Persediaan, dan Pemanggilan Pendonor.

Kuesioner tetap kontekstual pada workflow Check-in/Seleksi dan bukan item navigasi utama tersendiri. Persediaan Rendah berada dalam konteks Persediaan, dengan akses nyata `Lihat Persediaan Rendah` dari Dashboard. Pemberitahuan tetap kontekstual pada Pemanggilan Pendonor dan bukan item navigasi utama Petugas tersendiri.

Penanda aktif menunjukkan grup dan item anak yang relevan, termasuk Check-in untuk subflow Kuesioner, Persediaan untuk Persediaan Rendah, serta Pemanggilan Pendonor untuk Pemberitahuan. Grup aktif tetap dapat dikenali saat disclosure tertutup dan tidak dibuka permanen hanya karena aktif. Logout tetap merupakan aksi eksplisit pengguna terautentikasi melalui tombol `Keluar` dengan `POST`.

[IMPLEMENTED STATE] Disclosure ringkas menggunakan Blade/HTML/CSS native tanpa tambahan JavaScript; pengelompokan ini hanya mengubah presentasi navigasi.

[SUPERSEDED] Navigasi lama yang hanya menempatkan Unit Komponen sebagai subflow penyumbangan diganti oleh work queue Unit Komponen. Semua item yang terlihat harus menuju halaman/aksi yang benar-benar berfungsi. [IMPLEMENTED STATE] Work queue dan navigasi Phase 12 ini sudah tersedia pada implementasi saat ini.

Semua akun dengan role tunggal `PETUGAS` dapat melanjutkan workflow UDD yang valid, termasuk pekerjaan yang dimulai Petugas lain. Tidak ada subrole dokter/lab/check-in/pelulus. Work queue mendahulukan pekerjaan yang paling lama menunggu, dengan urutan deterministik berikut:

- Seleksi: booking `CHECK_IN` dengan `waktu_checkin` terisi, kuesioner beserta jawaban tersedia, dan belum ada seleksi; `waktu_checkin ASC`, lalu `id_pemesanan ASC`.
- Penyumbangan: seleksi `LAYAK` pada booking `CHECK_IN` tanpa penyumbangan; `waktu_seleksi ASC`, lalu `id_seleksi ASC`.
- Unit Komponen: sumber penyumbangan `BERHASIL`, `waktu_pengambilan ASC`, lalu `id_penyumbangan ASC`. Satu sumber dapat menghasilkan beberapa unit tanpa status sintetis "selesai membuat komponen".
- Pelulusan: unit `MENUNGGU_PELULUSAN`, `id_unit ASC`.

PK pada urutan tersebut hanya menjadi tie-breaker atau penentu urutan deterministik; tidak ada timestamp atau schema baru.

Schema tidak memiliki `id_petugas_checkin`. Aplikasi tidak dapat mengaudit siapa pelaksana check-in dari schema ini; jangan mengklaim demikian atau menambah field.

### Jadwal Pelayanan

Petugas mempunyai halaman khusus untuk melihat seluruh jadwal pelayanan yang dikelola Admin.

- Halaman Jadwal Petugas bersifat read-only dan hanya menggunakan akses `GET`.
- Daftar menampilkan data jadwal sebagaimana tersimpan, termasuk tanggal, jam mulai, jam selesai, kapasitas, dan status administratif.
- Petugas tidak dapat membuat, mengedit, menghapus, atau mengubah status jadwal.
- Admin tetap menjadi pemilik CRUD Jadwal Pelayanan.
- Halaman tidak menambahkan filter bisnis baru berdasarkan tanggal, waktu, atau status jadwal.

Pada daftar Jadwal Admin/Petugas, `DIBUKA`, `DITUTUP`, dan `DIBATALKAN` ditampilkan sebagai **Status Administratif** yang tersimpan. UI dapat menampilkan kondisi turunan **Waktu layanan selesai** secara terpisah ketika waktu WIB sekarang sudah melewati gabungan `tanggal` dan `jam_selesai` jadwal. Kondisi ini bukan status/enum baru dan tidak memutasi `jadwal_pelayanan`; batas inklusif `jam_selesai` tetap berlaku.

### Dashboard

Menampilkan ringkasan operasional seperti:

- kegiatan donor;
- jumlah Pendonor yang sedang diproses;
- kondisi persediaan darah;
- informasi persediaan yang berada pada atau di bawah ambang batas.

Presentasi dashboard membedakan **Kegiatan Hari Ini**, yaitu hitungan `TERJADWAL`, `CHECK_IN`, `SELESAI`, dan `TIDAK_HADIR` pada jadwal hari ini, dari **Ringkasan Saat Ini**, yaitu ringkasan state seperti **Pendonor Sedang Diproses** dan **Unit Persediaan Tersedia**. Pengelompokan ini hanya presentasi dan tidak mengubah definisi query/agregat di bawah.

#### Keputusan Proyek Phase 8A - Dashboard Petugas

Dashboard Petugas merupakan ringkasan operasional hanya-baca untuk satu UDD.

Ketentuan Phase 8A dikunci sebagai berikut:

- route dashboard tetap `GET /petugas` dengan nama `petugas.home` dan wajib dilindungi autentikasi, status akun aktif, serta role `PETUGAS`;
- akun Petugas yang sedang terautentikasi tetap harus mempunyai profil `petugas` yang valid, tetapi data ringkasan operasional mencakup satu UDD secara keseluruhan dan bukan hanya transaksi yang dicatat oleh Petugas tersebut;
- tanggal acuan yang digunakan untuk ringkasan berbasis hari adalah tanggal hari ini menurut WIB (`Asia/Jakarta`);
- bagian kegiatan donor hari ini dihitung dari `pemesanan_donor` yang terkait dengan `jadwal_pelayanan.tanggal` pada tanggal acuan;
- kegiatan donor hari ini menampilkan jumlah pemesanan untuk masing-masing status `TERJADWAL`, `CHECK_IN`, `SELESAI`, dan `TIDAK_HADIR`;
- pemesanan `DIBATALKAN` tidak dihitung dalam ringkasan kegiatan donor hari ini;
- definisi kegiatan donor hari ini hanya merupakan ringkasan dashboard dan tidak mengubah lifecycle atau arti `status_pemesanan`;
- jumlah Pendonor yang sedang diproses adalah jumlah Pendonor berbeda yang mempunyai `pemesanan_donor.status_pemesanan = CHECK_IN`;
- hitungan Pendonor yang sedang diproses tidak dibatasi oleh tanggal jadwal. Row yang masih berstatus `CHECK_IN` tetap terlihat sebagai state workflow sampai proses operasional yang berwenang mengubah status tersebut;
- selain jumlah, dashboard menampilkan daftar Pendonor yang sedang diproses dari row `CHECK_IN` tanpa filter tanggal;
- satu Pendonor ditampilkan satu kali. Jika satu Pendonor mempunyai lebih dari satu row `CHECK_IN`, daftar menggunakan row terbaru berdasarkan `waktu_checkin` menurun, kemudian `id_pemesanan` menurun;
- setiap row menyediakan link `Lanjutkan` menuju workflow existing. Link tersebut hanya navigasi dan tidak melakukan mutation;
- Dashboard Petugas tidak memperbaiki, menutup, atau mengubah status workflow secara otomatis;
- kondisi persediaan menggunakan jumlah unit yang memiliki `status_unit = TERSEDIA` dan `tanggal_kedaluwarsa` sama dengan atau setelah tanggal acuan;
- jumlah persediaan selalu dihitung saat diperlukan dan tidak disimpan sebagai field atau angka stok manual;
- ringkasan persediaan minimal menampilkan total unit yang saat ini tersedia;
- kondisi persediaan rendah dievaluasi untuk setiap kombinasi yang mempunyai konfigurasi `ambang_persediaan`;
- jumlah persediaan untuk ambang dihitung berdasarkan kombinasi `id_jenis_komponen` dan `id_golongan_darah`;
- kombinasi berada pada kondisi rendah apabila `jumlah_persediaan <= jumlah_minimum`;
- kombinasi dengan stok `0` tetap dievaluasi terhadap ambang dan dapat menjadi kondisi persediaan rendah;
- kombinasi yang tidak mempunyai row `ambang_persediaan` tidak diberi ambang default dan tidak diklasifikasikan sebagai low-stock secara otomatis;
- dashboard menampilkan jumlah kombinasi yang berada pada kondisi rendah serta seluruh kombinasi low-stock dengan informasi minimal jenis komponen, golongan darah ABO/Rhesus, jumlah persediaan, dan jumlah minimum;
- dashboard tidak membatasi daftar low-stock menggunakan jumlah arbitrer seperti top 3;
- apabila belum ada konfigurasi ambang, daftar low-stock menampilkan empty state yang terkendali tanpa menghalangi perhitungan total unit tersedia;
- Phase 8A tidak menyediakan aksi check-in, seleksi, penyumbangan, pembuatan unit, pelulusan, distribusi, pemanggilan Pendonor, atau pembuatan pemberitahuan;
- dashboard hanya boleh menampilkan navigasi ke route yang benar-benar sudah tersedia. Menu atau tombol untuk subphase Phase 8 yang belum diimplementasikan tidak boleh menjadi placeholder atau dead link;
- akses dashboard menggunakan `GET` dan tidak membuat, memperbarui, atau menghapus row bisnis;
- Phase 8A tidak menambahkan chart, grafik, realtime update, AJAX, SPA, cache stok, tabel ringkasan, service architecture, tabel baru, field baru, enum baru, index baru, atau perubahan schema.

### Check-in Pendonor

Petugas dapat:

- memasukkan kode check-in;
- membuka pemesanan yang sesuai;
- melihat data Pendonor yang diperlukan;
- melihat jadwal;
- melihat kuesioner yang terkait;
- mencatat waktu check-in;
- memperbarui status pemesanan sesuai proses.

#### Keputusan Proyek Phase 8B - Check-in Petugas

Phase 8B mengimplementasikan check-in operasional Petugas tanpa menambahkan tabel atau field baru.

Ketentuan Phase 8B dikunci sebagai berikut:

- hanya akun aktif dengan peran `PETUGAS` dan profil `petugas` yang valid yang dapat menggunakan fungsi check-in;
- fungsi check-in berlaku untuk kunjungan pada satu UDD secara keseluruhan dan tidak dibatasi oleh kepemilikan transaksi terhadap Petugas tertentu;
- halaman utama menggunakan `GET /petugas/check-in`;
- pencarian kode pada halaman tersebut bersifat hanya-baca dan tidak mengubah row bisnis;
- Petugas memasukkan satu `kode_checkin`; input dihapus whitespace awal/akhirnya dan dinormalisasi menjadi huruf besar sebelum validasi dan pencarian;
- format kode yang diterima tetap format Phase 7F, yaitu `UDD-` diikuti tepat 12 karakter heksadesimal;
- kode yang valid digunakan untuk menemukan satu `pemesanan_donor` berdasarkan UNIQUE `kode_checkin`;
- hasil lookup menampilkan informasi kunjungan minimal berupa Pendonor, jadwal, pemesanan, status pemesanan, dan keberadaan kuesioner pradonasi;
- Phase 8B belum menampilkan atau mengubah jawaban rinci kuesioner sebagai proses review; tampilan jawaban Petugas tetap berada pada phase berikutnya;
- lookup kode tidak melakukan check-in otomatis. Check-in baru dilakukan melalui aksi konfirmasi `POST`;
- check-in baru hanya dapat dilakukan untuk pemesanan berstatus tepat `TERJADWAL`;
- pemesanan `SELESAI`, `DIBATALKAN`, atau `TIDAK_HADIR` tidak dapat ditransisikan menjadi `CHECK_IN`;
- pemesanan harus memiliki `kode_checkin` yang sesuai dan satu `kuesioner_pradonasi` yang sudah tersimpan;
- tanggal `jadwal_pelayanan.tanggal` untuk check-in baru harus tepat sama dengan tanggal hari ini menurut WIB (`Asia/Jakarta`);
- pemesanan dengan tanggal jadwal masa depan atau yang sudah lewat tidak dapat menjalani check-in baru;
- `status_jadwal = DIBATALKAN` menolak check-in baru;
- `status_jadwal = DITUTUP` tidak dengan sendirinya menggugurkan pemesanan `TERJADWAL` yang sudah valid dan mempunyai kode check-in;
- khusus jadwal hari ini, check-in baru hanya dapat dilakukan selama waktu WIB sekarang berada di antara `jam_mulai` dan `jam_selesai`; tepat pada `jam_mulai` dan tepat pada `jam_selesai` masih diperbolehkan, sedangkan sebelum `jam_mulai` atau setelah `jam_selesai` check-in baru ditolak;
- batas `jam_mulai` hanya berlaku untuk check-in oleh Petugas; booking dan pengisian kuesioner oleh Pendonor tetap boleh dilakukan sebelum `jam_mulai`;
- cutoff waktu tidak mengubah `status_jadwal` secara otomatis. Status `DIBUKA`, `DITUTUP`, atau `DIBATALKAN` tetap merupakan data administratif sebagaimana tersimpan;
- check-in berhasil hanya mengubah `status_pemesanan` dari `TERJADWAL` menjadi `CHECK_IN` dan mengisi `waktu_checkin` menggunakan konvensi timestamp aplikasi;
- check-in tidak mengubah `kode_checkin`, kuesioner, jadwal, pemesanan lain, profil Pendonor, atau transaksi operasional lain;
- pengiriman ulang untuk kode yang sudah berhasil check-in bersifat idempotent apabila status sudah `CHECK_IN` dan `waktu_checkin` sudah terisi: timestamp pertama dipertahankan dan tidak ada mutation kedua;
- kombinasi state yang tidak konsisten, misalnya `CHECK_IN` tetapi `waktu_checkin = NULL` atau `TERJADWAL` tetapi `waktu_checkin` sudah terisi, ditolak secara terkendali dan tidak diperbaiki otomatis;
- mutation check-in dilakukan dalam transaksi basis data dengan row `pemesanan_donor` target sebagai titik serialisasi dan dikunci menggunakan row lock sebelum syarat diperiksa ulang;
- apabila dua Petugas mengirim check-in untuk kode yang sama secara bersamaan, hanya request pertama yang melakukan transisi; request berikutnya setelah memperoleh lock melihat state `CHECK_IN` dan diperlakukan sebagai pengiriman ulang idempotent;
- setelah check-in berhasil digunakan pola Post/Redirect/Get sehingga refresh halaman hasil tidak mengulang mutation;
- setelah route Check-in nyata tersedia, Dashboard Petugas boleh menampilkan navigasi nyata menuju `Check-in Pendonor`;
- Phase 8B tidak menampilkan link atau aksi operasional Phase 8C dan seterusnya sebelum route tersebut benar-benar tersedia;
- Phase 8B tidak membuat `seleksi_donor`, `penyumbangan`, unit komponen, pemberitahuan, atau mutation lain di luar check-in;
- Phase 8B tidak menambahkan tabel check-in, tabel log, field Petugas check-in, status baru, migration, custom index, QR code, barcode, scanner, service/repository architecture, AJAX, SPA, atau dependency baru.

Setelah `jam_selesai` lewat, Petugas dapat menandai booking yang masih `TERJADWAL` dan `waktu_checkin IS NULL` sebagai `TIDAK_HADIR` melalui aksi eksplisit. Tidak perlu kuesioner atau kode. Tidak ada cron, delete booking, atau penghapusan kuesioner/jawaban/kode historical. `TIDAK_HADIR` bukan `DIBATALKAN`.

### Kuesioner Pra-Donor

Petugas dapat melihat jawaban kuesioner Pendonor sebagai salah satu informasi dalam proses seleksi.

Petugas tidak mengelola master pertanyaan kuesioner.

#### Keputusan Proyek Phase 8C - Tampilan Kuesioner Petugas

Phase 8C hanya menambahkan tampilan read-only jawaban kuesioner bagi Petugas setelah check-in dan sebelum seleksi.

- Akses hanya untuk akun `PETUGAS` aktif dengan profil `petugas` yang valid dan berlaku untuk satu UDD.
- Route menggunakan `GET /petugas/pemesanan/{pemesanan}/kuesioner` dengan nama `petugas.kuesioner.show`.
- Target ditentukan dari `pemesanan_donor` pada route. `id_petugas`, `id_pendonor`, `id_kuesioner`, dan `kode_checkin` dari client tidak menentukan target.
- Tampilan diperbolehkan untuk `CHECK_IN` atau `SELESAI` apabila `waktu_checkin` sudah terisi.
- `TERJADWAL`, `DIBATALKAN`, dan `TIDAK_HADIR` bukan jalur tampilan operasional Phase 8C.
- Setelah check-in berhasil, tanggal dan status administratif jadwal tidak membatasi tampilan historical kuesioner.
- Kuesioner dan jawaban harus sudah tersimpan. Data yang hilang atau tidak konsisten tidak dibuat atau diperbaiki otomatis.
- Daftar jawaban berasal dari row `jawaban_kuesioner` yang benar-benar tersimpan dan tetap menampilkan jawaban untuk pertanyaan yang kemudian `NONAKTIF`.
- Jawaban diurutkan menurut `pertanyaan_kuesioner.urutan`, kemudian `id_pertanyaan`.
- Nilai `YA_TIDAK` ditampilkan sebagai `YA` atau `TIDAK`; nilai `TEKS` ditampilkan sebagaimana tersimpan. Tidak ada interpretasi atau aturan medis baru.
- Halaman bersifat sepenuhnya read-only: tidak mengubah pemesanan, kuesioner, jawaban, pertanyaan, jadwal, Pendonor, atau transaksi lain dan tidak membuat `seleksi_donor`.
- Karena tidak ada mutation, Phase 8C tidak memakai `DB::transaction()` atau `lockForUpdate()`.
- Halaman Check-in boleh menampilkan link nyata `Lihat Kuesioner` untuk pemesanan yang sudah `CHECK_IN`.
- Tombol atau route `Seleksi Donor` belum ditampilkan sampai Phase 8D benar-benar diimplementasikan.
- Tidak ada tabel review, field review, snapshot/versioning pertanyaan, migration, custom index, service/repository/DTO, AJAX, SPA, atau dependency baru.
### Seleksi Donor

Petugas dapat:

- mencatat berat badan;
- mencatat tekanan sistolik;
- mencatat tekanan diastolik;
- mencatat denyut nadi;
- mencatat suhu tubuh;
- mencatat kadar Hb;
- mencatat hasil pemeriksaan kesehatan;
- menentukan keputusan `LAYAK`, `DITUNDA`, atau `DITOLAK`;
- mencatat alasan keputusan jika diperlukan.

Untuk Pendonor dengan golongan darah belum terkonfirmasi, Petugas wajib memilih satu nilai master `golongan_darah` saat Seleksi. Nilai yang sudah tersimpan read-only pada donor berikutnya.

Kewenangan ini tidak berarti Petugas dapat mengubah profil Pendonor secara bebas.

[IMPLEMENTED STATE] Form dan tampilan hasil Seleksi memperjelas satuan pengukuran: berat badan **kg**, tekanan sistolik/diastolik **mmHg**, denyut nadi **kali/menit**, suhu tubuh **°C**, dan kadar Hb **g/dL**. Label ini tidak menambahkan aturan atau threshold medis.

#### Keputusan Proyek Phase 8D - Seleksi Donor

Rincian berikut mengunci perilaku operasional Seleksi Donor pada Phase 8D.

- Seleksi diakses berdasarkan `pemesanan_donor` sebagai target utama. Target tidak ditentukan oleh `id_petugas`, `id_pendonor`, `id_seleksi`, `kode_checkin`, atau identifier tambahan dari client.
- Route Phase 8D menggunakan `GET /petugas/pemesanan/{pemesanan}/seleksi` bernama `petugas.seleksi.show` dan `POST /petugas/pemesanan/{pemesanan}/seleksi` bernama `petugas.seleksi.store`.
- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid.
- Sistem mencakup satu UDD. Petugas aktif yang valid dapat menangani pemesanan operasional yang memenuhi syarat; pemesanan tidak dimiliki oleh Petugas tertentu.
- Seleksi baru hanya dapat dibuat untuk pemesanan dengan `status_pemesanan = CHECK_IN` dan `waktu_checkin` yang sudah terisi.
- Pemesanan `TERJADWAL`, `SELESAI`, `DIBATALKAN`, atau `TIDAK_HADIR` tidak dapat menghasilkan seleksi baru.
- Pemesanan harus mempunyai `kuesioner_pradonasi` dan minimal satu `jawaban_kuesioner` yang tersimpan. Data yang hilang atau tidak konsisten ditolak secara terkendali dan tidak dibuat atau diperbaiki otomatis.
- Setelah check-in valid terjadi, tanggal, jam, dan status administratif jadwal tidak diperiksa ulang sebagai syarat pembuatan seleksi.
- Satu pemesanan maksimal mempunyai satu `seleksi_donor`. Seleksi bersifat satu kali pencatatan: tidak ada edit, delete, revisi, approval tambahan, atau riwayat perubahan seleksi pada prototype.
- Seleksi yang sudah tersimpan tetap dapat dilihat sebagai riwayat meskipun tanggal jadwal telah lewat atau status pemesanan kemudian berubah.
- `id_petugas` berasal dari profil Petugas yang sedang terautentikasi dan `waktu_seleksi` ditentukan oleh server ketika transaksi berhasil. Nilai tersebut tidak dipercaya dari request client.
- Field pemeriksaan mengikuti schema `seleksi_donor`: `berat_badan`, `tekanan_sistolik`, `tekanan_diastolik`, `denyut_nadi`, `suhu_tubuh`, `kadar_hb`, `hasil_pemeriksaan_kesehatan`, `keputusan_seleksi`, dan `alasan_keputusan`.
- Enam nilai pengukuran utama, `hasil_pemeriksaan_kesehatan`, dan `keputusan_seleksi` wajib pada level aplikasi. `alasan_keputusan` wajib jika `DITUNDA`/`DITOLAK`, boleh kosong/NULL jika `LAYAK`. Nilai pengukuran `<= 0` ditolak; nilai di luar rentang LAYAK dapat dicatat untuk keputusan lain.
- Keputusan hanya `LAYAK`, `DITUNDA`, atau `DITOLAK`.
- `LAYAK` hanya dapat diterima jika usia saat Seleksi >= 17, berat >= 45 kg, sistolik 90-160, diastolik 60-100, selisih sistolik-diastolik > 20 mmHg, nadi 50-100/menit, suhu 36.5-37.5 C, dan Hb 12.5-17 g/dL. Petugas tetap menentukan keputusan; aplikasi tidak otomatis memilih `DITUNDA` atau `DITOLAK`. Tidak ada batas maksimum usia 60/65, field keteraturan nadi, medical score, atau risk engine.
- [SUPERSEDED] Keputusan Phase 8D lama yang tidak memiliki threshold medis diganti oleh gate objektif `LAYAK` di atas.
- [REVISI B2] Jawaban kuesioner tidak menghasilkan skor risiko atau keputusan medis otomatis. Jawaban yang cocok dengan konfigurasi pemicu (atau pertanyaan yang belum dikonfigurasi) hanya **menahan penerbitan kode check-in** sampai Petugas peninjau berwenang (`petugas.boleh_meninjau_kuesioner`) memutuskan Lanjutkan, Tunda, Tolak, atau Tutup karena waktu pelayanan berakhir, lengkap dengan alasan. Status `TIDAK_PERLU` berarti tanpa penahanan awal, bukan bebas pengkajian: seluruh jawaban tetap dikaji pada seleksi. Rincian aturan ada di `04_BUSINESS_RULES.md` bagian 28A.
- Jika `pendonor.id_golongan_darah` masih `NULL`, Petugas wajib mengonfirmasi dan menyimpan satu pilihan master `golongan_darah` bersama seleksi. [SUPERSEDED] Pilihan opsional Phase 8D lama tidak berlaku.
- Jika Pendonor sudah memiliki `id_golongan_darah`, tampilkan read-only dan tolak hostile request yang mencoba menggantinya; Petugas tidak memilih ulang.
- Pembuatan seleksi dilakukan secara atomik dengan row `pemesanan_donor` sebagai titik serialisasi. Setelah row dikunci, aplikasi memeriksa ulang state check-in, prasyarat kuesioner, dan keberadaan seleksi sebelum menyimpan.
- Permintaan ganda atau serentak untuk pemesanan yang sama tidak boleh menghasilkan seleksi kedua atau menimpa seleksi pertama. Constraint UNIQUE `seleksi_donor.id_pemesanan` yang sudah ada tetap menjadi lapisan integritas terakhir.
- Jika keputusan `LAYAK`, `status_pemesanan` tetap `CHECK_IN` agar proses dapat dilanjutkan ke Penyumbangan pada Phase 8E.
- Jika keputusan `DITUNDA` atau `DITOLAK`, seleksi dan transisi `status_pemesanan` dari `CHECK_IN` menjadi `SELESAI` disimpan dalam transaksi yang sama karena proses donor pada kesempatan tersebut tidak dilanjutkan.
- Halaman Kuesioner Petugas boleh menyediakan aksi nyata menuju Seleksi Donor setelah Phase 8D tersedia. Untuk pemesanan yang belum mempunyai seleksi dan masih memenuhi syarat, aksi dapat berupa `Seleksi Donor`; seleksi yang sudah ada dapat dibuka sebagai tampilan read-only.
- Phase 8D belum menyediakan aksi Penyumbangan. Aksi tersebut baru boleh muncul setelah Phase 8E benar-benar diimplementasikan.
- Phase 8D tidak membuat `penyumbangan`, unit komponen darah, pelulusan, distribusi, pemberitahuan, tabel baru, kolom baru, index baru, atau perubahan schema.

### Penyumbangan

Petugas dapat mencatat penyumbangan untuk seleksi yang `LAYAK`.

Data yang dicatat mencakup:

- waktu pengambilan;
- volume darah;
- hasil `BERHASIL` atau `GAGAL`;
- alasan gagal jika diperlukan.

#### Keputusan Proyek Phase 8E - Penyumbangan

Rincian berikut mengunci perilaku operasional Penyumbangan pada Phase 8E.

- Target utama Phase 8E adalah `seleksi_donor`. Route menggunakan `GET /petugas/seleksi/{seleksi}/penyumbangan` bernama `petugas.penyumbangan.show` dan `POST /petugas/seleksi/{seleksi}/penyumbangan` bernama `petugas.penyumbangan.store`.
- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid.
- `id_petugas_pencatat` berasal dari Petugas terautentikasi. Identifier Petugas, pemesanan, Pendonor, penyumbangan, atau workflow lain dari client tidak boleh mengganti target route maupun Petugas pencatat.
- Penyumbangan baru hanya dapat dibuat dari seleksi dengan `keputusan_seleksi = LAYAK`.
- Pemesanan terkait harus masih `status_pemesanan = CHECK_IN` dan mempunyai `waktu_checkin`.
- Seleksi `DITUNDA` atau `DITOLAK` tidak dapat menghasilkan penyumbangan.
- Setelah workflow mencapai seleksi `LAYAK`, tanggal jadwal, jam pelayanan, dan `status_jadwal` tidak diperiksa ulang sebagai filter pencatatan penyumbangan.
- Satu `seleksi_donor` maksimal mempunyai satu `penyumbangan`. Prototype tidak menyediakan edit, delete, revisi, atau penggantian transaksi penyumbangan.
- Penyumbangan existing tetap dapat dilihat secara read-only setelah pemesanan menjadi `SELESAI`, tanggal jadwal berlalu, atau status administratif jadwal berubah.
- `waktu_pengambilan` merupakan data operasional yang dicatat Petugas melalui form. Phase 8E tidak otomatis menggantinya dengan waktu request server.
- `hasil_penyumbangan` hanya `BERHASIL` atau `GAGAL`.
- Untuk `BERHASIL`, `volume_ml` wajib dan hanya menggunakan Whole Blood `350` atau `450` mL.
- Untuk `GAGAL`, `volume_ml` boleh `NULL`; jika dicatat, nilainya tetap hanya `350` atau `450` mL.
- Volume `350` mL memerlukan `seleksi_donor.berat_badan >= 45` kg dan volume `450` mL memerlukan `seleksi_donor.berat_badan >= 55` kg.
- Berat badan authoritative berasal dari seleksi yang sudah tersimpan, bukan dari request Penyumbangan.
- `alasan_gagal` tetap nullable sesuai schema dan tidak diwajibkan oleh Phase 8E.
- Pembuatan penyumbangan menggunakan transaction dan row locking untuk menjaga satu seleksi hanya menghasilkan satu transaksi.
- UNIQUE `penyumbangan.id_seleksi` yang sudah ada tetap menjadi lapisan integritas terakhir.
- Setelah penyumbangan `BERHASIL` maupun `GAGAL` dicatat, `status_pemesanan` berubah dari `CHECK_IN` menjadi `SELESAI` dalam transaksi yang sama.
- Halaman Seleksi Donor menampilkan `Catat Penyumbangan` untuk seleksi `LAYAK` yang belum mempunyai penyumbangan dan `Lihat Penyumbangan` jika transaksi sudah tersimpan.
- Seleksi `DITUNDA` atau `DITOLAK` tidak menampilkan aksi Penyumbangan.
- Phase 8E tidak membuat unit komponen darah. Penyumbangan `BERHASIL` baru dapat menjadi sumber Phase 8F, sedangkan `GAGAL` tidak dapat menghasilkan unit.
- Phase 8E tidak menambah tabel, kolom, migration, index, notification, pelulusan, distribusi, atau perubahan schema.

### Riwayat Pelayanan Donor Petugas

Petugas dapat membuka halaman read-only untuk melihat hasil pelayanan donor yang telah mencapai hasil akhir pada tahap seleksi atau penyumbangan.

- Riwayat pelayanan memuat seleksi dengan keputusan `DITUNDA` atau `DITOLAK`, serta seleksi `LAYAK` yang sudah mempunyai transaksi `penyumbangan`.
- Seleksi `LAYAK` yang belum mempunyai transaksi `penyumbangan` masih merupakan proses aktif dan tidak dimasukkan ke riwayat pelayanan.
- Untuk row yang mempunyai penyumbangan, hasil pelayanan berasal dari `hasil_penyumbangan` yaitu `BERHASIL` atau `GAGAL`. Untuk row tanpa penyumbangan, hasil berasal dari keputusan seleksi `DITUNDA` atau `DITOLAK`.
- Waktu pelayanan yang ditampilkan berasal dari `waktu_pengambilan` jika penyumbangan tersedia, atau `waktu_seleksi` untuk proses yang berhenti pada seleksi.
- Riwayat diurutkan berdasarkan waktu pelayanan menurun, kemudian `id_seleksi` menurun sebagai tie-breaker.
- Halaman riwayat hanya melakukan pembacaan. Tidak ada create, edit, delete, revisi hasil, atau mutation lain dari halaman ini.
- Navigasi dari riwayat boleh membuka halaman existing. `DITUNDA` atau `DITOLAK` dapat membuka Seleksi, `GAGAL` dapat membuka Penyumbangan, dan `BERHASIL` dapat membuka Unit Komponen Darah.
- Penyumbangan `GAGAL` tetap tidak dapat menghasilkan unit komponen darah.
- Daftar `Pendonor Sedang Diproses` pada Dashboard Petugas tetap khusus pemesanan berstatus `CHECK_IN` dan tidak digabungkan ke riwayat.
- Fitur ini tidak menambahkan tabel, field, migration, index, status, atau entitas bisnis baru. Data dibaca dari relasi existing `pemesanan_donor`, `seleksi_donor`, `penyumbangan`, dan `unit_komponen_darah`.
### Unit Komponen Darah

Untuk penyumbangan berhasil, Petugas dapat mencatat satu atau lebih unit komponen darah.

Data unit meliputi nomor unit yang diterbitkan server, sumber penyumbangan, jenis komponen, golongan darah authoritative dari Pendonor sumber, tanggal pembuatan, tanggal kedaluwarsa, dan Petugas pencatat.

Pada tampilan unit, `status_unit` tetap merupakan status tersimpan yang authoritative, sedangkan **Kedaluwarsa** adalah kondisi saat ini yang diturunkan dari tanggal. Unit dengan status tersimpan `TERSEDIA` yang sudah kedaluwarsa dapat tetap menampilkan **Tersedia** disertai **Kondisi Saat Ini: Kedaluwarsa** secara terpisah. Ini tidak menambahkan enum `KEDALUWARSA` atau perubahan status otomatis.

#### Keputusan Proyek Phase 8F - Unit Komponen Darah

Rincian berikut mengunci perilaku operasional pencatatan Unit Komponen Darah pada Phase 8F.

- Target utama Phase 8F adalah `penyumbangan`. Route menggunakan `GET /petugas/penyumbangan/{penyumbangan}/unit-komponen` bernama `petugas.unit-komponen.show` dan `POST /petugas/penyumbangan/{penyumbangan}/unit-komponen` bernama `petugas.unit-komponen.store`.
- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid.
- `id_penyumbangan` berasal dari target route dan `id_petugas_pencatat` berasal dari profil Petugas yang sedang terautentikasi. Identifier authority yang dikirim client tidak boleh mengganti keduanya.
- Unit baru hanya dapat dibuat dari `penyumbangan.hasil_penyumbangan = BERHASIL`. Penyumbangan `GAGAL` tidak dapat menghasilkan unit.
- Setelah penyumbangan berhasil tersimpan, Phase 8F tidak memeriksa ulang status pemesanan, tanggal jadwal, status jadwal, atau jam pelayanan sebagai syarat pencatatan unit.
- Satu penyumbangan berhasil dapat menghasilkan satu atau lebih unit komponen darah.
- Satu pengiriman form `POST` membuat tepat satu row `unit_komponen_darah`. Petugas dapat mengulangi pencatatan untuk menambah unit lain dari penyumbangan yang sama.
- Pada create Unit Komponen, client normal hanya berwenang mengirim `id_jenis_komponen`, `tanggal_pembuatan`, dan `tanggal_kedaluwarsa`. Request yang menyertakan `nomor_unit` atau `id_golongan_darah` harus ditolak dengan validation error, termasuk jika nilainya kebetulan sama dengan nilai authoritative; jangan hanya mengabaikannya.
- `nomor_unit` diterbitkan server dari `id_unit` dengan format `UNT-000001`, immutable, dan tidak diinput/diubah Petugas. Gap auto increment diperbolehkan; jangan gunakan `MAX()+1`.
- [SUPERSEDED] Nomor unit manual dan format bebas Phase 8F lama diganti oleh penerbitan server-side.
- Jenis komponen dipilih dari master `jenis_komponen_darah` existing dan dibatasi pada kode prototype `WB`, `PRC`, `TC`, dan `FFP`.
- Phase 8F tidak menambahkan aturan pemisahan darah, jumlah maksimum produk per penyumbangan, atau rule medis baru berdasarkan jenis komponen.
- Golongan darah unit diambil dari `pendonor.id_golongan_darah` pada sumber penyumbangan. Jika sumber masih NULL, tolak pencatatan sebagai state tidak konsisten. Petugas tidak memilih golongan darah unit secara bebas. [SUPERSEDED] Pilihan bebas Phase 8F lama tidak berlaku.
- `tanggal_pembuatan` dan `tanggal_kedaluwarsa` merupakan input Petugas dan wajib berupa tanggal yang dapat disimpan.
- Phase 8F tidak menghitung tanggal kedaluwarsa otomatis, tidak menggunakan masa simpan komponen dari pengetahuan umum, dan tidak menambah field `masa_simpan_hari`.
- `tanggal_kedaluwarsa >= tanggal_pembuatan` wajib. [SUPERSEDED] Keputusan lama tanpa validasi urutan dua tanggal tidak berlaku.
- Saat unit dibuat, server menetapkan `status_unit = MENUNGGU_PELULUSAN`.
- Pada Phase 8F, `id_petugas_pelulus`, `waktu_pelulusan`, `catatan_pelulusan`, dan `waktu_distribusi` tetap `NULL`.
- Unit `MENUNGGU_PELULUSAN` belum dihitung sebagai persediaan tersedia.
- Unit yang sudah tersimpan ditampilkan sebagai daftar read-only pada halaman sumber penyumbangan. Phase 8F tidak menyediakan edit, delete, revisi, pelulusan, atau distribusi.
- Pembuatan unit dilakukan dalam transaction dengan row `penyumbangan` target sebagai titik serialisasi. Setelah row dikunci, hasil `BERHASIL`, golongan darah Pendonor sumber, jenis komponen, dan tanggal diperiksa ulang. Nomor diterbitkan dari PK unit baru; UNIQUE existing menjadi lapisan integritas terakhir.
- Satu sumber penyumbangan `BERHASIL` tetap boleh menghasilkan unit tambahan, termasuk jenis komponen yang sama. Tidak ada status sintetis "selesai membuat komponen".
- Setelah route Phase 8F tersedia, halaman Penyumbangan `BERHASIL` boleh menampilkan navigasi nyata menuju `Unit Komponen Darah`. Penyumbangan `GAGAL` tidak menampilkan aksi tersebut.
- Phase 8F berhenti pada pencatatan dan penampilan unit berstatus `MENUNGGU_PELULUSAN`. Pelulusan tetap menjadi Phase 8G dan distribusi tetap phase berikutnya.
- Phase 8F tidak menambah tabel, field, enum, UNIQUE, foreign key, index, migration, notification, stok manual, atau perubahan schema.

### Pelulusan Unit

Petugas dapat memproses unit yang berstatus `MENUNGGU_PELULUSAN`.

Hasil pelulusan:

- unit yang memenuhi persyaratan menjadi `TERSEDIA`;
- unit yang tidak memenuhi persyaratan menjadi `DITOLAK`.

Petugas pelulus dan waktu pelulusan dicatat ketika proses pelulusan dilakukan.

#### Keputusan Proyek Phase 8G - Pelulusan Unit

Rincian berikut mengunci perilaku operasional Pelulusan Unit pada Phase 8G tanpa menambah proses laboratorium rinci.

- Phase 8G menyediakan menu global `Pelulusan` bagi Petugas untuk memilih unit yang masih berstatus `MENUNGGU_PELULUSAN`.
- Route menggunakan `GET /petugas/pelulusan` bernama `petugas.pelulusan.index`, `GET /petugas/pelulusan/{unit}` bernama `petugas.pelulusan.show`, dan `POST /petugas/pelulusan/{unit}` bernama `petugas.pelulusan.store`.
- Target detail dan mutasi berasal dari route-bound `UnitKomponenDarah`. Identifier unit, Petugas pelulus, sumber penyumbangan, atau workflow lain dari client tidak boleh mengganti target dan authority server.
- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid.
- `id_petugas_pelulus` selalu berasal dari profil Petugas yang sedang terautentikasi.
- Halaman index hanya menampilkan unit dengan `status_unit = MENUNGGU_PELULUSAN` sebagai kandidat yang dapat diproses.
- Hasil pelulusan yang dapat dicatat hanya `TERSEDIA` atau `DITOLAK`.
- Form mutasi hanya menerima `hasil_pelulusan` dan `catatan_pelulusan`.
- `catatan_pelulusan` tetap nullable. Nilai kosong setelah trimming disimpan sebagai `NULL` dan tidak diwajibkan khusus untuk hasil `DITOLAK`.
- `waktu_pelulusan` ditentukan server pada saat transaksi pelulusan berhasil dan bukan input form Petugas.
- Pelulusan bersifat satu kali terhadap lifecycle unit: hanya `MENUNGGU_PELULUSAN` yang dapat dimutasi menjadi `TERSEDIA` atau `DITOLAK`.
- Phase 8G tidak menyediakan edit, revisi, undo, relulus, transisi `TERSEDIA` menjadi `DITOLAK`, atau transisi `DITOLAK` menjadi `TERSEDIA`.
- Unit yang sudah `TERSEDIA`, `DITOLAK`, atau pada phase berikutnya `DIDISTRIBUSIKAN` dapat dibuka melalui halaman detail sebagai riwayat read-only, tetapi tidak menampilkan form pelulusan.
- Pencatatan pelulusan dilakukan dalam transaction dengan row `unit_komponen_darah` target dikunci menggunakan row-level lock. Setelah lock, status unit diperiksa ulang sebelum mutation.
- Jika request pelulusan dikirim dua kali atau dua tab memproses unit yang sama, hanya request pertama yang boleh mengubah unit. Request berikutnya membaca state terbaru dan ditolak secara terkendali tanpa menimpa hasil pertama.
- Kondisi kedaluwarsa tidak mengubah enum `status_unit` dan Phase 8G tidak menambahkan status `KEDALUWARSA`.
- Phase 8G tidak menjadikan `tanggal_kedaluwarsa` sebagai syarat tambahan untuk menentukan apakah unit `MENUNGGU_PELULUSAN` boleh dicatat hasil pelulusannya. Kondisi kedaluwarsa tetap digunakan pada perhitungan persediaan.
- Unit yang berakhir `TERSEDIA` hanya dihitung sebagai persediaan apabila belum melewati `tanggal_kedaluwarsa`, sesuai aturan persediaan existing.
- Phase 8G tidak mengubah `nomor_unit`, sumber penyumbangan, jenis komponen, golongan darah, Petugas pencatat, tanggal pembuatan, tanggal kedaluwarsa, atau `waktu_distribusi`.
- Phase 8G tidak membuat atau mengedit angka stok. Perubahan persediaan terjadi secara derived dari `status_unit` dan `tanggal_kedaluwarsa`.
- Sistem tidak menentukan metode pemeriksaan laboratorium. Phase 8G hanya mencatat hasil setelah proses pemeriksaan di luar rincian sistem selesai.
- Phase 8G tidak menambahkan alat, reagen, IMLTD, metode QC, workflow laboratorium, tabel, field, enum, UNIQUE, foreign key, index, migration, atau package baru.
- Setelah route nyata tersedia, Dashboard Petugas boleh menampilkan navigasi `Pelulusan`. Tidak boleh ada link Distribusi Phase 8H sebelum route dan fungsinya benar-benar tersedia.
- Phase 8G berhenti setelah pencatatan hasil pelulusan. Distribusi tetap menjadi Phase 8H.

### Distribusi Unit

Petugas dapat mencatat unit tersedia yang keluar dari persediaan UDD sebagai `DIDISTRIBUSIKAN`.

Waktu distribusi dicatat.

Distribusi tidak dimodelkan secara rinci sampai rumah sakit atau pasien.

#### Keputusan Proyek Phase 8H - Distribusi Unit

Rincian berikut mengunci perilaku operasional Distribusi Unit pada Phase 8H tanpa menambah tujuan penerima atau proses logistik rinci.

- Phase 8H menyediakan menu global `Distribusi` bagi Petugas untuk memilih unit yang masih `TERSEDIA` dan belum kedaluwarsa.
- Route menggunakan `GET /petugas/distribusi` bernama `petugas.distribusi.index`, `GET /petugas/distribusi/{unit}` bernama `petugas.distribusi.show`, dan `POST /petugas/distribusi/{unit}` bernama `petugas.distribusi.store`.
- Target detail dan mutasi berasal dari route-bound `UnitKomponenDarah`. Identifier unit, status, waktu distribusi, atau workflow lain dari client tidak boleh mengganti target dan authority server.
- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid.
- Schema tidak mempunyai `id_petugas_distributor`. Phase 8H tidak menambah field atau tabel audit distributor hanya untuk mencatat Petugas yang melakukan distribusi.
- Tanggal acuan distribusi adalah tanggal kalender hari ini menurut WIB (`Asia/Jakarta`). Kandidat distribusi harus mempunyai `status_unit = TERSEDIA` dan `tanggal_kedaluwarsa >= tanggal_acuan`; tanggal kedaluwarsa yang sama dengan tanggal acuan masih valid.
- Index hanya menampilkan kandidat distribusi yang valid, diurutkan berdasarkan `id_unit` menaik, dan bersifat read-only.
- Unit `DIDISTRIBUSIKAN` tetap dapat dibuka sebagai riwayat read-only dan menampilkan `waktu_distribusi`. Unit `TERSEDIA` yang sudah kedaluwarsa juga hanya dapat dilihat tanpa aksi distribusi.
- Phase 8H tidak menerima field bisnis baru. `POST` hanya menyatakan permintaan untuk mendistribusikan unit authoritative pada route apabila masih eligible.
- `waktu_distribusi` ditentukan server ketika transaction distribusi berhasil dan bukan input Petugas.
- Transisi yang diizinkan hanya `TERSEDIA -> DIDISTRIBUSIKAN`. Mutation hanya mengubah `status_unit` dan `waktu_distribusi`.
- Distribusi dilakukan dalam database transaction dengan row unit dikunci menggunakan row-level lock. Setelah lock, status `TERSEDIA` dan batas kedaluwarsa terhadap tanggal WIB diperiksa ulang.
- Jika request dikirim dua kali atau dua tab memproses unit yang sama, hanya request pertama yang boleh berhasil. Request berikutnya membaca state terbaru, ditolak secara terkendali, dan tidak menimpa `waktu_distribusi` pertama.
- Distribusi bersifat one-shot. Phase 8H tidak menyediakan redistribusi, edit waktu distribusi, revisi, undo, atau transisi `DIDISTRIBUSIKAN -> TERSEDIA`.
- `KEDALUWARSA` tetap bukan nilai `status_unit`. Kedaluwarsa merupakan kondisi derived dan menjadi gate distribusi tanpa membuat status, flag, cron, atau mutation expiry otomatis.
- Phase 8H tidak membuat row atau angka persediaan manual. Setelah status menjadi `DIDISTRIBUSIKAN`, unit tidak lagi termasuk query persediaan derived yang hanya menghitung unit `TERSEDIA` dan belum kedaluwarsa.
- Setelah route nyata tersedia, Dashboard Petugas boleh menampilkan navigasi `Distribusi`. Phase 8H tidak menampilkan navigasi mati untuk Persediaan Phase 8I atau phase setelahnya.
- Phase 8H tidak menambahkan tabel distribusi, distributor, rumah sakit, pasien, permintaan darah, tujuan, crossmatch, transfusi, cold chain, logistik rinci, inventory CRUD, field, enum, FK, UNIQUE, index, migration, package, atau arsitektur baru.
- Phase 8H berhenti setelah `status_unit = DIDISTRIBUSIKAN` dan `waktu_distribusi` tersimpan. Persediaan tetap menjadi Phase 8I.

### Persediaan Darah

Petugas dapat melihat jumlah persediaan berdasarkan:

- jenis komponen;
- golongan darah.

Persediaan dihitung dari unit yang:

- berstatus `TERSEDIA`; dan
- belum melewati tanggal kedaluwarsa.

Tidak ada CRUD angka stok manual.

#### Keputusan Proyek Phase 8I - Persediaan Darah

Rincian berikut mengunci halaman ringkasan Persediaan Darah yang bersifat read-only pada Phase 8I.

- Phase 8I menyediakan halaman ringkasan persediaan aktual yang tersedia bagi Petugas, bukan CRUD unit individual atau angka stok.
- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid.
- Route menggunakan `GET /petugas/persediaan` dengan nama `petugas.persediaan.index`. Phase 8I tidak menyediakan route `POST`, `PATCH`, `PUT`, atau `DELETE` untuk persediaan.
- Tanggal acuan adalah tanggal kalender hari ini menurut WIB (`Asia/Jakarta`).
- Unit dihitung sebagai persediaan hanya apabila `status_unit = TERSEDIA` dan `tanggal_kedaluwarsa >= tanggal_acuan`. Batas tanggal bersifat inklusif.
- Unit `MENUNGGU_PELULUSAN`, `DITOLAK`, `DIDISTRIBUSIKAN`, serta unit `TERSEDIA` dengan `tanggal_kedaluwarsa < tanggal_acuan` tidak dihitung.
- Jumlah persediaan dihitung dan dikelompokkan berdasarkan pasangan tepat `id_jenis_komponen` dan `id_golongan_darah`.
- Halaman hanya menampilkan kelompok dengan `jumlah_persediaan > 0` dan tidak membentuk seluruh kemungkinan kombinasi master jenis komponen dan golongan darah.
- Setiap kelompok menampilkan sekurang-kurangnya kode dan nama jenis komponen, ABO, Rhesus, serta `jumlah_persediaan`.
- Daftar diurutkan berdasarkan `jenis_komponen_darah.kode_komponen`, kemudian `golongan_darah.abo`, kemudian `golongan_darah.rhesus`, seluruhnya menaik. ID existing hanya boleh digunakan sebagai tie-breaker deterministik jika diperlukan.
- Jika tidak ada unit yang memenuhi syarat, halaman menampilkan empty state yang terkendali.
- Phase 8I tidak menampilkan atau menghitung output bisnis Phase 8J seperti `jumlah_minimum`, klasifikasi atau badge persediaan rendah, aksi pemanggilan Pendonor, atau pengiriman pemberitahuan.
- Membuka halaman tidak membuat, mengubah, atau menghapus row; tidak mengubah status unit, tanggal kedaluwarsa, ambang persediaan, atau pemberitahuan; serta tidak memerlukan database transaction atau row lock.
- `jumlah_persediaan` tetap merupakan data turunan, tidak disimpan, dan tidak dapat diedit manual.
- Setelah route Phase 8I benar-benar tersedia, Dashboard Petugas boleh menampilkan navigasi nyata `Persediaan`.
- Dashboard tidak boleh menampilkan dead link `Persediaan Rendah`, `Pemanggilan Pendonor`, atau `Pemberitahuan Petugas` sebelum phase terkait benar-benar diimplementasikan.
- Phase 8I tidak menambah tabel, field, enum, migration, FK, UNIQUE, custom index, View, Stored Procedure, Trigger, cache stok, cron expiry, package, frontend framework, atau arsitektur service/repository/DTO.
- Phase 8I tidak membuat tabel `persediaan`, status `KEDALUWARSA`, atau penyimpanan `jumlah_persediaan`.
- Phase 8I tidak merefaktor logika persediaan Dashboard Petugas Phase 8A hanya untuk sentralisasi. Konsolidasi lintas fitur dapat dipertimbangkan kemudian pada integrasi/Phase 9.

### Persediaan Rendah

Petugas dapat melihat kombinasi jenis komponen dan golongan darah yang jumlah persediaannya berada pada atau di bawah ambang minimum.

Petugas dapat melihat nilai ambang untuk keperluan pemantauan, tetapi tidak mengubahnya.

#### Keputusan Proyek Phase 8J - Persediaan Rendah

Rincian berikut mengunci halaman monitoring Persediaan Rendah yang bersifat read-only pada Phase 8J.

- Fungsi hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid. Authorization tetap diperiksa server-side, tidak ditentukan oleh identifier Petugas dari client, dan monitoring berlaku untuk satu UDD secara keseluruhan.
- Route menggunakan `GET /petugas/persediaan-rendah` dengan nama `petugas.persediaan-rendah.index`. Phase 8J tidak menyediakan route `POST`, `PATCH`, `PUT`, atau `DELETE`.
- Tanggal acuan adalah tanggal kalender hari ini menurut WIB (`Asia/Jakarta`), ditentukan saat request dan tidak disimpan.
- `jumlah_persediaan` hanya menghitung unit dengan `status_unit = TERSEDIA` dan `tanggal_kedaluwarsa >= tanggal_acuan`. Batas kedaluwarsa bersifat inklusif.
- Unit `MENUNGGU_PELULUSAN`, `DITOLAK`, `DIDISTRIBUSIKAN`, serta unit `TERSEDIA` dengan `tanggal_kedaluwarsa < tanggal_acuan` tidak dihitung. Unit kedaluwarsa tidak dimutasi dan `KEDALUWARSA` tidak dibuat sebagai status.
- Evaluasi dimulai dari setiap row existing `ambang_persediaan`, yang masing-masing mewakili pasangan tepat `id_jenis_komponen` dan `id_golongan_darah`.
- Hanya kombinasi yang mempunyai row `ambang_persediaan` dapat diklasifikasikan sebagai persediaan rendah. Tidak ada ambang default atau hardcoded untuk kombinasi yang tidak dikonfigurasi.
- Kombinasi ambang tanpa unit eligible tetap dievaluasi dengan `jumlah_persediaan = 0`. Kombinasi tersebut tidak boleh dihilangkan hanya karena tidak mempunyai unit yang cocok.
- Kondisi persediaan rendah berlaku tepat ketika `jumlah_persediaan <= jumlah_minimum`. Phase 8J tidak menambah tier, severity, persentase, atau klasifikasi lain.
- Halaman hanya menampilkan kombinasi yang memenuhi kondisi persediaan rendah, dengan informasi minimal kode dan nama jenis komponen, ABO, Rhesus, `jumlah_persediaan`, serta `jumlah_minimum`.
- `jumlah_persediaan` tetap derived dan tidak disimpan. `jumlah_minimum` berasal dari `ambang_persediaan`, boleh dilihat Petugas, tetapi tidak dapat diubah melalui halaman Phase 8J.
- Daftar diurutkan berdasarkan `jenis_komponen_darah.kode_komponen`, kemudian `golongan_darah.abo`, kemudian `golongan_darah.rhesus`, seluruhnya menaik. ID existing hanya boleh menjadi tie-breaker deterministik jika diperlukan; tidak ada urutan ABO medis khusus.
- Jika belum ada row `ambang_persediaan`, tampilkan `Belum ada konfigurasi ambang persediaan.`
- Jika konfigurasi ambang ada tetapi tidak ada kombinasi yang memenuhi `jumlah_persediaan <= jumlah_minimum`, tampilkan `Tidak ada persediaan yang berada pada atau di bawah ambang.`
- Membuka halaman tidak membuat, mengubah, atau menghapus row; tidak mengubah unit, tanggal kedaluwarsa, ambang, jumlah minimum, atau pemberitahuan; tidak memilih Pendonor; dan tidak memicu pemanggilan Pendonor. Halaman tidak memerlukan database transaction atau row lock.
- Phase 8J berhenti pada identifikasi dan tampilan kombinasi persediaan rendah. Pemanggilan Pendonor dan daftar kandidat tetap menjadi Phase 8K, sedangkan pembuatan atau pengiriman pemberitahuan Petugas tetap menjadi Phase 8L.
- Phase 8J tidak menampilkan checkbox/form pemilihan Pendonor, filter kelayakan donor ulang untuk pemanggilan, form pemberitahuan, SMS, WhatsApp, email, atau clinical donor-patient matching.
- Setelah route Phase 8J benar-benar tersedia, Dashboard Petugas boleh menampilkan navigasi nyata `Persediaan Rendah`. Dashboard tidak boleh menampilkan dead link `Pemanggilan Pendonor` atau `Pemberitahuan Petugas` sebelum route terkait tersedia.
- Semantik harus tetap konsisten dengan ringkasan Dashboard Petugas Phase 8A: evaluasi hanya untuk kombinasi ambang yang dikonfigurasi, stok nol tetap valid, dan kondisi rendah menggunakan `<=`. Phase 8J tidak mewajibkan refactor `PetugasDashboardController`; konsolidasi lintas fitur dapat dipertimbangkan pada integrasi/Phase 9.
- Phase 8J tetap merupakan perhitungan derived yang dapat dijelaskan dengan `LEFT JOIN` atau ekuivalen, `COUNT`, `GROUP BY` atau subquery, `COALESCE`, `JOIN`, `ORDER BY`, Laravel Controller/Query Builder, dan Blade.
- Phase 8J tidak menambah tabel persediaan, low-stock, atau riwayat stok; field stok atau status low-stock; expiry flag; status `KEDALUWARSA`; cache stok; cron expiry; Trigger; Stored Procedure; View; custom index; migration; tabel; field; FK; UNIQUE; package; service; repository; DTO; event/listener; queue; atau arsitektur besar lain.

### Pemanggilan Pendonor

Jika persediaan tertentu berada pada atau di bawah ambang batas, Petugas dapat melihat Pendonor yang relevan berdasarkan:

- golongan darah; dan
- riwayat donor ulang.

Petugas kemudian memilih Pendonor yang akan diberi pemberitahuan.

Fitur ini bukan pencocokan darah donor dengan pasien.

#### Keputusan Proyek Phase 8K - Pemanggilan Pendonor

Rincian berikut mengunci halaman Pemanggilan Pendonor yang bersifat read-only pada Phase 8K.

- Fungsi membantu Petugas mengidentifikasi Pendonor yang relevan untuk satu kombinasi persediaan rendah yang dikonfigurasi. Fungsi ini berlaku untuk satu UDD secara keseluruhan dan hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, serta relasi profil `petugas` yang valid. Authorization tetap server-side dan identifier Petugas dari client tidak menentukan authority.
- Phase 8K menggunakan satu route `GET /petugas/pemanggilan` dengan nama `petugas.pemanggilan.index`. Tidak ada route `POST`, `PATCH`, `PUT`, atau `DELETE` pada Phase 8K.
- Konteks persediaan rendah yang dipilih adalah row existing `ambang_persediaan` melalui query parameter GET `id_ambang`. Nilai dari client hanya memilih konteks; server harus memuat row ambang tersebut dan menghitung ulang kondisi persediaan saat ini menggunakan semantik Phase 8J. Halaman Phase 8J yang pernah dirender bukan bukti bahwa kondisi masih rendah.
- Perhitungan stok menggunakan tanggal kalender hari ini menurut WIB (`Asia/Jakarta`) dan hanya menghitung unit dengan `status_unit = TERSEDIA` serta `tanggal_kedaluwarsa >= tanggal_acuan`. Batas kedaluwarsa inklusif. Kondisi tetap rendah tepat ketika nilai derived `jumlah_persediaan <= jumlah_minimum`.
- Daftar konteks hanya berasal dari row `ambang_persediaan` yang saat ini rendah. Stok nol tetap valid, tidak ada ambang default, dan kombinasi tanpa konfigurasi tidak disintesis. Daftar dapat menampilkan kode/nama komponen, ABO, Rhesus, `jumlah_persediaan`, serta `jumlah_minimum`.
- Jika tidak ada `id_ambang` yang dipilih, halaman tidak otomatis memilih row pertama dan tidak menggabungkan kandidat dari beberapa golongan darah. Petugas diminta memilih satu kondisi menggunakan pesan `Pilih kondisi persediaan rendah untuk melihat kandidat Pendonor.`
- Untuk prototype ini, golongan darah relevan berarti pasangan master yang sama secara tepat: `pendonor.id_golongan_darah = ambang_persediaan.id_golongan_darah`. Kecocokan tersebut sekaligus menentukan ABO dan Rhesus. Tidak ada matriks kompatibilitas donor-penerima, universal donor/recipient, substitusi antargolongan, aturan kompatibilitas transfusi per komponen, crossmatch, pasien, atau clinical matching.
- `id_jenis_komponen` tetap menjadi konteks alasan persediaan rendah, tetapi tidak menjadi kemampuan medis Pendonor. Schema tidak menyimpan kemampuan Pendonor untuk menghasilkan komponen tertentu; kandidat difilter berdasarkan golongan darah confirmed yang cocok tepat dan eligibility historis donor ulang, tanpa aturan tambahan WB/PRC/TC/FFP.
- Kandidat harus merupakan row `pendonor` existing yang terhubung dengan akun `peran = PENDONOR` dan `status_akun = AKTIF`. Pendonor dengan akun `NONAKTIF` atau `id_golongan_darah = NULL` tidak termasuk kandidat. Phase 8K tidak mengubah profil atau golongan darah Pendonor.
- Eligibility historis memakai semantik Phase 7H dengan tanggal acuan hari ini menurut WIB. Hanya penyumbangan `BERHASIL` sampai dengan tanggal acuan yang digunakan. Riwayat masa depan dan penyumbangan `GAGAL` tidak memengaruhi interval, frekuensi, atau tanggal berhasil terakhir. Keputusan `DITUNDA` atau `DITOLAK` tidak membuat defer-until dan `seleksi_donor.alasan_keputusan` tidak digunakan sebagai tanggal eligibility.
- Jika ada riwayat berhasil, batas interval adalah tanggal penyumbangan berhasil terbaru ditambah 2 bulan kalender dengan perilaku tanpa overflow seperti Phase 7D/7H. Nilai ini bukan 60 hari atau jumlah jam tetap.
- Frekuensi menghitung penyumbangan `BERHASIL` dalam tahun kalender tanggal acuan sampai dengan tanggal acuan. Batas tetap 6 untuk `LAKI_LAKI` dan 4 untuk `PEREMPUAN`; jika batas tercapai, batas frekuensi baru terbuka pada 1 Januari tahun berikutnya.
- Pendonor tanpa riwayat penyumbangan `BERHASIL` boleh menjadi kandidat pertama kali apabila akun aktif dan golongan darah confirmed cocok tepat. Tidak ada pembatasan interval/frekuensi historis untuk kesempatan donor pertama tersebut.
- Secara konseptual `tanggal_donor_berikutnya` adalah nilai maksimum dari tanggal acuan, tanggal riwayat berhasil terbaru ditambah 2 bulan kalender bila ada, dan 1 Januari tahun berikutnya bila batas frekuensi tahun berjalan tercapai. Kandidat hanya ditampilkan jika interval dan frekuensi sudah terpenuhi pada tanggal acuan. Nilai ini dihitung ketika diperlukan dan tidak disimpan.
- Hasil Phase 8K hanya menyatakan eligibility historis untuk pemanggilan atau kesempatan mencoba donor kembali. Hasil bukan kelayakan medis akhir; Pendonor tetap mengikuti booking, kuesioner, check-in, dan seleksi sebagaimana berlaku.
- Setiap kandidat menampilkan data minimal `nomor_donor`, `nama_lengkap`, ABO, Rhesus, tanggal penyumbangan berhasil terbaru atau `-` jika tidak ada, serta jumlah penyumbangan berhasil pada tahun kalender berjalan. NIK, alamat lengkap, tempat/tanggal lahir, pekerjaan, alamat kantor, password/auth data, dan nomor telepon tidak diperlukan pada halaman ini.
- Kandidat diurutkan berdasarkan `pendonor.nama_lengkap ASC`, kemudian `pendonor.id_pendonor ASC`. Tidak ada ranking medis berdasarkan umur, frekuensi, recency, jenis kelamin, nomor telepon, skor, atau prioritas klinis.
- Jika tidak ada kondisi persediaan rendah saat ini, tampilkan `Tidak ada kondisi persediaan rendah yang memerlukan pemanggilan Pendonor.` Jika kondisi rendah ada tetapi belum dipilih, tampilkan `Pilih kondisi persediaan rendah untuk melihat kandidat Pendonor.` Jika kondisi terpilih tidak mempunyai kandidat, tampilkan `Tidak ada Pendonor yang memenuhi kriteria pemanggilan untuk kondisi persediaan ini.`
- Jika row ambang existing yang dipilih tidak lagi rendah setelah dihitung ulang, tampilkan `Kondisi persediaan yang dipilih tidak sedang berada pada atau di bawah ambang.` dan jangan tampilkan kandidat sebagai valid. `id_ambang` yang tidak ada ditangani secara terkendali tanpa membuka data Pendonor yang tidak berkaitan.
- Membuka halaman atau mengganti query parameter GET hanya melakukan pembacaan dan perhitungan derived. Phase 8K tidak membuat, mengubah, atau menghapus row; tidak mengubah unit, ambang, Pendonor, akun, penyumbangan, seleksi, atau pemberitahuan; tidak menyimpan hasil eligibility maupun pilihan kandidat; dan tidak membutuhkan transaction atau row lock.
- Phase 8K menentukan dan menampilkan kandidat yang valid sebagai konteks bagi aksi berikutnya, tetapi tidak menyimpan state Pendonor terpilih. Phase 8L kelak menyediakan form/aksi nyata untuk memilih target dan membuat pemberitahuan in-app dengan Petugas terautentikasi sebagai pengirim. Sebelum Phase 8L tersedia, Phase 8K tidak menampilkan tombol Kirim mati, form pemberitahuan mati, route POST pemilihan kandidat, checkbox tanpa aksi, atau penyimpanan sementara melalui tabel/session.
- Setelah route Phase 8K benar-benar tersedia, Dashboard Petugas boleh menampilkan link nyata `Pemanggilan Pendonor` menuju `petugas.pemanggilan.index`. Phase 8J juga boleh menyediakan link nyata dari row rendah saat ini menuju `petugas.pemanggilan.index?id_ambang=<existing id_ambang>`, tetapi server tetap menghitung ulang state. Link `Pemberitahuan Petugas` tidak ditampilkan sebelum route Phase 8L tersedia.
- Phase 8K tidak memerlukan search/filter framework, pagination architecture, AJAX, SPA, realtime, background job, atau queue. Implementasi tetap dapat dijelaskan dengan relasi/FK, `JOIN`, aggregate, `COUNT`, `GROUP BY`, subquery/`EXISTS` bila berguna, `ORDER BY`, derived value, Laravel Controller, Query Builder/Eloquent sederhana, dan Blade.
- Phase 8K tidak membuat entitas bisnis, tabel pemanggilan/kandidat/seleksi, penyimpanan pilihan sementara, field eligibility, tanggal donor terakhir, jumlah donor, tanggal donor berikutnya, field low-stock, migration, PK, FK, UNIQUE, enum, index, timestamp, soft delete, View, Stored Procedure, Trigger, service, repository, DTO, event/listener, cache, package, atau frontend framework. Schema tetap 15 tabel bisnis dan 97 field.
- Phase 8K bukan patient matching, transfusion compatibility matching, crossmatch, hospital request matching, clinical decision support, final medical eligibility, atau notification creation/sending. Semua mutation `pemberitahuan`, kanal eksternal, dan infrastruktur notification tetap berada di luar Phase 8K dan menjadi tanggung jawab Phase 8L sesuai scope.
- Semantik eligibility historis harus tetap sama dengan Phase 7H dan semantik persediaan rendah harus tetap sama dengan Phase 8J. Phase 8K tidak mewajibkan refactor implementasi Phase 7H/8J untuk DRY; konsolidasi sederhana dapat dievaluasi pada Phase 9.

### Pemberitahuan

Petugas dapat:

- memilih Pendonor yang relevan;
- membuat pemberitahuan;
- mengirim pemberitahuan di dalam aplikasi.

Pengirim pemberitahuan harus dapat ditelusuri melalui Petugas yang membuatnya.

#### Keputusan Proyek Phase 8L - Pemberitahuan Petugas

Rincian berikut mengunci pembuatan pemberitahuan in-app oleh Petugas untuk satu kandidat Pendonor dari alur Pemanggilan Pendonor.

- Phase 8L hanya membuat satu row `pemberitahuan` untuk satu kandidat Pendonor yang dipilih dari konteks persediaan rendah. Pembuatan row tersebut merupakan arti "mengirim" di dalam prototype. Phase ini bukan SMS, WhatsApp, email, realtime/WebSocket push, Laravel Notification infrastructure, background job, queue, external delivery tracking, patient matching, crossmatch, transfusion compatibility, hospital request, atau clinical decision support.
- Fitur hanya tersedia bagi akun terautentikasi dengan `status_akun = AKTIF`, `peran = PETUGAS`, dan relasi profil `petugas` yang valid. Authorization tetap server-side. Pengirim selalu Petugas yang sedang terautentikasi; nilai client tidak boleh menentukan atau menimpa `id_petugas_pengirim`, identitas pengirim, `waktu_dibuat`, maupun `waktu_dibaca`.
- Phase 8K tetap menjadi sumber identifikasi kandidat dan GET-nya tetap read-only. Setiap kandidat yang masih valid pada konteks low-stock terpilih dapat mempunyai aksi nyata `Buat Pemberitahuan` menuju form Phase 8L. Tidak ada state Pendonor terpilih yang disimpan pada session, tabel, field, atau entitas sementara.
- Phase 8L mengunci tepat dua route: `GET /petugas/pemanggilan/{ambang}/pendonor/{pendonor}/pemberitahuan` bernama `petugas.pemberitahuan.create` untuk menampilkan form, dan `POST` pada URI yang sama bernama `petugas.pemberitahuan.store` untuk memvalidasi state saat ini lalu membuat satu row. Keduanya berada di bawah middleware `web`, `auth`, `active`, dan `role:PETUGAS`. Tidak ada route `PATCH`, `PUT`, `DELETE`, bulk-send, atau CRUD manajemen pemberitahuan Petugas.
- Resource `{ambang}` dan `{pendonor}` hanya mengidentifikasi konteks dan target yang diminta. GET dan POST harus menghitung serta memvalidasi ulang authority, low-stock, dan kandidat di server. Hidden field atau request value tidak menjadi authority untuk `id_ambang`, `id_pendonor`, `id_petugas_pengirim`, golongan darah, jumlah stok, eligibility historis, atau timestamp.
- Pada GET dan POST, row ambang existing harus tetap low-stock menurut semantik Phase 8J/8K: tanggal acuan adalah hari ini menurut `Asia/Jakarta`; hanya unit `TERSEDIA` dengan `tanggal_kedaluwarsa >= tanggal_acuan` yang dihitung; grouping tepat pada `id_jenis_komponen` dan `id_golongan_darah`; stok tanpa unit eligible bernilai 0; dan kondisi rendah tepat ketika `jumlah_persediaan <= jumlah_minimum`. Tidak ada ambang default atau kombinasi tanpa konfigurasi yang disintesis.
- Resource route yang tidak ada menghasilkan HTTP 404. Jika row ambang existing tidak lagi low-stock, GET maupun POST menghasilkan HTTP 409 dengan pesan `Kondisi persediaan yang dipilih tidak sedang berada pada atau di bawah ambang.` dan tidak membuat pemberitahuan.
- Target Pendonor harus tetap ada, mempunyai `id_golongan_darah` yang sama tepat dengan ambang, terhubung ke akun `peran = PENDONOR` dan `status_akun = AKTIF`, serta memenuhi eligibility historis Phase 7H pada tanggal WIB saat request. Hanya penyumbangan `BERHASIL` sampai tanggal acuan yang dihitung; riwayat berhasil masa depan dan `GAGAL` diabaikan; interval memakai sukses terbaru ditambah 2 bulan kalender tanpa overflow; batas tahunan tetap 6 untuk `LAKI_LAKI` dan 4 untuk `PEREMPUAN`; dan Pendonor pertama kali dapat memenuhi kriteria. Hasil tetap eligibility historis, bukan kelayakan medis akhir.
- Jenis komponen hanya menjadi konteks persediaan rendah dan tidak menjadi aturan kemampuan medis Pendonor untuk menghasilkan WB/PRC/TC/FFP. Jika Pendonor existing tidak lagi valid, GET maupun POST menghasilkan HTTP 409 dengan pesan `Pendonor tidak lagi memenuhi kriteria pemanggilan untuk kondisi persediaan ini.` dan tidak membuat pemberitahuan.
- Form hanya boleh menampilkan informasi minimum untuk memastikan target: `nomor_donor`, `nama_lengkap`, ABO, Rhesus, konteks komponen/persediaan rendah, jumlah persediaan derived saat ini, dan `jumlah_minimum`. Form tidak menampilkan NIK, alamat lengkap, nomor telepon, email, tempat/tanggal lahir, pekerjaan, alamat kantor, password, atau data autentikasi.
- Satu-satunya input bisnis adalah `isi_pesan`. Nilai harus berupa string, di-trim oleh server, dan tidak boleh kosong setelah trim. Karena schema menggunakan `TEXT` dan belum mengunci batas bisnis, Phase 8L tidak menciptakan batas panjang arbitrer, title, subject, template entity, category, priority, channel, atau status.
- POST yang berhasil membuat tepat satu row existing-schema `pemberitahuan`: `id_pendonor` dari target yang divalidasi ulang server, `id_petugas_pengirim` dari profil Petugas terautentikasi, `isi_pesan` yang sudah divalidasi dan di-trim, `waktu_dibuat` dari waktu server sesuai konvensi aplikasi, serta `waktu_dibaca = NULL`. Hanya alur Pendonor Phase 7I yang mengelola `waktu_dibaca`.
- Setelah berhasil, alur kembali ke `petugas.pemanggilan.index?id_ambang=<selected existing threshold>` dengan flash tepat `Pemberitahuan berhasil dikirim kepada Pendonor.`
- Setiap POST valid dievaluasi secara independen. Pengiriman valid berulang boleh membuat row pemberitahuan baru karena schema dan requirement tidak menetapkan one-message-only. Tidak dibuat idempotency token, deduplication table, UNIQUE baru, field already-notified, session deduplication, atau lifecycle tersembunyi.
- Phase 8L tidak menambahkan halaman riwayat kirim, index/detail pemberitahuan Petugas, edit, delete, resend, draft, mark read/unread oleh Petugas, atau menu CRUD `pemberitahuan`. Dashboard Petugas juga tidak memperoleh menu terpisah `Pemberitahuan Petugas`; Phase 8L dicapai melalui aksi kandidat nyata pada Pemanggilan Pendonor.
- Perilaku receiver Phase 7I tetap: Pendonor hanya melihat miliknya sendiri; ordering tetap `waktu_dibuat DESC`, lalu `id_pemberitahuan DESC`; GET list/detail read-only; PATCH menandai dibaca; unread count berasal dari `waktu_dibaca IS NULL`; dan Dashboard Pendonor menampilkan maksimum 3 pesan terbaru. Row Phase 8L harus muncul secara alami melalui query tersebut tanpa mengubah ownership receiver.
- Mutation Phase 8L terbatas pada satu `INSERT` ke `pemberitahuan`. Tidak ada perubahan pada `ambang_persediaan`, `unit_komponen_darah`, `pendonor`, `akun`, `penyumbangan`, `seleksi_donor`, atau `pemesanan_donor`; tidak ada decrement stok, reservasi stok, atau reservasi kandidat. Transaction atau row lock tidak diwajibkan hanya untuk insert setelah revalidasi.
- Implementasi kelak tetap sederhana dan dapat dijelaskan dengan PK/FK, server-side authorization, `SELECT`/`JOIN`/aggregate untuk revalidasi, validation, `INSERT`, Eloquent/Query Builder, Laravel Controller, dan Blade. Phase 8L tidak menambahkan service/repository/DTO, event/listener, queue/job, notification framework/package, SPA/AJAX, WebSocket/realtime, search, pagination, atau provider pesan eksternal. Konsolidasi kalkulasi lintas controller dapat dievaluasi pada Phase 9.
- Schema tidak berubah: tetap 15 tabel bisnis dan 97 field. Phase 8L tidak menambahkan tabel, field, PK, FK, UNIQUE, custom index, enum, migration, timestamp field, soft delete, `remember_token`, maupun tabel `pemanggilan`, `candidate`, `notification_delivery`, `sent_notifications`, atau `message_template`.

## Batasan Akses Petugas

Petugas tidak boleh:

- membuat, mengubah, atau menonaktifkan akun Petugas lain;
- mengubah peran atau hak akses pengguna;
- mengelola akun Admin;
- mengubah master pertanyaan kuesioner;
- mengubah jadwal pelayanan secara administratif;
- mengubah nilai ambang persediaan;
- mengubah master jenis komponen darah;
- mengubah data akun atau profil Pendonor secara bebas di luar kebutuhan proses pelayanan;
- mengubah riwayat penyumbangan secara sembarangan;
- menjalankan fungsi pasien, rumah sakit, crossmatch, atau transfusi.

---

# 4. ADMIN

## Peran

Admin menangani fungsi administrasi dan konfigurasi sistem.

Admin tidak menjadi pengganti Petugas UDD dalam proses operasional donor.

Admin direpresentasikan hanya melalui:

`akun.peran = ADMIN`

Tidak ada tabel profil Admin.

## Menu / Fitur

### Dashboard

Gunakan judul `Ringkasan Konfigurasi Sistem` dengan empat ringkasan: Petugas Aktif; Jadwal Dibuka hari ini dan mendatang; Pertanyaan Aktif; dan Konfigurasi Ambang `X/Y terisi, Z belum`. Tanggal "hari ini" menggunakan `Asia/Jakarta`.

Dashboard Admin tidak menyediakan aksi operasional donor.

### Kelola Petugas

Admin dapat:

- membuat akun Petugas;
- melihat data Petugas;
- memperbarui data Petugas;
- menonaktifkan akun Petugas.

### Jadwal Pelayanan

Admin dapat:

- membuat jadwal;
- melihat jadwal;
- memperbarui jadwal;
- mengatur tanggal;
- mengatur jam mulai;
- mengatur jam selesai;
- mengatur kapasitas;
- mengatur status `DIBUKA`, `DITUTUP`, atau `DIBATALKAN`;
- menghapus jadwal yang belum pernah mempunyai pemesanan.

Jadwal yang sudah pernah direferensikan oleh `pemesanan_donor` tidak boleh dihapus secara fisik. Jika jadwal tersebut tidak ingin digunakan lagi, Admin menggunakan status `DIBATALKAN` agar riwayat pemesanan tetap dipertahankan.

[IMPLEMENTED STATE] UI edit Jadwal menjelaskan konsekuensi pembatalan berikut melalui bantuan sebelum Admin menyimpan perubahan.

Saat Admin mengubah status jadwal menjadi `DIBATALKAN`, pada transaction yang sama booking terkait yang masih `TERJADWAL` menjadi `DIBATALKAN`. `CHECK_IN`, `SELESAI`, `DIBATALKAN`, dan `TIDAK_HADIR` tidak diubah. Kuesioner, jawaban, dan kode tetap disimpan. Membuka jadwal kembali tidak menghidupkan row booking yang telah dibatalkan.

### Pengurutan Daftar Admin

- Petugas: `AKTIF` dahulu, lalu `id_petugas DESC`.
- Pertanyaan: `AKTIF` dahulu, lalu `urutan ASC`, lalu `id_pertanyaan ASC`.
- Jadwal: hari ini/mendatang di atas dengan yang terdekat dahulu; riwayat di bawah dengan yang terbaru dahulu. Tanggal hari ini menurut `Asia/Jakarta`.
- Ambang: `jenis_komponen_darah.kode_komponen ASC`, lalu `golongan_darah.id_golongan_darah ASC`, lalu `ambang_persediaan.id_ambang ASC`. Tidak ada urutan ABO/Rhesus khusus.

### Pertanyaan Kuesioner

Admin dapat:

- menambah pertanyaan;
- melihat pertanyaan;
- memperbarui pertanyaan;
- mengatur kategori;
- mengatur jenis jawaban;
- mengatur urutan;
- mengaktifkan atau menonaktifkan pertanyaan.

Pertanyaan yang sudah tidak digunakan dapat dinonaktifkan agar riwayat jawaban tetap dapat dipertahankan.

Admin boleh menghapus pertanyaan hanya apabila pertanyaan tersebut belum pernah direferensikan oleh `jawaban_kuesioner`. Pertanyaan yang sudah pernah dijawab tidak boleh dihapus dan harus menggunakan `status_aktif = false` apabila tidak ingin digunakan lagi, sehingga riwayat jawaban tetap utuh.

### Ambang Persediaan

Admin dapat:

- melihat konfigurasi ambang;
- membuat konfigurasi jika kombinasi belum ada;
- memperbarui `jumlah_minimum`.

Setiap kombinasi:

- jenis komponen; dan
- golongan darah

hanya boleh memiliki satu konfigurasi ambang.

## Batasan Akses Admin

Admin tidak boleh:

- melakukan check-in Pendonor;
- menentukan keputusan seleksi;
- mencatat hasil pemeriksaan kesehatan;
- mencatat penyumbangan;
- mencatat hasil penyumbangan;
- membuat atau mengubah unit komponen sebagai proses operasional;
- melakukan pelulusan unit;
- mencatat distribusi unit;
- mengirim pemberitahuan pemanggilan donor;
- mengubah riwayat donor;
- menangani pasien;
- menangani permintaan darah rumah sakit;
- melakukan crossmatch;
- menangani transfusi.

---

# 5. Master Data dan Tabel Tanpa Menu CRUD Langsung

Tabel berikut tetap dibutuhkan dalam basis data tetapi tidak memerlukan menu CRUD tersendiri untuk pengguna biasa.

## golongan_darah

Master kombinasi:

- ABO;
- Rhesus.

Digunakan oleh:

- Pendonor;
- unit komponen darah;
- ambang persediaan.

## jenis_komponen_darah

Master awal:

- WB;
- PRC;
- TC;
- FFP.

Data ini dapat disiapkan melalui seed data pada tahap implementasi.

Tidak perlu menu CRUD pada prototype kecuali ada keputusan baru.

## jawaban_kuesioner

Tidak memiliki menu tersendiri.

Dikelola sebagai bagian dari proses pengisian kuesioner pradonasi.

## akun

Tidak memiliki menu CRUD generik.

Pengelolaan akun dilakukan melalui alur yang sesuai:

- registrasi Pendonor;
- Kelola Petugas oleh Admin;
- akses Admin menggunakan akun dengan peran `ADMIN`.

Cara teknis pembuatan akun Admin awal ditentukan pada tahap implementasi, bukan pada dokumen role/UI ini.

---

# 6. Matriks Hak Akses Ringkas

| Fitur | Pendonor | Petugas | Admin |
|---|---|---|---|
| Dashboard | Ya | Ya | Ya |
| Profil Pendonor sendiri | Kelola terbatas | Lihat saat diperlukan | Tidak perlu |
| Jadwal pelayanan | Lihat | Lihat | CRUD |
| Pemesanan donor | Kelola milik sendiri | Lihat/proses | Tidak perlu |
| Kuesioner pradonasi | Isi milik sendiri | Lihat | Kelola pertanyaan |
| Kode check-in | Lihat/tunjukkan | Gunakan untuk check-in | Tidak |
| Check-in | Datang dan memberikan kode | Proses | Tidak |
| Seleksi donor | Menjalani | Catat/putuskan | Tidak |
| Golongan darah Pendonor baru | Tidak mengubah bebas | Catat jika telah dikonfirmasi | Tidak |
| Penyumbangan | Menjalani | Catat | Tidak |
| Riwayat pelayanan donor | Tidak | Lihat | Tidak |
| Unit komponen darah | Tidak | Kelola operasional | Tidak |
| Pelulusan unit | Tidak | Proses | Tidak |
| Distribusi unit | Tidak | Catat | Tidak |
| Persediaan | Tidak | Lihat | Tidak perlu operasional |
| Ambang persediaan | Tidak | Lihat | CRUD |
| Pemanggilan Pendonor | Tidak | Pilih calon | Tidak |
| Pemberitahuan | Baca | Buat/kirim | Tidak |
| Kelola akun Petugas | Tidak | Tidak | CRUD |

---

# 7. Aturan UI

Kebijakan pengurutan umum: histori/transaksi terbaru dahulu; work queue yang menunggu paling lama dahulu; jadwal mendatang yang terdekat dahulu; master aktif sebelum nonaktif; konfigurasi Ambang mengikuti urutan konkret pada Pengurutan Daftar Admin di atas. Urutan rinci yang sudah dikunci untuk fitur tertentu tetap digunakan selama sesuai kategori tersebut.

Identifier operasional `nomor_petugas`, `nomor_donor`, dan `nomor_unit` diterbitkan server dari PK masing-masing dengan format `PTG-000001`, `DNR-000001`, dan `UNT-000001`. Ketiganya immutable, bukan input pengguna; gap auto increment diperbolehkan dan `MAX()+1` dilarang. `kode_checkin` berbeda: `UDD-` + tepat 12 hex uppercase acak, bukan turunan PK.

1. Menu harus berbeda sesuai peran.
2. Pengguna tidak boleh melihat menu yang tidak menjadi kewenangannya.
3. Hak akses tidak boleh hanya disembunyikan dari UI; route/controller juga harus dilindungi.
4. Jangan membuat menu langsung untuk semua 15 tabel.
5. Jangan membuat tombol aksi yang belum memiliki implementasi.
6. Jangan membuat halaman placeholder.
7. Frontend boleh sederhana.
8. Gunakan form, tabel, badge status, alert sukses/gagal, dan navigasi yang mudah didemonstrasikan.
9. Prioritas utama adalah alur CRUD dan proses bisnis berfungsi dengan benar.
10. Jangan menambahkan fitur di luar scope hanya untuk mempercantik demo.

---

# 8. Prinsip Otorisasi

Setiap request harus diperiksa berdasarkan:

- pengguna sudah login;
- `akun.status_akun = AKTIF`;
- peran pengguna;
- kepemilikan data jika pengguna adalah Pendonor.

Pendonor hanya boleh membaca atau mengubah resource yang menjadi miliknya sendiri.

Petugas hanya menjalankan fungsi operasional yang menjadi kewenangannya.

Admin hanya menjalankan fungsi administrasi dan konfigurasi yang menjadi kewenangannya.

Jika terdapat konflik antara kenyamanan UI dengan batasan akses, batasan akses memiliki prioritas.
