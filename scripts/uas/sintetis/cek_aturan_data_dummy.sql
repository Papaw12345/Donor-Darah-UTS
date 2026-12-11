-- Cek kepatuhan data dummy OLTP terhadap aturan aplikasi. Jalankan di database SALINAN, bukan udd_g2_test.
-- Membuat tabel bantu zz_don* dan menghapusnya di akhir. Semua nilai n harus 0 kecuali baris berisi 'berhasil_total', A1b, A3b, A3c (informasi).
DROP TABLE IF EXISTS zz_don, zz_don2, zz_don3, zz_don4;
CREATE TABLE zz_don AS
 SELECT p.id_pendonor, p.id_pemesanan, DATE(y.waktu_pengambilan) tgl, y.volume_ml, d.jenis_kelamin, y.id_penyumbangan
 FROM penyumbangan y JOIN seleksi_donor s USING(id_seleksi) JOIN pemesanan_donor p USING(id_pemesanan) JOIN pendonor d USING(id_pendonor)
 WHERE y.hasil_penyumbangan='BERHASIL';
CREATE TABLE zz_don2 AS SELECT * FROM zz_don;
CREATE TABLE zz_don3 AS SELECT * FROM zz_don;
CREATE TABLE zz_don4 AS SELECT * FROM zz_don;
SELECT 'berhasil_total' k, COUNT(*) n FROM zz_don
UNION ALL SELECT 'A1 jarak antar donor berhasil < 2 bulan', COUNT(*) FROM zz_don a JOIN zz_don2 b ON a.id_pendonor=b.id_pendonor AND b.tgl>a.tgl AND b.tgl < DATE_ADD(a.tgl, INTERVAL 2 MONTH)
UNION ALL SELECT 'A1b jarak terpendek (hari) antar donor berhasil', MIN(DATEDIFF(b.tgl,a.tgl)) FROM zz_don3 a JOIN zz_don4 b ON a.id_pendonor=b.id_pendonor AND b.tgl>a.tgl AND NOT EXISTS (SELECT 1 FROM zz_don c WHERE c.id_pendonor=a.id_pendonor AND c.tgl>a.tgl AND c.tgl<b.tgl)
UNION ALL SELECT 'A2 pendonor-tahun melebihi batas 6 (L) / 4 (P)', COUNT(*) FROM (SELECT id_pendonor, YEAR(tgl) th, MAX(jenis_kelamin) jk, COUNT(*) c FROM zz_don GROUP BY 1,2) x WHERE c > IF(jk='LAKI_LAKI',6,4)
UNION ALL SELECT 'A3 pendaftaran dibuat saat usia < 17 tahun', COUNT(*) FROM pemesanan_donor p JOIN pendonor d USING(id_pendonor) JOIN jadwal_pelayanan j USING(id_jadwal) WHERE DATE_ADD(d.tanggal_lahir, INTERVAL 17 YEAR) > j.tanggal
UNION ALL SELECT 'A3b usia termuda saat daftar (tahun)', MIN(TIMESTAMPDIFF(YEAR,d.tanggal_lahir,j.tanggal)) FROM pemesanan_donor p JOIN pendonor d USING(id_pendonor) JOIN jadwal_pelayanan j USING(id_jadwal)
UNION ALL SELECT 'A3c usia tertua saat daftar (tahun)', MAX(TIMESTAMPDIFF(YEAR,d.tanggal_lahir,j.tanggal)) FROM pemesanan_donor p JOIN pendonor d USING(id_pendonor) JOIN jadwal_pelayanan j USING(id_jadwal)
UNION ALL SELECT 'A4 daftar lagi setelah DITOLAK permanen', COUNT(*) FROM seleksi_donor s JOIN pemesanan_donor p1 USING(id_pemesanan) JOIN jadwal_pelayanan j1 ON j1.id_jadwal=p1.id_jadwal JOIN pemesanan_donor p2 ON p2.id_pendonor=p1.id_pendonor JOIN jadwal_pelayanan j2 ON j2.id_jadwal=p2.id_jadwal WHERE s.keputusan_seleksi='DITOLAK' AND j2.tanggal>j1.tanggal
UNION ALL SELECT 'A5 pendaftaran jarak < 2 bulan dari donor berhasil sebelumnya', COUNT(*) FROM pemesanan_donor p JOIN jadwal_pelayanan j USING(id_jadwal) JOIN zz_don a ON a.id_pendonor=p.id_pendonor AND a.id_pemesanan<>p.id_pemesanan AND a.tgl<=j.tanggal AND DATE_ADD(a.tgl, INTERVAL 2 MONTH)>j.tanggal
UNION ALL SELECT 'A6 LAYAK tapi ada kriteria objektif tak terpenuhi', COUNT(*) FROM seleksi_donor s JOIN pemesanan_donor p USING(id_pemesanan) JOIN pendonor d USING(id_pendonor) WHERE s.keputusan_seleksi='LAYAK' AND NOT (s.berat_badan>=45 AND s.tekanan_sistolik BETWEEN 90 AND 160 AND s.tekanan_diastolik BETWEEN 60 AND 100 AND s.tekanan_sistolik-s.tekanan_diastolik>20 AND s.denyut_nadi BETWEEN 50 AND 100 AND s.suhu_tubuh BETWEEN 36.5 AND 37.5 AND s.kadar_hb BETWEEN 12.5 AND 17)
UNION ALL SELECT 'A7 TIDAK LAYAK padahal semua kriteria objektif terpenuhi (ditunda/ditolak)', COUNT(*) FROM seleksi_donor s WHERE s.keputusan_seleksi<>'LAYAK' AND s.berat_badan>=45 AND s.tekanan_sistolik BETWEEN 90 AND 160 AND s.tekanan_diastolik BETWEEN 60 AND 100 AND s.tekanan_sistolik-s.tekanan_diastolik>20 AND s.denyut_nadi BETWEEN 50 AND 100 AND s.suhu_tubuh BETWEEN 36.5 AND 37.5 AND s.kadar_hb BETWEEN 12.5 AND 17
UNION ALL SELECT 'A8 volume 450 mL dengan berat < 55 kg', COUNT(*) FROM penyumbangan y JOIN seleksi_donor s USING(id_seleksi) WHERE y.volume_ml>=450 AND s.berat_badan<55
UNION ALL SELECT 'A8b volume selain 350 / 450', COUNT(*) FROM penyumbangan WHERE volume_ml NOT IN (350,450)
UNION ALL SELECT 'A9 donor tgl pengambilan beda hari dengan jadwal', COUNT(*) FROM penyumbangan y JOIN seleksi_donor s USING(id_seleksi) JOIN pemesanan_donor p USING(id_pemesanan) JOIN jadwal_pelayanan j USING(id_jadwal) WHERE DATE(y.waktu_pengambilan)<>j.tanggal
UNION ALL SELECT 'A10 dua pendaftaran aktif pendonor sama di jadwal sama', COUNT(*) FROM (SELECT id_pendonor,id_jadwal FROM pemesanan_donor WHERE status_pemesanan NOT IN ('DIBATALKAN') GROUP BY 1,2 HAVING COUNT(*)>1) x
UNION ALL SELECT 'A11 jadwal melebihi kapasitas', COUNT(*) FROM (SELECT j.id_jadwal FROM jadwal_pelayanan j JOIN pemesanan_donor p USING(id_jadwal) WHERE p.status_pemesanan<>'DIBATALKAN' GROUP BY j.id_jadwal,j.kapasitas HAVING COUNT(*)>j.kapasitas) x;
DROP TABLE IF EXISTS zz_don, zz_don2, zz_don3, zz_don4;
