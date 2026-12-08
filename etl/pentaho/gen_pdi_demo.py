"""Generator berkas PDI (.ktr/.kjb) untuk DW DEMO UDD (DATA SINTETIS/DEMO). Tidak ada kredensial di berkas:
koneksi DW_DEMO memakai variabel ${DEMO_*} dari kettle.properties di KETTLE_HOME khusus demo.
Pola visual mengikuti contoh praktikum (Table Input -> Stream Lookup SK -> Select Values -> Insert/Update),
TETAPI tanpa Sequence+truncate (SK harus stabil saat ETL diulang) dan tanpa SK waktu = DAY_OF_YEAR (bentrok antartahun).
Sumber: udd_g2_test (OLTP TEST). Target: udd_dw_demo; peta pseudonim: udd_dw_demo_kunci.
"""
import os
from xml.sax.saxutils import escape

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'ktr')
SRC, DW, KUNCI = 'udd_g2_test', 'udd_dw_demo', 'udd_dw_demo_kunci'

CONN = """  <connection>
    <name>DW_DEMO</name>
    <server>${DEMO_DB_HOST}</server>
    <type>MYSQL</type>
    <access>Native</access>
    <database>udd_dw_demo</database>
    <port>${DEMO_DB_PORT}</port>
    <username>${DEMO_ETL_USER}</username>
    <password>${DEMO_ETL_PASSWORD}</password>
    <servername/><data_tablespace/><index_tablespace/>
    <attributes>
      <attribute><code>EXTRA_OPTION_MYSQL.sslMode</code><attribute>REQUIRED</attribute></attribute>
      <attribute><code>EXTRA_OPTION_MYSQL.connectionTimeZone</code><attribute>+07:00</attribute></attribute>
      <attribute><code>PORT_NUMBER</code><attribute>${DEMO_DB_PORT}</attribute></attribute>
      <attribute><code>STREAM_RESULTS</code><attribute>N</attribute></attribute>
      <attribute><code>USE_POOLING</code><attribute>N</attribute></attribute>
      <attribute><code>SUPPORTS_BOOLEAN_DATA_TYPE</code><attribute>Y</attribute></attribute>
      <attribute><code>SUPPORTS_TIMESTAMP_DATA_TYPE</code><attribute>Y</attribute></attribute>
      <attribute><code>PRESERVE_RESERVED_WORD_CASE</code><attribute>Y</attribute></attribute>
    </attributes>
  </connection>
"""


def head(name, typ):
    return f"""  <step>
    <name>{escape(name)}</name>
    <type>{typ}</type>
    <description/>
    <distribute>Y</distribute>
    <custom_distribution/>
    <copies>1</copies>
    <partitioning><method>none</method><schema_name/></partitioning>
"""


LAYOUT_SKALA_X = 0.72  # hanya posisi gambar di kanvas Spoon (agar diagram muat satu layar); tidak memengaruhi logika


def tail(x, y):
    x = int(x * LAYOUT_SKALA_X)
    return f"""    <attributes/><cluster_schema/>
    <remotesteps><input></input><output></output></remotesteps>
    <GUI><xloc>{x}</xloc><yloc>{y}</yloc><draw>Y</draw></GUI>
  </step>
"""


def table_input(name, sql, x, y, variables=False):
    return head(name, 'TableInput') + f"""    <connection>DW_DEMO</connection>
    <sql>{escape(sql)}</sql>
    <limit>0</limit>
    <lookup/>
    <execute_each_row>N</execute_each_row>
    <variables_active>{'Y' if variables else 'N'}</variables_active>
    <lazy_conversion_active>N</lazy_conversion_active>
    <cached_row_meta_active>N</cached_row_meta_active>
""" + tail(x, y)


def stream_lookup(name, src, keys, values, x, y):
    """keys: [(field_aliran_utama, field_di_step_lookup)], values: [(field_lookup, rename, default)]"""
    k = ''.join(f"      <key><name>{a}</name><field>{b}</field></key>\n" for a, b in keys)
    v = ''.join(f"      <value><name>{a}</name><rename>{r}</rename><default>{d}</default><type>{'Integer' if d != '' else 'None'}</type></value>\n"
                for a, r, d in values)
    return head(name, 'StreamLookup') + f"""    <from>{escape(src)}</from>
    <input_sorted>N</input_sorted>
    <preserve_memory>N</preserve_memory>
    <sorted_list>N</sorted_list>
    <integer_pair>N</integer_pair>
    <lookup>
{k}{v}    </lookup>
""" + tail(x, y)


def select_values(name, fields, x, y):
    f = ''.join(f"      <field><name>{c}</name><rename/></field>\n" for c in fields)
    return head(name, 'SelectValues') + f"""    <fields>
{f}      <select_unspecified>N</select_unspecified>
    </fields>
""" + tail(x, y)


def insert_update(name, table, keys, values, x, y, update=True, schema=DW):
    k = ''.join(f"        <key><name>{c}</name><field>{c}</field><condition>=</condition><name2/></key>\n" for c in keys)
    v = ''.join(f"        <value><name>{c}</name><rename>{c}</rename><update>{'Y' if update else 'N'}</update></value>\n" for c in keys + values)
    return head(name, 'InsertUpdate') + f"""    <connection>DW_DEMO</connection>
    <commit>1000</commit>
    <update_bypassed>{'N' if update else 'Y'}</update_bypassed>
    <lookup>
      <schema>{schema}</schema>
      <table>{table}</table>
{k}{v}    </lookup>
""" + tail(x, y)


def table_output(name, table, fields, x, y):
    f = ''.join(f"      <field><column_name>{c}</column_name><stream_name>{c}</stream_name></field>\n" for c in fields)
    return head(name, 'TableOutput') + f"""    <connection>DW_DEMO</connection>
    <schema>{DW}</schema>
    <table>{table}</table>
    <commit>100</commit>
    <truncate>N</truncate>
    <ignore_errors>N</ignore_errors>
    <use_batch>N</use_batch>
    <specify_fields>Y</specify_fields>
    <partitioning_enabled>N</partitioning_enabled><partitioning_field/><partitioning_daily>N</partitioning_daily><partitioning_monthly>Y</partitioning_monthly>
    <tablename_in_field>N</tablename_in_field><tablename_field/><tablename_in_table>Y</tablename_in_table>
    <return_keys>N</return_keys><return_field/>
    <fields>
{f}    </fields>
""" + tail(x, y)


def filter_rows(name, send_true, send_false, conditions, x, y):
    """conditions: [(operator_gabung, field, fungsi, konstanta_int_atau_None)] — semua digabung AND."""
    c = ''
    for op, field, fn, const in conditions:
        val = '' if const is None else (f"<value><name>constant</name><type>Integer</type><text>{const}</text><length>-1</length>"
                                         f"<precision>0</precision><isnull>N</isnull><mask>####0;-####0</mask></value>")
        c += (f"<condition><negated>N</negated><operator>{op}</operator><leftvalue>{field}</leftvalue><function>{escape(fn)}</function>"
              f"<rightvalue/>{val}</condition>")
    return head(name, 'FilterRows') + f"""    <send_true_to>{escape(send_true)}</send_true_to>
    <send_false_to>{escape(send_false)}</send_false_to>
    <compare><condition><negated>N</negated><operator>-</operator><conditions>{c}</conditions></condition></compare>
""" + tail(x, y)


def abort(name, message, x, y):
    return head(name, 'Abort') + f"""    <row_threshold>0</row_threshold>
    <message>{escape(message)}</message>
    <always_log_rows>Y</always_log_rows>
    <abort_option>ABORT_WITH_ERROR</abort_option>
""" + tail(x, y)


def dummy(name, x, y):
    return head(name, 'Dummy') + tail(x, y)


def ktr(name, desc, steps, hops, params=(), notes=''):
    p = ''.join(f"      <parameter><name>{n}</name><default_value>{d}</default_value><description>{escape(t)}</description></parameter>\n" for n, d, t in params)
    h = ''.join(f"    <hop><from>{escape(a)}</from><to>{escape(b)}</to><enabled>Y</enabled></hop>\n" for a, b in hops)
    note = (f"""  <notepads><notepad><note>{escape(notes)}</note><xloc>32</xloc><yloc>8</yloc><width>900</width><heigth>40</heigth>
    <fontname/><fontsize>-1</fontsize><fontbold>N</fontbold><fontitalic>N</fontitalic><fontcolorred>0</fontcolorred><fontcolorgreen>0</fontcolorgreen>
    <fontcolorblue>0</fontcolorblue><backgroundcolorred>255</backgroundcolorred><backgroundcolorgreen>205</backgroundcolorgreen>
    <backgroundcolorblue>112</backgroundcolorblue><bordercolorred>100</bordercolorred><bordercolorgreen>100</bordercolorgreen>
    <bordercolorblue>100</bordercolorblue><drawshadow>Y</drawshadow></notepad></notepads>
""" if notes else "  <notepads/>\n")
    xml = f"""<?xml version="1.0" encoding="UTF-8"?>
<transformation>
  <info>
    <name>{name}</name>
    <description>{escape(desc)}</description>
    <extended_description>DW DEMO UDD — DATA SINTETIS/DEMO. Koneksi DW_DEMO via variabel DEMO_* (tanpa kredensial di berkas).</extended_description>
    <trans_version/>
    <trans_type>Normal</trans_type>
    <directory>/</directory>
    <parameters>
{p}    </parameters>
    <log/>
    <maxdate><connection/><table/><field/><offset>0.0</offset><maxdiff>0.0</maxdiff></maxdate>
    <size_rowset>10000</size_rowset>
    <sleep_time_empty>50</sleep_time_empty>
    <sleep_time_full>50</sleep_time_full>
    <unique_connections>N</unique_connections>
    <feedback_shown>Y</feedback_shown>
    <feedback_size>50000</feedback_size>
    <using_thread_priorities>Y</using_thread_priorities>
    <capture_step_performance>N</capture_step_performance>
    <step_performance_capturing_delay>1000</step_performance_capturing_delay>
    <step_performance_capturing_size_limit>100</step_performance_capturing_size_limit>
    <dependencies/><partitionschemas/><slaveservers/><clusterschemas/>
    <created_user>CLAUDE-DEMO</created_user>
    <modified_user>CLAUDE-DEMO</modified_user>
  </info>
{note}{CONN}  <order>
{h}  </order>
{''.join(steps)}  <step_error_handling/>
  <slave-step-copy-partition-distribution/>
  <slave_transformation>N</slave_transformation>
</transformation>
"""
    with open(os.path.join(OUT, name + '.ktr'), 'w', encoding='utf-8', newline='\n') as f:
        f.write(xml)


# ---------------- SQL sumber (dibaca DW_DEMO; akun ETL hanya punya SELECT terbatas di OLTP) ----------------
KAL = lambda a, b: (f"(SELECT DATE('{a}') + INTERVAL (d0.n + 10*d1.n + 100*d2.n + 1000*d3.n) DAY AS tanggal "
                    "FROM (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) d0 "
                    "CROSS JOIN (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) d1 "
                    "CROSS JOIN (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) d2 "
                    "CROSS JOIN (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3) d3 "
                    f"WHERE DATE('{a}') + INTERVAL (d0.n + 10*d1.n + 100*d2.n + 1000*d3.n) DAY <= DATE('{b}'))")

SQL_WAKTU = f"""SELECT CAST(DATE_FORMAT(k.tanggal,'%Y%m%d') AS SIGNED) AS sk_waktu, k.tanggal,
 CAST(YEAR(k.tanggal) AS SIGNED) AS tahun, CONCAT('Q',QUARTER(k.tanggal)) AS kuartal, CAST(QUARTER(k.tanggal) AS SIGNED) AS kuartal_no,
 CAST(MONTH(k.tanggal) AS SIGNED) AS bulan_no,
 ELT(MONTH(k.tanggal),'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember') AS bulan_nama
FROM {KAL('${TGL_AWAL}', '${TGL_AKHIR}')} k"""

BANDS = ("SELECT 1 urut,'17-19' k5,'17-24' lebar,1 urut_lebar UNION ALL SELECT 2,'20-24','17-24',1 UNION ALL SELECT 3,'25-29','25-34',2 "
         "UNION ALL SELECT 4,'30-34','25-34',2 UNION ALL SELECT 5,'35-39','35-44',3 UNION ALL SELECT 6,'40-44','35-44',3 UNION ALL SELECT 7,'45-49','45-54',4 "
         "UNION ALL SELECT 8,'50-54','45-54',4 UNION ALL SELECT 9,'55-59','55-64',5 UNION ALL SELECT 10,'60-64','55-64',5 UNION ALL SELECT 11,'65+','65+',6")
SQL_PROFIL = f"""SELECT b.urut*10 + j.kode AS sk_profil, b.lebar AS kelompok_lebar, b.urut_lebar, b.k5 AS kelompok_5, b.urut AS urut_5, j.jk AS jenis_kelamin
FROM ({BANDS}) b CROSS JOIN (SELECT 1 kode,'Laki-laki' jk UNION ALL SELECT 2,'Perempuan') j"""

SQL_GOL = f"""SELECT g.id_golongan_darah AS sk_golongan, g.id_golongan_darah, g.abo, g.rhesus,
 CONCAT(g.abo, IF(g.rhesus='POSITIF','+','-')) AS label, g.id_golongan_darah AS urut_label FROM {SRC}.golongan_darah g"""
SQL_KOMP = f"SELECT k.id_jenis_komponen AS sk_komponen, k.id_jenis_komponen, k.kode_komponen, k.nama_komponen FROM {SRC}.jenis_komponen_darah k"

SQL_KEL = f"""SELECT kel.kode AS kode_kelurahan, kel.nama AS kelurahan, kel.kode_induk AS kode_kecamatan, kel.sumber_data
FROM {SRC}.wilayah_administrasi kel
WHERE kel.tingkat = 'KELURAHAN_DESA'
  AND (kel.kode IN (SELECT kode_kelurahan_saat_pesan FROM {SRC}.pemesanan_donor WHERE kode_kelurahan_saat_pesan IS NOT NULL)
       OR kel.kode IN (SELECT kode_kelurahan FROM {SRC}.pendonor WHERE kode_kelurahan IS NOT NULL)
       OR kel.kode LIKE CONCAT('${{KODE_FOKUS}}', '.%'))""".replace('${{', '${').replace('}}', '}')
SQL_KEC = f"SELECT kode AS kode_kecamatan, nama AS kecamatan, kode_induk AS kode_kabkota FROM {SRC}.wilayah_administrasi WHERE tingkat = 'KECAMATAN'"
SQL_KAB = f"""SELECT kode AS kode_kabkota, nama AS kabkota, kode_induk AS kode_provinsi,
 IF(kode = '${{KODE_FOKUS}}', 'KOTA_FOKUS', 'LUAR_KOTA_FOKUS') AS cakupan_analitik, IF(kode = '${{KODE_FOKUS}}', 1, 2) AS urut_cakupan
FROM {SRC}.wilayah_administrasi WHERE tingkat = 'KABUPATEN_KOTA'""".replace('${{', '${').replace('}}', '}')
SQL_PROV = f"SELECT kode AS kode_provinsi, nama AS provinsi FROM {SRC}.wilayah_administrasi WHERE tingkat = 'PROVINSI'"

SQL_PETA = f"""SELECT p.id_pendonor, UUID() AS kunci_pendonor, NOW() AS dibuat_pada
FROM {SRC}.pendonor p LEFT JOIN {KUNCI}.peta_pendonor m ON m.id_pendonor = p.id_pendonor WHERE m.id_pendonor IS NULL"""

USIA = lambda tgl: f"TIMESTAMPDIFF(YEAR, pd.tanggal_lahir, {tgl})"
K5 = lambda tgl: (f"(CASE WHEN {USIA(tgl)} < 20 THEN '17-19' WHEN {USIA(tgl)} < 25 THEN '20-24' WHEN {USIA(tgl)} < 30 THEN '25-29' "
                  f"WHEN {USIA(tgl)} < 35 THEN '30-34' WHEN {USIA(tgl)} < 40 THEN '35-39' WHEN {USIA(tgl)} < 45 THEN '40-44' "
                  f"WHEN {USIA(tgl)} < 50 THEN '45-49' WHEN {USIA(tgl)} < 55 THEN '50-54' WHEN {USIA(tgl)} < 60 THEN '55-59' "
                  f"WHEN {USIA(tgl)} < 65 THEN '60-64' ELSE '65+' END)")
URUT5 = lambda tgl: f"(CASE WHEN {USIA(tgl)} < 20 THEN 1 WHEN {USIA(tgl)} >= 65 THEN 11 ELSE FLOOR({USIA(tgl)}/5) - 2 END)"
JK = "IF(pd.jenis_kelamin='LAKI_LAKI','Laki-laki','Perempuan')"
JKK = "IF(pd.jenis_kelamin='LAKI_LAKI',1,2)"

# Penyebab penundaan seleksi, diturunkan dari nilai pemeriksaan dengan batas yang sama dengan PetugasSeleksiController
# (Permenkes 91/2015 Lampiran hlm. 53 butir F). DITOLAK (permanen, riwayat kesehatan) dihitung terpisah: seleksi_ditolak.
DITUNDA = "COALESCE(s.keputusan_seleksi,'') = 'DITUNDA'"
SEBAB = {'sebab_hb': "(s.kadar_hb < 12.5 OR s.kadar_hb > 17)",
         'sebab_tekanan_darah': "(s.tekanan_sistolik NOT BETWEEN 90 AND 160 OR s.tekanan_diastolik NOT BETWEEN 60 AND 100 OR s.tekanan_sistolik - s.tekanan_diastolik <= 20)",
         'sebab_berat_badan': "(s.berat_badan < 45)"}
SEBAB['sebab_lain'] = "NOT (" + ' OR '.join(SEBAB.values()) + ")"
SEBAB_SQL = ',\n '.join(f"COALESCE({DITUNDA} AND {v}, 0) + 0 AS {k}" for k, v in SEBAB.items())

F1_FLAGS = """ (pm.status_pemesanan NOT IN ('TERJADWAL','CHECK_IN')) + 0 AS status_final,
 1 AS jumlah_pemesanan,
 (pm.status_pemesanan = 'DIBATALKAN') + 0 AS dibatalkan,
 (pm.status_pemesanan = 'TIDAK_HADIR') + 0 AS tidak_hadir,
 (pm.status_pemesanan = 'DIHENTIKAN_PRASELEKSI') + 0 AS dihentikan_praseleksi,
 (COALESCE(k.status_tinjauan,'') IN ('MENUNGGU_TINJAUAN','DILANJUTKAN','DITUNDA','DITOLAK','KEDALUWARSA')) + 0 AS ditahan_tinjauan,
 (pm.waktu_checkin IS NOT NULL) + 0 AS checkin,
 (s.id_seleksi IS NOT NULL) + 0 AS diseleksi,
 (COALESCE(s.keputusan_seleksi,'') = 'LAYAK') + 0 AS seleksi_layak,
 (COALESCE(y.hasil_penyumbangan,'') = 'BERHASIL') + 0 AS penyumbangan_berhasil,
 (COALESCE(y.hasil_penyumbangan,'') = 'GAGAL') + 0 AS penyumbangan_gagal,
 IF(y.hasil_penyumbangan = 'BERHASIL', COALESCE(y.volume_ml,0), 0) AS volume_ml_berhasil,
 (COALESCE(s.keputusan_seleksi,'') = 'DITUNDA') + 0 AS seleksi_ditunda,
 (COALESCE(s.keputusan_seleksi,'') = 'DITOLAK') + 0 AS seleksi_ditolak,
 """ + SEBAB_SQL
F1_HASHCOLS = ("CAST(DATE_FORMAT(j.tanggal,'%Y%m%d') AS SIGNED), pm.kode_kelurahan_saat_pesan, " + URUT5('j.tanggal') + "*10 + " + JKK +
               ", m.kunci_pendonor, pm.status_pemesanan, (pm.status_pemesanan NOT IN ('TERJADWAL','CHECK_IN')) + 0, (pm.status_pemesanan = 'DIBATALKAN') + 0,"
               " (pm.status_pemesanan = 'TIDAK_HADIR') + 0, (pm.status_pemesanan = 'DIHENTIKAN_PRASELEKSI') + 0,"
               " (COALESCE(k.status_tinjauan,'') IN ('MENUNGGU_TINJAUAN','DILANJUTKAN','DITUNDA','DITOLAK','KEDALUWARSA')) + 0,"
               " (pm.waktu_checkin IS NOT NULL) + 0, (s.id_seleksi IS NOT NULL) + 0, (COALESCE(s.keputusan_seleksi,'') = 'LAYAK') + 0,"
               " (COALESCE(y.hasil_penyumbangan,'') = 'BERHASIL') + 0, (COALESCE(y.hasil_penyumbangan,'') = 'GAGAL') + 0,"
               " IF(y.hasil_penyumbangan = 'BERHASIL', COALESCE(y.volume_ml,0), 0), (COALESCE(s.keputusan_seleksi,'') = 'DITUNDA') + 0,"
               " (COALESCE(s.keputusan_seleksi,'') = 'DITOLAK') + 0, " + ', '.join(f"COALESCE({DITUNDA} AND {v}, 0) + 0" for v in SEBAB.values()))

SQL_F1 = f"""SELECT pm.id_pemesanan,
 j.tanggal AS tanggal_jadwal,                       -- business key waktu  -> sk_waktu (Stream Lookup)
 pm.kode_kelurahan_saat_pesan,                      -- snapshot domisili    -> sk_wilayah (NULL = belum terpetakan, TANPA fallback domisili terkini)
 {K5('j.tanggal')} AS kelompok_5, {JK} AS jenis_kelamin,   -- profil pada tanggal jadwal -> sk_profil
 m.kunci_pendonor, pm.status_pemesanan,
{F1_FLAGS},
 SHA2(JSON_ARRAY('F1v3', {F1_HASHCOLS}), 256) AS hash_baris
FROM {SRC}.pemesanan_donor pm
JOIN {SRC}.jadwal_pelayanan j ON j.id_jadwal = pm.id_jadwal
JOIN {SRC}.pendonor pd ON pd.id_pendonor = pm.id_pendonor
JOIN {KUNCI}.peta_pendonor m ON m.id_pendonor = pm.id_pendonor
LEFT JOIN {SRC}.kuesioner_pradonasi k ON k.id_pemesanan = pm.id_pemesanan
LEFT JOIN {SRC}.seleksi_donor s ON s.id_pemesanan = pm.id_pemesanan
LEFT JOIN {SRC}.penyumbangan y ON y.id_seleksi = s.id_seleksi"""

SQL_F2 = f"""SELECT u.id_unit,
 u.tanggal_pembuatan,                               -- -> sk_waktu
 u.id_jenis_komponen,                               -- -> sk_komponen
 u.id_golongan_darah,                               -- -> sk_golongan
 u.status_unit, DATE('${{TGL_ACUAN}}') AS tanggal_acuan, 1 AS jumlah_unit,
 (u.status_unit = 'MENUNGGU_PELULUSAN') + 0 AS menunggu_pelulusan,
 (u.status_unit IN ('TERSEDIA','DIDISTRIBUSIKAN')) + 0 AS lulus_pelulusan,
 (u.status_unit = 'DITOLAK') + 0 AS ditolak_pelulusan,
 (u.status_unit = 'DIDISTRIBUSIKAN') + 0 AS didistribusikan,
 (u.status_unit = 'TERSEDIA' AND u.tanggal_kedaluwarsa < DATE('${{TGL_ACUAN}}')) + 0 AS kedaluwarsa,
 (u.status_unit = 'TERSEDIA' AND u.tanggal_kedaluwarsa >= DATE('${{TGL_ACUAN}}')) + 0 AS tersedia,
 IF(u.status_unit = 'DIDISTRIBUSIKAN', DATEDIFF(DATE(u.waktu_distribusi), u.tanggal_pembuatan), NULL) AS hari_sampai_distribusi,
 m.kunci_pendonor                                   -- A12: jumlah orang per golongan (COUNT DISTINCT), pseudonim
FROM {SRC}.unit_komponen_darah u
JOIN {SRC}.penyumbangan y ON y.id_penyumbangan = u.id_penyumbangan
JOIN {SRC}.seleksi_donor s ON s.id_seleksi = y.id_seleksi
JOIN {SRC}.pemesanan_donor pm ON pm.id_pemesanan = s.id_pemesanan
JOIN {KUNCI}.peta_pendonor m ON m.id_pendonor = pm.id_pendonor""".replace('${{', '${').replace('}}', '}')

EOD = "TIMESTAMP(kal.tanggal, '23:59:59')"
SQL_F3 = f"""SELECT kal.tanggal, k.id_jenis_komponen, g.id_golongan_darah,
 COALESCE(s.stok, 0) AS stok_efektif, a.jumlah_minimum,
 CASE WHEN a.jumlah_minimum IS NULL THEN NULL WHEN COALESCE(s.stok,0) <= a.jumlah_minimum THEN 1 ELSE 0 END AS flag_rendah,
 CASE WHEN a.jumlah_minimum IS NOT NULL AND COALESCE(s.stok,0) <= a.jumlah_minimum THEN CAST(DATE_FORMAT(kal.tanggal,'%Y%m%d') AS SIGNED) END AS sk_waktu_rendah,
 IF(a.jumlah_minimum IS NULL, 1, 0) AS tanpa_ambang,
 'REKONSTRUKSI_MODEL' AS jenis_baris, NOW() AS waktu_observasi,
 CAST(NULL AS SIGNED) AS stok_terekam, COALESCE(s.stok, 0) AS stok_rekonstruksi, 0 AS is_terekam, 1 AS is_rekonstruksi
FROM {KAL('${F3_AWAL}', '${F3_AKHIR}')} kal
CROSS JOIN {SRC}.jenis_komponen_darah k
CROSS JOIN {SRC}.golongan_darah g
LEFT JOIN (SELECT kal2.tanggal, u.id_jenis_komponen, u.id_golongan_darah, COUNT(*) AS stok
           FROM {KAL('${F3_AWAL}', '${F3_AKHIR}')} kal2
           JOIN {SRC}.unit_komponen_darah u
             ON u.status_unit IN ('TERSEDIA','DIDISTRIBUSIKAN')
            AND u.waktu_pelulusan <= TIMESTAMP(kal2.tanggal, '23:59:59')
            AND DATE(u.waktu_pelulusan) <= u.tanggal_kedaluwarsa
            AND (u.waktu_distribusi IS NULL OR u.waktu_distribusi > TIMESTAMP(kal2.tanggal, '23:59:59'))
            AND u.tanggal_kedaluwarsa >= kal2.tanggal
           GROUP BY kal2.tanggal, u.id_jenis_komponen, u.id_golongan_darah) s
       ON s.tanggal = kal.tanggal AND s.id_jenis_komponen = k.id_jenis_komponen AND s.id_golongan_darah = g.id_golongan_darah
LEFT JOIN {SRC}.ambang_persediaan a ON a.id_jenis_komponen = k.id_jenis_komponen AND a.id_golongan_darah = g.id_golongan_darah
-- K-F3a: rekonstruksi hanya untuk tanggal SEBELUM snapshot terekam pertama (dihitung sekali, bukan per baris)
CROSS JOIN (SELECT COALESCE(MIN(sk_waktu), 99999999) AS awal_snapshot FROM {DW}.fact_persediaan_harian WHERE jenis_baris = 'SNAPSHOT_TEREKAM') ss
WHERE CAST(DATE_FORMAT(kal.tanggal,'%Y%m%d') AS SIGNED) < ss.awal_snapshot"""

# Rekonsiliasi OLTP vs DW dengan SQL INDEPENDEN (tanpa memakai SQL transformasi). selisih harus 0.
SQL_CEK = f"""SELECT 'R1 jumlah pemesanan' AS cek, (SELECT COUNT(*) FROM {SRC}.pemesanan_donor) - (SELECT COUNT(*) FROM {DW}.fact_pelayanan_donor) AS selisih
UNION ALL SELECT 'R2 penyumbangan berhasil F1 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.penyumbangan WHERE hasil_penyumbangan='BERHASIL') - (SELECT SUM(penyumbangan_berhasil) FROM {DW}.fact_pelayanan_donor)
UNION ALL SELECT 'R3 volume F1 vs OLTP',
  (SELECT COALESCE(SUM(volume_ml),0) FROM {SRC}.penyumbangan WHERE hasil_penyumbangan='BERHASIL') - (SELECT SUM(volume_ml_berhasil) FROM {DW}.fact_pelayanan_donor)
UNION ALL SELECT 'R4 jumlah unit F2 vs OLTP', (SELECT COUNT(*) FROM {SRC}.unit_komponen_darah) - (SELECT COUNT(*) FROM {DW}.fact_unit_darah)
UNION ALL SELECT 'R4b unit didistribusikan F2 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.unit_komponen_darah WHERE status_unit='DIDISTRIBUSIKAN') - (SELECT SUM(didistribusikan) FROM {DW}.fact_unit_darah)
UNION ALL SELECT 'R4c unit ditolak pelulusan F2 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.unit_komponen_darah WHERE status_unit='DITOLAK') - (SELECT SUM(ditolak_pelulusan) FROM {DW}.fact_unit_darah)
UNION ALL SELECT 'R4d unit kedaluwarsa F2 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.unit_komponen_darah WHERE status_unit='TERSEDIA' AND tanggal_kedaluwarsa < DATE('${{TGL_ACUAN}}')) - (SELECT SUM(kedaluwarsa) FROM {DW}.fact_unit_darah)
UNION ALL SELECT 'R4e unit F2 beda komponen/golongan/tanggal dengan OLTP',
  (SELECT COUNT(*) FROM {SRC}.unit_komponen_darah u JOIN {DW}.fact_unit_darah f ON f.id_unit = u.id_unit
   JOIN {DW}.dim_komponen k ON k.sk_komponen = f.sk_komponen JOIN {DW}.dim_golongan g ON g.sk_golongan = f.sk_golongan
   WHERE k.id_jenis_komponen <> u.id_jenis_komponen OR g.id_golongan_darah <> u.id_golongan_darah OR f.sk_waktu <> CAST(DATE_FORMAT(u.tanggal_pembuatan,'%Y%m%d') AS SIGNED))
UNION ALL SELECT 'R4f unit F2 beda pendonor dengan OLTP',
  (SELECT COUNT(*) FROM {DW}.fact_unit_darah f
   LEFT JOIN {SRC}.unit_komponen_darah u ON u.id_unit = f.id_unit LEFT JOIN {SRC}.penyumbangan y ON y.id_penyumbangan = u.id_penyumbangan
   LEFT JOIN {SRC}.seleksi_donor s ON s.id_seleksi = y.id_seleksi LEFT JOIN {SRC}.pemesanan_donor pm ON pm.id_pemesanan = s.id_pemesanan
   LEFT JOIN {KUNCI}.peta_pendonor m ON m.id_pendonor = pm.id_pendonor WHERE NOT (f.kunci_pendonor <=> m.kunci_pendonor))
UNION ALL SELECT 'R12 seleksi ditunda F1 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.seleksi_donor WHERE keputusan_seleksi='DITUNDA') - (SELECT SUM(seleksi_ditunda) FROM {DW}.fact_pelayanan_donor)
UNION ALL SELECT 'R12b seleksi ditolak F1 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.seleksi_donor WHERE keputusan_seleksi='DITOLAK') - (SELECT SUM(seleksi_ditolak) FROM {DW}.fact_pelayanan_donor)
UNION ALL SELECT 'R12c ditunda karena Hb F1 vs OLTP',
  (SELECT COUNT(*) FROM {SRC}.seleksi_donor WHERE keputusan_seleksi='DITUNDA' AND (kadar_hb < 12.5 OR kadar_hb > 17)) - (SELECT SUM(sebab_hb) FROM {DW}.fact_pelayanan_donor)
UNION ALL SELECT 'R10 snapshot berkode tetapi sk_wilayah -1',
  (SELECT COUNT(*) FROM {SRC}.pemesanan_donor p JOIN {DW}.fact_pelayanan_donor f ON f.id_pemesanan = p.id_pemesanan
   WHERE p.kode_kelurahan_saat_pesan IS NOT NULL AND f.sk_wilayah = -1)
UNION ALL SELECT 'R10b snapshot NULL tetapi sk_wilayah bukan -1',
  (SELECT COUNT(*) FROM {SRC}.pemesanan_donor p JOIN {DW}.fact_pelayanan_donor f ON f.id_pemesanan = p.id_pemesanan
   WHERE p.kode_kelurahan_saat_pesan IS NULL AND f.sk_wilayah <> -1)
UNION ALL SELECT 'R10c kode wilayah fakta beda dengan snapshot OLTP',
  (SELECT COUNT(*) FROM {SRC}.pemesanan_donor p JOIN {DW}.fact_pelayanan_donor f ON f.id_pemesanan = p.id_pemesanan
   JOIN {DW}.dim_wilayah w ON w.sk_wilayah = f.sk_wilayah WHERE NOT (p.kode_kelurahan_saat_pesan <=> w.kode_kelurahan))
UNION ALL SELECT 'R11 fakta F1 tanpa pasangan OLTP',
  (SELECT COUNT(*) FROM {DW}.fact_pelayanan_donor f LEFT JOIN {SRC}.pemesanan_donor p ON p.id_pemesanan = f.id_pemesanan WHERE p.id_pemesanan IS NULL)
UNION ALL SELECT 'R7 baris F3 per tanggal != 32',
  (SELECT COUNT(*) FROM (SELECT sk_waktu FROM {DW}.fact_persediaan_harian GROUP BY sk_waktu HAVING COUNT(*) <> 32) x)
UNION ALL SELECT 'R5 stok F3 vs as-of OLTP (baris beda)',
  (SELECT COUNT(*) FROM {DW}.fact_persediaan_harian f JOIN {DW}.dim_waktu w ON w.sk_waktu = f.sk_waktu
   JOIN {DW}.dim_komponen dk ON dk.sk_komponen = f.sk_komponen JOIN {DW}.dim_golongan dg ON dg.sk_golongan = f.sk_golongan
   WHERE f.stok_efektif <> (SELECT COUNT(*) FROM {SRC}.unit_komponen_darah u
     WHERE u.id_jenis_komponen = dk.id_jenis_komponen AND u.id_golongan_darah = dg.id_golongan_darah
       AND u.status_unit IN ('TERSEDIA','DIDISTRIBUSIKAN') AND u.waktu_pelulusan <= TIMESTAMP(w.tanggal,'23:59:59')
       AND DATE(u.waktu_pelulusan) <= u.tanggal_kedaluwarsa
       AND (u.waktu_distribusi IS NULL OR u.waktu_distribusi > TIMESTAMP(w.tanggal,'23:59:59')) AND u.tanggal_kedaluwarsa >= w.tanggal))"""

SQL_SELESAI = f"""SELECT 'jb_demo_muat_penuh' AS job, NOW() AS selesai, 'SUKSES' AS status,
 (SELECT COUNT(*) FROM {DW}.fact_pelayanan_donor) AS n_f1, (SELECT COUNT(*) FROM {DW}.fact_unit_darah) AS n_f2,
 (SELECT COUNT(*) FROM {DW}.fact_persediaan_harian) AS n_f3,
 'rekonsiliasi R1-R12 selisih 0; F3 = REKONSTRUKSI_MODEL; DATA SINTETIS/DEMO' AS catatan"""

F1_OUT = ['id_pemesanan', 'sk_waktu', 'sk_wilayah', 'sk_profil', 'kunci_pendonor', 'status_pemesanan', 'status_final', 'jumlah_pemesanan',
          'dibatalkan', 'tidak_hadir', 'dihentikan_praseleksi', 'ditahan_tinjauan', 'checkin', 'diseleksi', 'seleksi_layak',
          'penyumbangan_berhasil', 'penyumbangan_gagal', 'volume_ml_berhasil', 'seleksi_ditunda', 'seleksi_ditolak',
          'sebab_hb', 'sebab_tekanan_darah', 'sebab_berat_badan', 'sebab_lain', 'hash_baris']
F2_OUT = ['id_unit', 'sk_waktu', 'sk_komponen', 'sk_golongan', 'status_unit', 'tanggal_acuan', 'jumlah_unit', 'menunggu_pelulusan',
          'lulus_pelulusan', 'ditolak_pelulusan', 'didistribusikan', 'kedaluwarsa', 'tersedia', 'hari_sampai_distribusi', 'kunci_pendonor']
F3_OUT = ['sk_waktu', 'sk_komponen', 'sk_golongan', 'stok_efektif', 'jumlah_minimum', 'flag_rendah', 'sk_waktu_rendah', 'tanpa_ambang',
          'jenis_baris', 'waktu_observasi', 'stok_terekam', 'stok_rekonstruksi', 'is_terekam', 'is_rekonstruksi']
P_WAKTU = [('TGL_AWAL', '2023-12-01', 'awal kalender inklusif'), ('TGL_AKHIR', '2026-12-31', 'akhir kalender inklusif')]
P_FOKUS = [('KODE_FOKUS', '35.78', 'KANDIDAT kota fokus analitik (Kota Surabaya); belum keputusan resmi')]
P_F3 = [('F3_AWAL', '2024-01-01', 'awal rekonstruksi F3'), ('F3_AKHIR', '2026-12-07', 'akhir rekonstruksi F3')]
P_ACUAN = [('TGL_ACUAN', '2026-12-07', 'tanggal acuan status unit F2 (tanggal data diperbarui)')]


def dim_simple(name, desc, sql, table, key, cols, note, variables=False, params=()):
    ktr(name, desc, [table_input(f'sumber {table}', sql, 96, 128, variables), select_values('pilih kolom', [key] + cols, 320, 128),
                     insert_update(table, table, [key], cols, 544, 128)],
        [(f'sumber {table}', 'pilih kolom'), ('pilih kolom', table)], params=params, notes=note)


def main():
    os.makedirs(OUT, exist_ok=True)
    dim_simple('tr_dim_waktu', 'dim_waktu: kalender; SK = yyyymmdd (deterministik, tidak bentrok antartahun)', SQL_WAKTU, 'dim_waktu', 'sk_waktu',
               ['tanggal', 'tahun', 'kuartal', 'kuartal_no', 'bulan_no', 'bulan_nama'],
               'SK waktu = yyyymmdd dari tanggal (business key). Insert/Update kunci sk_waktu: rerun = update nilai sama, tanpa duplikat.',
               True, P_WAKTU)
    dim_simple('tr_dim_profil', 'dim_profil P2 (usia lebar > usia 5-th > JK); SK = urut_5*10 + kode JK', SQL_PROFIL, 'dim_profil', 'sk_profil',
               ['kelompok_lebar', 'urut_lebar', 'kelompok_5', 'urut_5', 'jenis_kelamin'],
               'SK profil deterministik (urut_5*10 + 1/2). 22 anggota statis; fakta mencari SK lewat (kelompok_5, jenis_kelamin).')
    dim_simple('tr_dim_golongan', 'dim_golongan dari OLTP golongan_darah; SK = id_golongan_darah (business key stabil)', SQL_GOL, 'dim_golongan', 'sk_golongan',
               ['id_golongan_darah', 'abo', 'rhesus', 'label', 'urut_label'],
               'SK golongan = id_golongan_darah OLTP (master tetap 8 baris). Insert/Update kunci sk_golongan.')
    dim_simple('tr_dim_komponen', 'dim_komponen dari OLTP jenis_komponen_darah; SK = id_jenis_komponen', SQL_KOMP, 'dim_komponen', 'sk_komponen',
               ['id_jenis_komponen', 'kode_komponen', 'nama_komponen'],
               'SK komponen = id_jenis_komponen OLTP (WB, PRC, TC, FFP). Insert/Update kunci sk_komponen.')
    ktr('tr_dim_wilayah', 'dim_wilayah: kelurahan + kecamatan + kab/kota + provinsi; SK AUTO_INCREMENT MySQL; anggota -1 dibuat oleh DDL',
        [table_input('kelurahan OLTP', SQL_KEL, 96, 128, True), table_input('kecamatan OLTP', SQL_KEC, 320, 32),
         table_input('kab/kota OLTP', SQL_KAB, 544, 32, True), table_input('provinsi OLTP', SQL_PROV, 768, 32),
         stream_lookup('join kecamatan', 'kecamatan OLTP', [('kode_kecamatan', 'kode_kecamatan')],
                       [('kecamatan', 'kecamatan', ''), ('kode_kabkota', 'kode_kabkota', '')], 320, 128),
         stream_lookup('join kab/kota', 'kab/kota OLTP', [('kode_kabkota', 'kode_kabkota')],
                       [('kabkota', 'kabkota', ''), ('kode_provinsi', 'kode_provinsi', ''), ('cakupan_analitik', 'cakupan_analitik', ''), ('urut_cakupan', 'urut_cakupan', '')], 544, 128),
         stream_lookup('join provinsi', 'provinsi OLTP', [('kode_provinsi', 'kode_provinsi')], [('provinsi', 'provinsi', '')], 768, 128),
         select_values('pilih kolom', ['kode_kelurahan', 'kelurahan', 'kode_kecamatan', 'kecamatan', 'kode_kabkota', 'kabkota', 'kode_provinsi', 'provinsi',
                                       'cakupan_analitik', 'urut_cakupan', 'sumber_data'], 992, 128),
         insert_update('dim_wilayah', 'dim_wilayah', ['kode_kelurahan'], ['kelurahan', 'kode_kecamatan', 'kecamatan', 'kode_kabkota', 'kabkota',
                                                                           'kode_provinsi', 'provinsi', 'cakupan_analitik', 'urut_cakupan', 'sumber_data'], 1216, 128)],
        [('kelurahan OLTP', 'join kecamatan'), ('kecamatan OLTP', 'join kecamatan'), ('join kecamatan', 'join kab/kota'), ('kab/kota OLTP', 'join kab/kota'),
         ('join kab/kota', 'join provinsi'), ('provinsi OLTP', 'join provinsi'), ('join provinsi', 'pilih kolom'), ('pilih kolom', 'dim_wilayah')],
        params=P_FOKUS,
        notes='Business key = kode_kelurahan. SK = AUTO_INCREMENT MySQL saat INSERT pertama; baris lama di-UPDATE (Type 1) sehingga SK tetap. Anggota -1 "Belum terpetakan" dibuat DDL.')
    ktr('tr_peta_pendonor', 'Peta pseudonim id_pendonor -> UUID (skema udd_dw_demo_kunci); hanya pendonor baru, tidak pernah menimpa',
        [table_input('pendonor baru', SQL_PETA, 96, 128), insert_update('peta_pendonor', 'peta_pendonor', ['id_pendonor'], ['kunci_pendonor', 'dibuat_pada'], 320, 128, update=False, schema=KUNCI)],
        [('pendonor baru', 'peta_pendonor')], notes='Kunci pseudonim untuk distinct-count; tidak pernah dipublikasikan di cube/dashboard.')
    ktr('tr_fact_pelayanan', 'F1 fact_pelayanan_donor; grain 1 pemesanan; waktu = tanggal jadwal; wilayah = SNAPSHOT saat pesan',
        [table_input('pemesanan OLTP', SQL_F1, 96, 208), table_input('dim_waktu', f'SELECT sk_waktu, tanggal FROM {DW}.dim_waktu', 320, 64),
         table_input('dim_wilayah', f'SELECT sk_wilayah, kode_kelurahan FROM {DW}.dim_wilayah WHERE kode_kelurahan IS NOT NULL', 544, 64),
         table_input('dim_profil', f'SELECT sk_profil, kelompok_5, jenis_kelamin FROM {DW}.dim_profil', 768, 64),
         stream_lookup('sk_waktu', 'dim_waktu', [('tanggal_jadwal', 'tanggal')], [('sk_waktu', 'sk_waktu', '')], 320, 208),
         stream_lookup('sk_wilayah', 'dim_wilayah', [('kode_kelurahan_saat_pesan', 'kode_kelurahan')], [('sk_wilayah', 'sk_wilayah', '-1')], 544, 208),
         stream_lookup('sk_profil', 'dim_profil', [('kelompok_5', 'kelompok_5'), ('jenis_kelamin', 'jenis_kelamin')], [('sk_profil', 'sk_profil', '')], 768, 208),
         filter_rows('validasi wilayah', 'STOP kode tidak ada di dim', 'pilih kolom fakta',
                     [('-', 'sk_wilayah', '=', -1), ('AND', 'kode_kelurahan_saat_pesan', 'IS NOT NULL', None)], 992, 208),
         abort('STOP kode tidak ada di dim', 'Kode kelurahan snapshot tidak ditemukan di dim_wilayah (R-10). Muat dim_wilayah dulu.', 992, 352),
         select_values('pilih kolom fakta', F1_OUT, 1216, 208),
         insert_update('fact_pelayanan_donor', 'fact_pelayanan_donor', ['id_pemesanan'], F1_OUT[1:], 1440, 208)],
        [('pemesanan OLTP', 'sk_waktu'), ('dim_waktu', 'sk_waktu'), ('sk_waktu', 'sk_wilayah'), ('dim_wilayah', 'sk_wilayah'),
         ('sk_wilayah', 'sk_profil'), ('dim_profil', 'sk_profil'), ('sk_profil', 'validasi wilayah'),
         ('validasi wilayah', 'STOP kode tidak ada di dim'), ('validasi wilayah', 'pilih kolom fakta'), ('pilih kolom fakta', 'fact_pelayanan_donor')],
        notes='3 SK lewat Stream Lookup: tanggal jadwal -> sk_waktu; kode_kelurahan_saat_pesan -> sk_wilayah (NULL -> -1, TANPA domisili terkini); '
              '(kelompok_5, JK pada tanggal jadwal) -> sk_profil. Insert/Update kunci id_pemesanan: rerun tidak menggandakan. hash_baris = JSON_ARRAY kanonis (revisi 2).')
    ktr('tr_fact_unit_darah', 'F2 fact_unit_darah; grain 1 unit darah; waktu = tanggal pembuatan; status pada TGL_ACUAN',
        [table_input('unit OLTP', SQL_F2, 96, 208, True), table_input('dim_waktu', f'SELECT sk_waktu, tanggal FROM {DW}.dim_waktu', 320, 64),
         table_input('dim_komponen', f'SELECT sk_komponen, id_jenis_komponen FROM {DW}.dim_komponen', 544, 64),
         table_input('dim_golongan', f'SELECT sk_golongan, id_golongan_darah FROM {DW}.dim_golongan', 768, 64),
         stream_lookup('sk_waktu', 'dim_waktu', [('tanggal_pembuatan', 'tanggal')], [('sk_waktu', 'sk_waktu', '')], 320, 208),
         stream_lookup('sk_komponen', 'dim_komponen', [('id_jenis_komponen', 'id_jenis_komponen')], [('sk_komponen', 'sk_komponen', '')], 544, 208),
         stream_lookup('sk_golongan', 'dim_golongan', [('id_golongan_darah', 'id_golongan_darah')], [('sk_golongan', 'sk_golongan', '')], 768, 208),
         select_values('pilih kolom fakta', F2_OUT, 992, 208),
         insert_update('fact_unit_darah', 'fact_unit_darah', ['id_unit'], F2_OUT[1:], 1216, 208)],
        [('unit OLTP', 'sk_waktu'), ('dim_waktu', 'sk_waktu'), ('sk_waktu', 'sk_komponen'), ('dim_komponen', 'sk_komponen'),
         ('sk_komponen', 'sk_golongan'), ('dim_golongan', 'sk_golongan'), ('sk_golongan', 'pilih kolom fakta'), ('pilih kolom fakta', 'fact_unit_darah')],
        params=P_ACUAN,
        notes='3 SK: tanggal pembuatan -> sk_waktu; id_jenis_komponen -> sk_komponen; id_golongan_darah -> sk_golongan. '
              'Kedaluwarsa = TERSEDIA dan tanggal_kedaluwarsa < TGL_ACUAN. Insert/Update DENGAN update (kunci id_unit): status unit berubah antar-run.')
    ktr('tr_fact_persediaan_harian', 'F3 fact_persediaan_harian; grain tanggal x komponen x golongan; REKONSTRUKSI_MODEL (semi-aditif)',
        [table_input('stok as-of OLTP', SQL_F3, 96, 208, True), table_input('dim_waktu', f'SELECT sk_waktu, tanggal FROM {DW}.dim_waktu', 320, 64),
         table_input('dim_komponen', f'SELECT sk_komponen, id_jenis_komponen FROM {DW}.dim_komponen', 544, 64),
         table_input('dim_golongan', f'SELECT sk_golongan, id_golongan_darah FROM {DW}.dim_golongan', 768, 64),
         stream_lookup('sk_waktu', 'dim_waktu', [('tanggal', 'tanggal')], [('sk_waktu', 'sk_waktu', '')], 320, 208),
         stream_lookup('sk_komponen', 'dim_komponen', [('id_jenis_komponen', 'id_jenis_komponen')], [('sk_komponen', 'sk_komponen', '')], 544, 208),
         stream_lookup('sk_golongan', 'dim_golongan', [('id_golongan_darah', 'id_golongan_darah')], [('sk_golongan', 'sk_golongan', '')], 768, 208),
         select_values('pilih kolom fakta', F3_OUT, 992, 208),
         insert_update('fact_persediaan_harian', 'fact_persediaan_harian', ['sk_waktu', 'sk_komponen', 'sk_golongan'], F3_OUT[3:], 1216, 208, update=False)],
        [('stok as-of OLTP', 'sk_waktu'), ('dim_waktu', 'sk_waktu'), ('sk_waktu', 'sk_komponen'), ('dim_komponen', 'sk_komponen'),
         ('sk_komponen', 'sk_golongan'), ('dim_golongan', 'sk_golongan'), ('sk_golongan', 'pilih kolom fakta'), ('pilih kolom fakta', 'fact_persediaan_harian')],
        params=P_F3,
        notes='Stok as-of 23:59:59 per tanggal (sama dengan PersediaanDarahQuery, T-F3-8). Insert/Update TANPA update: baris yang sudah ada = NOOP. '
              'Semi-aditif: JANGAN SUM antarhari; gunakan stok akhir periode / rata-rata.')
    ktr('tr_cek_rekonsiliasi', 'Rekonsiliasi OLTP vs DW (SQL independen); hentikan job bila selisih != 0',
        [table_input('rekonsiliasi', SQL_CEK, 96, 128, True), filter_rows('selisih != 0 ?', 'STOP selisih', 'lulus', [('-', 'selisih', '<>', 0)], 320, 128),
         abort('STOP selisih', 'Rekonsiliasi OLTP-DW gagal: ada selisih != 0 (lihat baris log).', 320, 272), dummy('lulus', 544, 128)],
        [('rekonsiliasi', 'selisih != 0 ?'), ('selisih != 0 ?', 'STOP selisih'), ('selisih != 0 ?', 'lulus')],
        params=P_ACUAN,
        notes='R1-R12: jumlah pemesanan, berhasil, volume, unit F2 per status, snapshot wilayah, baris tanpa pasangan, penyebab seleksi, 32 baris F3/tanggal, stok F3 vs as-of OLTP.')
    ktr('tr_etl_selesai', 'Catat run sukses (dibaca dashboard sebagai "ETL terakhir berhasil")',
        [table_input('ringkasan run', SQL_SELESAI, 96, 128), table_output('etl_run', 'etl_run', ['job', 'selesai', 'status', 'n_f1', 'n_f2', 'n_f3', 'catatan'], 320, 128)],
        [('ringkasan run', 'etl_run')])
    print('ktr OK:', sorted(os.listdir(OUT)))


def _entry(name, typ, x, y, extra=''):
    return f"""    <entry>
      <name>{escape(name)}</name>
      <description/>
      <type>{typ}</type>
      <attributes/>
{extra}      <parallel>N</parallel>
      <draw>Y</draw>
      <nr>0</nr>
      <xloc>{x}</xloc>
      <yloc>{y}</yloc>
      <attributes_kjc/>
    </entry>
"""


def _trans(name, x, y):
    return _entry(name, 'TRANS', x, y, f"""      <specification_method>filename</specification_method>
      <trans_object_id/>
      <filename>${{Internal.Entry.Current.Directory}}/{name}.ktr</filename>
      <transname/>
      <arg_from_previous>N</arg_from_previous><params_from_previous>N</params_from_previous><exec_per_row>N</exec_per_row>
      <clear_rows>N</clear_rows><clear_files>N</clear_files><set_logfile>N</set_logfile><logfile/><logext/>
      <add_date>N</add_date><add_time>N</add_time><loglevel>Basic</loglevel><cluster>N</cluster><slave_server_name/>
      <set_append_logfile>N</set_append_logfile><wait_until_finished>Y</wait_until_finished><follow_abort_remote>N</follow_abort_remote>
      <create_parent_folder>N</create_parent_folder><logging_remote_work>N</logging_remote_work>
      <run_configuration>Pentaho local</run_configuration>
      <parameters><pass_all_parameters>Y</pass_all_parameters></parameters>
""")


def kjb():
    tahap = [('tr_dim_waktu', 'tr_dim_profil', 'tr_dim_golongan', 'tr_dim_komponen', 'tr_dim_wilayah', 'tr_peta_pendonor'),
             ('tr_fact_pelayanan', 'tr_fact_unit_darah', 'tr_fact_persediaan_harian'),
             ('tr_cek_rekonsiliasi', 'tr_etl_selesai')]
    urut = [t for grp in tahap for t in grp]
    pos = {}
    x = 160
    for grp_i, grp in enumerate(tahap):
        for i, t in enumerate(grp):
            pos[t] = (x, 96 + grp_i * 128)
            x += 144
        x = 160
    ents = [_entry('START', 'SPECIAL', 32, 96, """      <start>Y</start><dummy>N</dummy><repeat>N</repeat><schedulerType>0</schedulerType>
      <intervalSeconds>0</intervalSeconds><intervalMinutes>60</intervalMinutes><hour>12</hour><minutes>0</minutes><weekDay>1</weekDay><DayOfMonth>1</DayOfMonth>
""")]
    ents += [_trans(t, *pos[t]) for t in urut]
    ents.append(_entry('Success', 'SUCCESS', 160 + 2 * 144, 96 + 2 * 128))
    chain = ['START'] + urut + ['Success']
    hops = ''.join(f"""    <hop><from>{a}</from><to>{b}</to><from_nr>0</from_nr><to_nr>0</to_nr><enabled>Y</enabled><evaluation>Y</evaluation><unconditional>{'Y' if a == 'START' else 'N'}</unconditional></hop>
""" for a, b in zip(chain, chain[1:]))
    params = P_WAKTU + P_FOKUS + P_F3 + P_ACUAN
    p = ''.join(f"    <parameter><name>{n}</name><default_value>{d}</default_value><description>{escape(t)}</description></parameter>\n" for n, d, t in params)
    xml = f"""<?xml version="1.0" encoding="UTF-8"?>
<job>
  <name>jb_demo_muat_penuh</name>
  <description>START -> 5 dimensi + peta pseudonim -> F1, F2, F3 -> rekonsiliasi -> catat run -> Success (berhenti pada kegagalan)</description>
  <extended_description>DW DEMO UDD — DATA SINTETIS/DEMO</extended_description>
  <job_version/>
  <directory>/</directory>
  <created_user>CLAUDE-DEMO</created_user>
  <modified_user>CLAUDE-DEMO</modified_user>
  <parameters>
{p}  </parameters>
  <slaveservers/>
  <job-log-table><connection/><schema/><table/><size_limit_lines/><interval/><timeout_days/></job-log-table>
  <jobentry-log-table><connection/><schema/><table/><timeout_days/></jobentry-log-table>
  <channel-log-table><connection/><schema/><table/><timeout_days/></channel-log-table>
  <checkpoint-log-table><connection/><schema/><table/><timeout_days/></checkpoint-log-table>
  <pass_batchid>N</pass_batchid>
  <shared_objects_file/>
  <entries>
{''.join(ents)}  </entries>
  <hops>
{hops}  </hops>
  <notepads/>
  <attributes/>
</job>
"""
    with open(os.path.join(OUT, 'jb_demo_muat_penuh.kjb'), 'w', encoding='utf-8', newline='\n') as f:
        f.write(xml)
    print('kjb OK')


if __name__ == '__main__':
    main()
    kjb()
