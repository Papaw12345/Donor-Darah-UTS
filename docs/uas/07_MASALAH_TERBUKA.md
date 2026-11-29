# Masalah terbuka dan keputusan pemilik (diperbarui 29 November 2026, 23.30 WIB)

| No | Hal | Status | Yang dibutuhkan |
|---|---|---|---|
| 1 | Screenshot Schema Workbench final | **SELESAI** 30-11-2026 00.15: WF01-WF07 di `docs/uas/evidence/workbench_final/` (WF07 = A 70, AB 21, B 57, O 100). Catatan lama: Nama Schema sudah diganti dan diuji (MDX identik); kueri WF07 diuji pada engine 3.14; helper tangkap layar terbukti bekerja pada jendela Workbench. Screenshot lama W01-W06 tidak dipakai | sesi GUI pemilik sesuai `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\integrasi_final\PANDUAN_SESI_GUI_FINAL.md` |
| 2 | Screenshot Spoon final | **SELESAI** 30-11-2026 00.09: SF01-SF16, SF18, SF19 di `docs/uas/evidence/spoon_final/`; SF17 sengaja tidak diambil (alasan di `GUI_FINAL_MANIFEST.md`). Catatan lama: Arsip S01-S32 (29-11-2026, lokasi lama, isi `.ktr` identik) hanya cadangan | sesi GUI yang sama |
| 3 | `databaseMeta.xml` Schema Workbench menyimpan sandi pembaca dalam obfuskasi yang dapat dibalik | skrip siap: `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\backup\workbench_bersihkan_sandi.ps1` (default dry-run; hanya mengosongkan elemen `password`) | izin menjalankan dengan `-Terapkan` (sebaiknya sesudah sesi GUI) |
| 4 | Rotasi sandi `udd_dw_reader` | tidak wajib: akun SELECT-only, hanya 127.0.0.1, instance TEST, data sintetis | opsional sesudah butir 3 |
| 5 | Urutan golongan teks (A, AB, B, O; NEGATIF sebelum POSITIF) di 4 halaman petugas | teruji (RED/GREEN, mutasi); mengubah tampilan di MySQL operasional | persetujuan pemilik saat review merge |
| 6 | 9 pesan UTS yang memakai kata "pemesanan" | tidak ada yang tampil ke pendonor; tidak diubah | - |
| 7 | Branch dan commit | 7 commit lokal selesai (`63bb742` ... `ed9515b`). Perubahan berikutnya (perbaikan test generator, pengaman koneksi test, skrip migration berpengaman, bukti regresi worktree, koreksi dokumen) **belum di-commit** karena sistem izin tool menolak `git add` untuk Claude | pemilik menjalankan `C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\integrasi_final\commit_final.ps1` |
| 8 | Migration G2 ke database operasional 3306 | belum; hanya diuji pada salinan skema di TEST | keputusan terpisah; backup oleh pemilik sebelum `php artisan migrate` |
| 9 | Suite MySQL dengan `.env` operasional | sekarang ditolak oleh pengaman `tests/TestCase.php` sebelum reset database (diuji) | jalankan suite MySQL hanya dengan `.env` TEST |
| 10 | Storage Sense Windows aktif | runtime sudah dipindah ke lokasi permanen | folder Temp lama dihapus hanya dengan izin terpisah |
| 11 | Keterbatasan isi | F2 arus unit belum dibuat; data sintetis; persediaan historis direkonstruksi; JPivot tanpa penyamaran sel kecil; Kota Surabaya parameter kandidat | dicatat di dokumen utama Bab 14 |
