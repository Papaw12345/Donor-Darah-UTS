"""Pemeriksaan integritas READ-ONLY MySQL TEST 3307 (OLTP sintetis udd_g2_test + DW udd_dw_demo).
Kredensial dibaca dari root.cnf (path argumen) oleh klien mysql; tidak dicetak. Keluaran hanya agregat."""
import subprocess, sys

MYSQL = r'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe'
CNF = sys.argv[1]

def q(sql):
    r = subprocess.run([MYSQL, f'--defaults-file={CNF}', '-N', '-B', '-e', sql], capture_output=True, text=True)
    if r.returncode:
        raise SystemExit('SQL gagal: ' + r.stderr.strip())
    return [l.split('\t') for l in r.stdout.strip().splitlines() if l]

gagal = 0
def cek(nama, ok, info=''):
    global gagal
    gagal += not ok
    print(('PASS ' if ok else 'FAIL ') + nama + (f' ({info})' if info else ''))

# 1. FK orphan di OLTP: semua FK terdaftar
fks = q("""SELECT k.table_name, k.column_name, k.referenced_table_name, k.referenced_column_name
           FROM information_schema.key_column_usage k
           WHERE k.table_schema='udd_g2_test' AND k.referenced_table_name IS NOT NULL ORDER BY 1,2""")
orphan_total = 0
for t, c, rt, rc in fks:
    n = int(q(f"SELECT COUNT(*) FROM udd_g2_test.`{t}` a LEFT JOIN udd_g2_test.`{rt}` b ON a.`{c}`=b.`{rc}` "
              f"WHERE a.`{c}` IS NOT NULL AND b.`{rc}` IS NULL")[0][0])
    orphan_total += n
    if n:
        print(f'   orphan {t}.{c} -> {rt}.{rc}: {n}')
cek(f'OLTP: {len(fks)} foreign key tanpa baris yatim', orphan_total == 0, f'yatim={orphan_total}')

# 2. Jumlah baris OLTP utama (data sintetis)
for t, n in q("""SELECT table_name, table_rows FROM information_schema.tables WHERE table_schema='udd_g2_test' AND table_type='BASE TABLE' ORDER BY 1"""):
    pass
for t in ['akun', 'pendonor', 'petugas', 'jadwal_pelayanan', 'pemesanan_donor', 'kuesioner_pradonasi', 'seleksi_donor',
          'penyumbangan', 'unit_komponen_darah', 'wilayah_administrasi']:
    print(f'   {t}: {q(f"SELECT COUNT(*) FROM udd_g2_test.`{t}`")[0][0]} baris')

# 3. Aturan bisnis lintas tabel (status konsisten)
n = q("SELECT COUNT(*) FROM udd_g2_test.penyumbangan y JOIN udd_g2_test.seleksi_donor s USING(id_seleksi) WHERE s.keputusan_seleksi<>'LAYAK'")[0][0]
cek('OLTP: penyumbangan hanya dari seleksi LAYAK', n == '0', f'pelanggaran={n}')
n = q("SELECT COUNT(*) FROM udd_g2_test.unit_komponen_darah u JOIN udd_g2_test.penyumbangan y USING(id_penyumbangan) WHERE y.hasil_penyumbangan<>'BERHASIL'")[0][0]
cek('OLTP: unit komponen hanya dari penyumbangan BERHASIL', n == '0', f'pelanggaran={n}')
n = q("SELECT COUNT(*) FROM udd_g2_test.akun WHERE email NOT LIKE '%@contoh.test' AND email NOT LIKE '%@udd.test'")[0][0]
cek('OLTP: seluruh akun memakai domain sintetis @contoh.test atau akun demo @udd.test', n == '0', f'tidak sesuai={n}')

# 4. DW: kelengkapan kunci dimensi pada fakta
for fact, dims in {'fact_pelayanan_donor': ['waktu', 'wilayah', 'profil'],
                   'fact_unit_darah': ['waktu', 'komponen', 'golongan'],
                   'fact_persediaan_harian': ['waktu', 'golongan', 'komponen']}.items():
    for d in dims:
        n = q(f"SELECT COUNT(*) FROM udd_dw_demo.{fact} f LEFT JOIN udd_dw_demo.dim_{d} x USING(sk_{d}) WHERE x.sk_{d} IS NULL")[0][0]
        cek(f'DW: {fact}.sk_{d} ada di dim_{d}', n == '0', f'yatim={n}')
rows = dict(q("""SELECT 'f1',COUNT(*) FROM udd_dw_demo.fact_pelayanan_donor UNION ALL SELECT 'f2',COUNT(*) FROM udd_dw_demo.fact_unit_darah
                 UNION ALL SELECT 'f3',COUNT(*) FROM udd_dw_demo.fact_persediaan_harian"""))
cek('DW: jumlah baris fakta F1=1278 F2=1708 F3=34304', rows == {'f1': '1278', 'f2': '1708', 'f3': '34304'}, str(rows))
n = q("SELECT COUNT(*) - COUNT(DISTINCT id_unit) FROM udd_dw_demo.fact_unit_darah")[0][0]
cek('DW: grain F2 unik (satu baris per unit)', n == '0', f'duplikat={n}')
n = q("SELECT COUNT(*) - COUNT(DISTINCT sk_waktu, sk_golongan, sk_komponen) FROM udd_dw_demo.fact_persediaan_harian")[0][0]
cek('DW: grain F3 unik (tanggal x golongan x komponen)', n == '0', f'duplikat={n}')

# 5. Rekonsiliasi DW vs OLTP independen
sql = open(sys.argv[2], encoding='utf-8').read()
for kpi, dw, oltp in q(sql):
    if oltp == 'NULL':
        print(f'   INFO {kpi}: dw={dw} (pembanding MDX)')
        continue
    cek(f'Rekonsiliasi {kpi}', dw == oltp, f'dw={dw} oltp={oltp}')

print(f'RINGKASAN gagal={gagal}')
sys.exit(1 if gagal else 0)
