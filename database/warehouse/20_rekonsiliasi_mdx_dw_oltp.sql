-- Rekonsiliasi KPI: SQL DW (udd_dw_demo) dan SQL OLTP independen (udd_g2_test) untuk nilai yang sama dengan MDX uji_demo.mdx.
-- Setiap baris: kpi | nilai_dw | nilai_oltp. Nilai MDX dibandingkan di laporan (D1..D10).
SELECT 'D1 jumlah pemesanan' kpi, (SELECT SUM(jumlah_pendaftaran) FROM udd_dw_demo.fact_pelayanan_donor) dw, (SELECT COUNT(*) FROM udd_g2_test.pemesanan_donor) oltp
UNION ALL SELECT 'D1 pendonor unik memesan', (SELECT COUNT(DISTINCT kunci_pendonor) FROM udd_dw_demo.fact_pelayanan_donor), (SELECT COUNT(DISTINCT id_pendonor) FROM udd_g2_test.pemesanan_donor)
UNION ALL SELECT 'D1 penyumbangan berhasil', (SELECT SUM(penyumbangan_berhasil) FROM udd_dw_demo.fact_pelayanan_donor), (SELECT COUNT(*) FROM udd_g2_test.penyumbangan WHERE hasil_penyumbangan='BERHASIL')
UNION ALL SELECT 'D1 volume mL', (SELECT SUM(volume_ml_berhasil) FROM udd_dw_demo.fact_pelayanan_donor), (SELECT SUM(volume_ml) FROM udd_g2_test.penyumbangan WHERE hasil_penyumbangan='BERHASIL')
UNION ALL SELECT 'D2 pemesanan KOTA_FOKUS', (SELECT SUM(f.jumlah_pendaftaran) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_wilayah w USING(sk_wilayah) WHERE w.cakupan_analitik='KOTA_FOKUS'),
  (SELECT COUNT(*) FROM udd_g2_test.pemesanan_donor WHERE kode_kelurahan_saat_pesan LIKE '35.78.%')
UNION ALL SELECT 'D2 pemesanan LUAR_KOTA_FOKUS', (SELECT SUM(f.jumlah_pendaftaran) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_wilayah w USING(sk_wilayah) WHERE w.cakupan_analitik='LUAR_KOTA_FOKUS'),
  (SELECT COUNT(*) FROM udd_g2_test.pemesanan_donor WHERE kode_kelurahan_saat_pesan IS NOT NULL AND kode_kelurahan_saat_pesan NOT LIKE '35.78.%')
UNION ALL SELECT 'D2 pemesanan BELUM_TERPETAKAN', (SELECT SUM(f.jumlah_pendaftaran) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_wilayah w USING(sk_wilayah) WHERE w.cakupan_analitik='BELUM_TERPETAKAN'),
  (SELECT COUNT(*) FROM udd_g2_test.pemesanan_donor WHERE kode_kelurahan_saat_pesan IS NULL)
UNION ALL SELECT 'D2 pendonor unik KOTA_FOKUS', (SELECT COUNT(DISTINCT f.kunci_pendonor) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_wilayah w USING(sk_wilayah) WHERE w.cakupan_analitik='KOTA_FOKUS'),
  (SELECT COUNT(DISTINCT id_pendonor) FROM udd_g2_test.pemesanan_donor WHERE kode_kelurahan_saat_pesan LIKE '35.78.%')
UNION ALL SELECT 'D3 pemesanan kec. Rungkut (35.78.03)', (SELECT SUM(f.jumlah_pendaftaran) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_wilayah w USING(sk_wilayah) WHERE w.kecamatan='Rungkut' AND w.kode_kabkota='35.78'),
  (SELECT COUNT(*) FROM udd_g2_test.pemesanan_donor p JOIN udd_g2_test.wilayah_administrasi kel ON kel.kode=p.kode_kelurahan_saat_pesan JOIN udd_g2_test.wilayah_administrasi kec ON kec.kode=kel.kode_induk WHERE kec.nama='Rungkut' AND kec.kode_induk='35.78')
UNION ALL SELECT 'D4 pemesanan 2025', (SELECT SUM(f.jumlah_pendaftaran) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_waktu t USING(sk_waktu) WHERE t.tahun=2025),
  (SELECT COUNT(*) FROM udd_g2_test.pemesanan_donor p JOIN udd_g2_test.jadwal_pelayanan j USING(id_jadwal) WHERE YEAR(j.tanggal)=2025)
UNION ALL SELECT 'D4 pendonor unik memesan 2025', (SELECT COUNT(DISTINCT f.kunci_pendonor) FROM udd_dw_demo.fact_pelayanan_donor f JOIN udd_dw_demo.dim_waktu t USING(sk_waktu) WHERE t.tahun=2025),
  (SELECT COUNT(DISTINCT p.id_pendonor) FROM udd_g2_test.pemesanan_donor p JOIN udd_g2_test.jadwal_pelayanan j USING(id_jadwal) WHERE YEAR(j.tanggal)=2025)
UNION ALL SELECT 'D6 unit TC dibuat 2025', (SELECT SUM(f.jumlah_unit) FROM udd_dw_demo.fact_unit_darah f JOIN udd_dw_demo.dim_komponen k USING(sk_komponen) JOIN udd_dw_demo.dim_waktu t USING(sk_waktu) WHERE k.kode_komponen='TC' AND t.tahun=2025),
  (SELECT COUNT(*) FROM udd_g2_test.unit_komponen_darah u JOIN udd_g2_test.jenis_komponen_darah k USING(id_jenis_komponen) WHERE k.kode_komponen='TC' AND YEAR(u.tanggal_pembuatan)=2025)
UNION ALL SELECT 'D6 unit TC didistribusikan 2025', (SELECT SUM(f.didistribusikan) FROM udd_dw_demo.fact_unit_darah f JOIN udd_dw_demo.dim_komponen k USING(sk_komponen) JOIN udd_dw_demo.dim_waktu t USING(sk_waktu) WHERE k.kode_komponen='TC' AND t.tahun=2025),
  (SELECT COUNT(*) FROM udd_g2_test.unit_komponen_darah u JOIN udd_g2_test.jenis_komponen_darah k USING(id_jenis_komponen) WHERE k.kode_komponen='TC' AND YEAR(u.tanggal_pembuatan)=2025 AND u.status_unit='DIDISTRIBUSIKAN')
UNION ALL SELECT 'D6 unit TC kedaluwarsa 2025', (SELECT SUM(f.kedaluwarsa) FROM udd_dw_demo.fact_unit_darah f JOIN udd_dw_demo.dim_komponen k USING(sk_komponen) JOIN udd_dw_demo.dim_waktu t USING(sk_waktu) WHERE k.kode_komponen='TC' AND t.tahun=2025),
  (SELECT COUNT(*) FROM udd_g2_test.unit_komponen_darah u JOIN udd_g2_test.jenis_komponen_darah k USING(id_jenis_komponen) WHERE k.kode_komponen='TC' AND YEAR(u.tanggal_pembuatan)=2025 AND u.status_unit='TERSEDIA' AND u.tanggal_kedaluwarsa < (SELECT nilai FROM udd_dw_demo.etl_parameter WHERE nama='tgl_acuan'))
UNION ALL SELECT 'D7 unit TC gol O kedaluwarsa', (SELECT SUM(f.kedaluwarsa) FROM udd_dw_demo.fact_unit_darah f JOIN udd_dw_demo.dim_komponen k USING(sk_komponen) JOIN udd_dw_demo.dim_waktu t USING(sk_waktu) JOIN udd_dw_demo.dim_golongan g USING(sk_golongan) WHERE k.kode_komponen='TC' AND g.abo='O'),
  (SELECT COUNT(*) FROM udd_g2_test.unit_komponen_darah u JOIN udd_g2_test.jenis_komponen_darah k USING(id_jenis_komponen) JOIN udd_g2_test.golongan_darah g USING(id_golongan_darah) WHERE k.kode_komponen='TC' AND g.abo='O' AND u.status_unit='TERSEDIA' AND u.tanggal_kedaluwarsa < (SELECT nilai FROM udd_dw_demo.etl_parameter WHERE nama='tgl_acuan'))
UNION ALL SELECT 'D13 seleksi ditunda karena Hb', (SELECT SUM(sebab_hb) FROM udd_dw_demo.fact_pelayanan_donor),
  (SELECT COUNT(*) FROM udd_g2_test.seleksi_donor WHERE keputusan_seleksi='DITUNDA' AND (kadar_hb < 12.5 OR kadar_hb > 17))
UNION ALL SELECT 'D9 stok FFP 2026-10-31', (SELECT SUM(f.stok_efektif) FROM udd_dw_demo.fact_persediaan_harian f JOIN udd_dw_demo.dim_komponen k USING(sk_komponen) WHERE k.kode_komponen='FFP' AND f.sk_waktu=20261031),
  (SELECT COUNT(*) FROM udd_g2_test.unit_komponen_darah u JOIN udd_g2_test.jenis_komponen_darah k USING(id_jenis_komponen) WHERE k.kode_komponen='FFP' AND u.status_unit IN ('TERSEDIA','DIDISTRIBUSIKAN')
    AND u.waktu_pelulusan <= '2026-10-31 23:59:59' AND DATE(u.waktu_pelulusan) <= u.tanggal_kedaluwarsa AND (u.waktu_distribusi IS NULL OR u.waktu_distribusi > '2026-10-31 23:59:59') AND u.tanggal_kedaluwarsa >= '2026-10-31')
UNION ALL SELECT 'D8 rata-rata stok harian FFP Okt 2026 x10', (SELECT ROUND(SUM(f.stok_efektif)/COUNT(DISTINCT f.sk_waktu)*10) FROM udd_dw_demo.fact_persediaan_harian f JOIN udd_dw_demo.dim_komponen k USING(sk_komponen) WHERE k.kode_komponen='FFP' AND f.sk_waktu BETWEEN 20261001 AND 20261031), NULL
UNION ALL SELECT 'D10 kombinasi-hari rendah Okt 2026', (SELECT SUM(flag_rendah) FROM udd_dw_demo.fact_persediaan_harian WHERE sk_waktu BETWEEN 20261001 AND 20261031), NULL
UNION ALL SELECT 'D10 tanggal bermasalah Okt 2026', (SELECT COUNT(DISTINCT sk_waktu_rendah) FROM udd_dw_demo.fact_persediaan_harian WHERE sk_waktu BETWEEN 20261001 AND 20261031), NULL;
