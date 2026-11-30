-- Verifikasi aturan bisnis data sintetis pada OLTP udd_g2_test (READ-ONLY, hanya SELECT). Setiap baris = jumlah pelanggaran; harus 0.
-- Basis: penyumbangan BERHASIL, tanggal jadwal (docs/04_BUSINESS_RULES.md bagian Phase 7D, baris 462-467).
WITH b AS (
  SELECT p.id_pendonor, pd.jenis_kelamin, j.tanggal
  FROM penyumbangan s JOIN seleksi_donor sd ON sd.id_seleksi = s.id_seleksi
  JOIN pemesanan_donor p ON p.id_pemesanan = sd.id_pemesanan
  JOIN jadwal_pelayanan j ON j.id_jadwal = p.id_jadwal
  JOIN pendonor pd ON pd.id_pendonor = p.id_pendonor
  WHERE s.hasil_penyumbangan = 'BERHASIL'),
urut AS (SELECT id_pendonor, tanggal, LAG(tanggal) OVER (PARTITION BY id_pendonor ORDER BY tanggal) sebelumnya FROM b)
SELECT 'R1 interval < 2 bulan kalender antar donor BERHASIL' cek, COUNT(*) pelanggaran FROM urut WHERE sebelumnya IS NOT NULL AND tanggal < DATE_ADD(sebelumnya, INTERVAL 2 MONTH)
UNION ALL
SELECT 'R2 frekuensi tahunan > 6 (L) / > 4 (P)', COUNT(*) FROM (SELECT id_pendonor, jenis_kelamin, YEAR(tanggal) th, COUNT(*) n FROM b GROUP BY 1,2,3) x
  WHERE (jenis_kelamin = 'LAKI_LAKI' AND n > 6) OR (jenis_kelamin = 'PEREMPUAN' AND n > 4)
UNION ALL
SELECT 'R3 usia < 17 tahun pada tanggal jadwal', COUNT(*) FROM pemesanan_donor p JOIN pendonor pd USING (id_pendonor) JOIN jadwal_pelayanan j USING (id_jadwal)
  WHERE TIMESTAMPDIFF(YEAR, pd.tanggal_lahir, j.tanggal) < 17
UNION ALL
SELECT 'R4 pemesanan dibuat setelah jadwal berakhir', COUNT(*) FROM pemesanan_donor p JOIN jadwal_pelayanan j USING (id_jadwal)
  WHERE p.waktu_pemesanan > TIMESTAMP(j.tanggal, j.jam_selesai)
UNION ALL
SELECT 'R5 check-in di luar jam_mulai..jam_selesai tanggal jadwal', COUNT(*) FROM pemesanan_donor p JOIN jadwal_pelayanan j USING (id_jadwal)
  WHERE p.waktu_checkin IS NOT NULL AND (p.waktu_checkin < TIMESTAMP(j.tanggal, j.jam_mulai) OR p.waktu_checkin > TIMESTAMP(j.tanggal, j.jam_selesai))
UNION ALL
SELECT 'R6 kuesioner diisi setelah check-in', COUNT(*) FROM kuesioner_pradonasi k JOIN pemesanan_donor p USING (id_pemesanan)
  WHERE p.waktu_checkin IS NOT NULL AND k.waktu_pengisian > p.waktu_checkin
UNION ALL
SELECT 'R7 seleksi tanpa check-in atau sebelum check-in', COUNT(*) FROM seleksi_donor sd JOIN pemesanan_donor p USING (id_pemesanan)
  WHERE p.waktu_checkin IS NULL OR sd.waktu_seleksi < p.waktu_checkin
UNION ALL
SELECT 'R8 penyumbangan sebelum seleksi', COUNT(*) FROM penyumbangan s JOIN seleksi_donor sd USING (id_seleksi) WHERE s.waktu_pengambilan < sd.waktu_seleksi
UNION ALL
SELECT 'R9 penyumbangan dari seleksi bukan LAYAK', COUNT(*) FROM penyumbangan s JOIN seleksi_donor sd USING (id_seleksi) WHERE sd.keputusan_seleksi <> 'LAYAK'
UNION ALL
SELECT 'R10 seleksi LAYAK tanpa penyumbangan', COUNT(*) FROM seleksi_donor sd LEFT JOIN penyumbangan s USING (id_seleksi) WHERE sd.keputusan_seleksi = 'LAYAK' AND s.id_penyumbangan IS NULL
UNION ALL
SELECT 'R11 seleksi pada pemesanan selain SELESAI', COUNT(*) FROM seleksi_donor sd JOIN pemesanan_donor p USING (id_pemesanan) WHERE p.status_pemesanan <> 'SELESAI'
UNION ALL
SELECT 'R12 unit dari penyumbangan GAGAL', COUNT(*) FROM unit_komponen_darah u JOIN penyumbangan s USING (id_penyumbangan) WHERE s.hasil_penyumbangan <> 'BERHASIL'
UNION ALL
SELECT 'R13 golongan unit berbeda dari golongan pendonor', COUNT(*) FROM unit_komponen_darah u JOIN penyumbangan s USING (id_penyumbangan)
  JOIN seleksi_donor sd USING (id_seleksi) JOIN pemesanan_donor p USING (id_pemesanan) JOIN pendonor pd USING (id_pendonor)
  WHERE u.id_golongan_darah <> pd.id_golongan_darah
UNION ALL
SELECT 'R14 unit kedaluwarsa <= tanggal pembuatan, atau dibuat sebelum pengambilan', COUNT(*) FROM unit_komponen_darah u JOIN penyumbangan s USING (id_penyumbangan)
  WHERE u.tanggal_kedaluwarsa <= u.tanggal_pembuatan OR u.tanggal_pembuatan < DATE(s.waktu_pengambilan)
UNION ALL
SELECT 'R15 unit didistribusikan tanpa pelulusan / sebelum pelulusan', COUNT(*) FROM unit_komponen_darah
  WHERE status_unit = 'DIDISTRIBUSIKAN' AND (waktu_pelulusan IS NULL OR waktu_distribusi IS NULL OR waktu_distribusi < waktu_pelulusan)
UNION ALL
SELECT 'R16 penyumbangan BERHASIL tanpa unit', COUNT(*) FROM penyumbangan s LEFT JOIN unit_komponen_darah u USING (id_penyumbangan) WHERE s.hasil_penyumbangan = 'BERHASIL' AND u.id_unit IS NULL
UNION ALL
SELECT 'F1 pemesanan -> pendonor/jadwal yatim', COUNT(*) FROM pemesanan_donor p LEFT JOIN pendonor pd USING (id_pendonor) LEFT JOIN jadwal_pelayanan j USING (id_jadwal) WHERE pd.id_pendonor IS NULL OR j.id_jadwal IS NULL
UNION ALL
SELECT 'F2 kuesioner/seleksi -> pemesanan yatim', (SELECT COUNT(*) FROM kuesioner_pradonasi k LEFT JOIN pemesanan_donor p USING (id_pemesanan) WHERE p.id_pemesanan IS NULL)
  + (SELECT COUNT(*) FROM seleksi_donor s LEFT JOIN pemesanan_donor p USING (id_pemesanan) WHERE p.id_pemesanan IS NULL)
UNION ALL
SELECT 'F3 penyumbangan -> seleksi / unit -> penyumbangan yatim', (SELECT COUNT(*) FROM penyumbangan s LEFT JOIN seleksi_donor sd USING (id_seleksi) WHERE sd.id_seleksi IS NULL)
  + (SELECT COUNT(*) FROM unit_komponen_darah u LEFT JOIN penyumbangan s USING (id_penyumbangan) WHERE s.id_penyumbangan IS NULL)
UNION ALL
SELECT 'F4 pendonor domisili/pemesanan snapshot tidak ada di wilayah_administrasi', (SELECT COUNT(*) FROM pendonor pd LEFT JOIN wilayah_administrasi w ON w.kode = pd.kode_kelurahan WHERE pd.kode_kelurahan IS NOT NULL AND w.kode IS NULL)
  + (SELECT COUNT(*) FROM pemesanan_donor p LEFT JOIN wilayah_administrasi w ON w.kode = p.kode_kelurahan_saat_pesan WHERE p.kode_kelurahan_saat_pesan IS NOT NULL AND w.kode IS NULL);
