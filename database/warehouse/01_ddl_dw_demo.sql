-- DW DEMO (DATA SINTETIS/DEMO) — J3 + revisi 1 (E1/E2) + revisi 2 (E3 hash) + revisi 3 (cakupan wilayah).
-- Hanya untuk instance TEST 127.0.0.1:3307. Revisi 4 (A1): fact_penyumbangan diganti fact_unit_darah; F1 + penyebab tidak lolos seleksi.
-- Tiap fact tepat 3 dimensi: F1 waktu/wilayah/profil, F2 waktu/komponen/golongan, F3 waktu/komponen/golongan.
-- Idempoten untuk penyiapan ulang: DROP lalu CREATE skema DEMO (tidak menyentuh udd_g2_test / database lain).
DROP DATABASE IF EXISTS udd_dw_demo;
DROP DATABASE IF EXISTS udd_dw_demo_kunci;
CREATE DATABASE udd_dw_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE udd_dw_demo_kunci CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE udd_dw_demo;

CREATE TABLE dim_waktu (
  sk_waktu INT PRIMARY KEY, tanggal DATE NOT NULL UNIQUE,
  tahun SMALLINT NOT NULL, kuartal CHAR(2) NOT NULL, kuartal_no TINYINT NOT NULL, bulan_no TINYINT NOT NULL,
  bulan_nama VARCHAR(12) NOT NULL);

CREATE TABLE dim_wilayah (
  sk_wilayah INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kode_kelurahan VARCHAR(13) NULL UNIQUE,
  jenis_anggota ENUM('NORMAL','TIDAK_TERPETAKAN') NOT NULL DEFAULT 'NORMAL',
  kelurahan VARCHAR(100) NOT NULL, kode_kecamatan VARCHAR(8) NULL, kecamatan VARCHAR(100) NOT NULL,
  kode_kabkota VARCHAR(5) NULL, kabkota VARCHAR(100) NOT NULL, kode_provinsi VARCHAR(2) NULL, provinsi VARCHAR(100) NOT NULL,
  cakupan_analitik ENUM('KOTA_FOKUS','LUAR_KOTA_FOKUS','BELUM_TERPETAKAN') NOT NULL,
  urut_cakupan TINYINT NOT NULL,
  sumber_data VARCHAR(60) NOT NULL,
  kunci_natural VARCHAR(16) GENERATED ALWAYS AS (IFNULL(kode_kelurahan,'TIDAK_TERPETAKAN')) STORED,
  UNIQUE KEY uq_kunci_natural (kunci_natural),
  CONSTRAINT ck_wilayah_unknown CHECK ((jenis_anggota = 'TIDAK_TERPETAKAN') = (kode_kelurahan IS NULL)),
  KEY ix_wil_kab (kode_kabkota), KEY ix_wil_kec (kode_kecamatan));
-- kode_kecamatan/kabkota/provinsi '-1' (bukan NULL) agar level OLAP anggota tidak terpetakan bernama 'Belum terpetakan', bukan #null
INSERT INTO dim_wilayah (sk_wilayah, kode_kelurahan, jenis_anggota, kelurahan, kode_kecamatan, kecamatan, kode_kabkota, kabkota, kode_provinsi, provinsi, cakupan_analitik, urut_cakupan, sumber_data)
VALUES (-1, NULL, 'TIDAK_TERPETAKAN', 'Belum terpetakan', '-1', 'Belum terpetakan', '-1', 'Belum terpetakan', '-1', 'Belum terpetakan', 'BELUM_TERPETAKAN', 3, 'DW');

CREATE TABLE dim_profil (sk_profil INT PRIMARY KEY, kelompok_lebar VARCHAR(8) NOT NULL, urut_lebar TINYINT NOT NULL,
  kelompok_5 VARCHAR(8) NOT NULL, urut_5 TINYINT NOT NULL, jenis_kelamin VARCHAR(12) NOT NULL, UNIQUE (kelompok_5, jenis_kelamin));
CREATE TABLE dim_golongan (sk_golongan INT PRIMARY KEY, id_golongan_darah INT NOT NULL UNIQUE, abo VARCHAR(3) NOT NULL,
  rhesus VARCHAR(8) NOT NULL, label VARCHAR(4) NOT NULL, urut_label TINYINT NOT NULL);
CREATE TABLE dim_komponen (sk_komponen INT PRIMARY KEY, id_jenis_komponen INT NOT NULL UNIQUE, kode_komponen VARCHAR(10) NOT NULL,
  nama_komponen VARCHAR(100) NOT NULL);

CREATE TABLE fact_pelayanan_donor (
  id_pemesanan BIGINT PRIMARY KEY,
  sk_waktu INT NOT NULL, sk_wilayah INT NOT NULL, sk_profil INT NOT NULL,
  kunci_pendonor CHAR(36) NOT NULL,
  status_pemesanan VARCHAR(24) NOT NULL, status_final TINYINT NOT NULL,
  jumlah_pemesanan TINYINT NOT NULL, dibatalkan TINYINT NOT NULL, tidak_hadir TINYINT NOT NULL,
  dihentikan_praseleksi TINYINT NOT NULL, ditahan_tinjauan TINYINT NOT NULL,
  checkin TINYINT NOT NULL, diseleksi TINYINT NOT NULL, seleksi_layak TINYINT NOT NULL,
  penyumbangan_berhasil TINYINT NOT NULL, penyumbangan_gagal TINYINT NOT NULL, volume_ml_berhasil INT NOT NULL,
  -- penyebab tidak lolos seleksi (Permenkes 91/2015 Lampiran hlm. 53 butir F), diturunkan ETL dari hasil pemeriksaan
  seleksi_ditunda TINYINT NOT NULL, seleksi_ditolak TINYINT NOT NULL,
  sebab_hb TINYINT NOT NULL, sebab_tekanan_darah TINYINT NOT NULL, sebab_berat_badan TINYINT NOT NULL, sebab_lain TINYINT NOT NULL,
  hash_baris CHAR(64) NOT NULL,
  KEY (sk_waktu), KEY (sk_wilayah), KEY (sk_profil),
  FOREIGN KEY (sk_waktu) REFERENCES dim_waktu(sk_waktu), FOREIGN KEY (sk_wilayah) REFERENCES dim_wilayah(sk_wilayah),
  FOREIGN KEY (sk_profil) REFERENCES dim_profil(sk_profil));

-- F2: grain 1 unit komponen darah; waktu = tanggal pembuatan unit. Status dinilai pada tanggal_acuan (tanggal data diperbarui).
-- Tepat satu dari lima status bernilai 1 per baris: menunggu_pelulusan, ditolak_pelulusan, didistribusikan, kedaluwarsa, tersedia.
CREATE TABLE fact_unit_darah (
  id_unit BIGINT PRIMARY KEY, sk_waktu INT NOT NULL, sk_komponen INT NOT NULL, sk_golongan INT NOT NULL,
  status_unit VARCHAR(24) NOT NULL, tanggal_acuan DATE NOT NULL,
  jumlah_unit TINYINT NOT NULL, menunggu_pelulusan TINYINT NOT NULL, lulus_pelulusan TINYINT NOT NULL, ditolak_pelulusan TINYINT NOT NULL,
  didistribusikan TINYINT NOT NULL, kedaluwarsa TINYINT NOT NULL, tersedia TINYINT NOT NULL,
  hari_sampai_distribusi INT NULL,
  kunci_pendonor CHAR(36) NOT NULL, -- A12: pseudonim untuk jumlah orang per golongan, bukan dimensi
  KEY (sk_waktu), KEY (sk_komponen), KEY (sk_golongan),
  CHECK (menunggu_pelulusan + ditolak_pelulusan + didistribusikan + kedaluwarsa + tersedia = 1),
  FOREIGN KEY (sk_waktu) REFERENCES dim_waktu(sk_waktu), FOREIGN KEY (sk_komponen) REFERENCES dim_komponen(sk_komponen),
  FOREIGN KEY (sk_golongan) REFERENCES dim_golongan(sk_golongan));

CREATE TABLE fact_persediaan_harian (
  sk_waktu INT NOT NULL, sk_komponen INT NOT NULL, sk_golongan INT NOT NULL,
  stok_efektif INT NOT NULL, jumlah_minimum INT NULL, flag_rendah TINYINT NULL, sk_waktu_rendah INT NULL, tanpa_ambang TINYINT NOT NULL,
  jenis_baris VARCHAR(20) NOT NULL, waktu_observasi DATETIME NOT NULL,
  stok_terekam INT NULL, stok_rekonstruksi INT NULL, is_terekam TINYINT NOT NULL, is_rekonstruksi TINYINT NOT NULL,
  PRIMARY KEY (sk_waktu, sk_komponen, sk_golongan),
  CHECK (jenis_baris IN ('SNAPSHOT_TEREKAM','REKONSTRUKSI_MODEL')),
  FOREIGN KEY (sk_waktu) REFERENCES dim_waktu(sk_waktu), FOREIGN KEY (sk_komponen) REFERENCES dim_komponen(sk_komponen),
  FOREIGN KEY (sk_golongan) REFERENCES dim_golongan(sk_golongan));

-- Tabel kontrol (bukan fakta/dimensi)
CREATE TABLE etl_run (id BIGINT AUTO_INCREMENT PRIMARY KEY, job VARCHAR(60) NOT NULL, selesai DATETIME NOT NULL, status VARCHAR(12) NOT NULL,
  n_f1 INT NOT NULL, n_f2 INT NOT NULL, n_f3 INT NOT NULL, catatan VARCHAR(255) NOT NULL);
CREATE TABLE etl_parameter (nama VARCHAR(40) PRIMARY KEY, nilai VARCHAR(40) NOT NULL, keterangan VARCHAR(200) NOT NULL);
INSERT INTO etl_parameter VALUES
 ('kode_kabkota_fokus', '35.78', 'KANDIDAT fokus analitik Kota Surabaya; belum keputusan resmi pemilik (K-W1)'),
 ('f3_awal', '2024-01-01', 'awal rekonstruksi F3 (REKONSTRUKSI_MODEL)'),
 ('f3_akhir', '2026-12-07', 'akhir rekonstruksi F3; tidak ada SNAPSHOT_TEREKAM pada demo'),
 ('tgl_acuan', '2026-12-07', 'tanggal acuan status unit F2 (kedaluwarsa = TERSEDIA dan tanggal_kedaluwarsa < tanggal ini)');

USE udd_dw_demo_kunci;
CREATE TABLE peta_pendonor (id_pendonor BIGINT PRIMARY KEY, kunci_pendonor CHAR(36) NOT NULL UNIQUE, dibuat_pada DATETIME NOT NULL);
