"""E2E G2 (DB TEST 3307, data sintetis): registrasi dengan pilihan wilayah bertingkat (AJAX) -> pendaftaran jadwal donor ->
snapshot domisili -> ubah domisili di profil -> snapshot pendaftaran tetap. Sesudahnya baris uji dihapus dan checksum
tabel OLTP/DW (kecuali sesi) harus sama dengan sebelum uji. Sandi akun uji dibangkitkan acak dan tidak dicetak.
Pemakaian: python -I e2e_wilayah_snapshot.py <base_url> <dir_bukti> <root.cnf>"""
import secrets, subprocess, sys, pathlib, time
from playwright.sync_api import sync_playwright

BASE, OUT, CNF = sys.argv[1], pathlib.Path(sys.argv[2]), sys.argv[3]
OUT.mkdir(parents=True, exist_ok=True)
MYSQL = r'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe'
TAG = time.strftime('%Y%m%d%H%M%S')
EMAIL = f'uji.e2e.wilayah.{TAG}@contoh.test'
NIK = '99' + TAG  # 16 digit, awalan 99 = penanda uji
SANDI = secrets.token_urlsafe(18)
KEL1, KEL2 = '35.78.03.1001', '35.78.03.1002'
LEWATI = {'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs'}
hasil = []

def q(sql):
    # --database wajib: DELETE multi-tabel beralias gagal (ERROR 1046) tanpa database default
    r = subprocess.run([MYSQL, f'--defaults-file={CNF}', '--database=udd_g2_test', '-N', '-B', '-e', sql], capture_output=True, text=True)
    if r.returncode:
        raise SystemExit('SQL gagal: ' + r.stderr.strip())
    return r.stdout.strip()

def checksum():
    out = {}
    for db in ['udd_g2_test', 'udd_dw_demo']:
        tabs = q(f"SELECT GROUP_CONCAT(CONCAT('`',table_schema,'`.`',table_name,'`')) FROM information_schema.tables "
                 f"WHERE table_schema='{db}' AND table_type='BASE TABLE' AND table_name NOT IN ({','.join(repr(t) for t in LEWATI)})")
        for line in q(f'CHECKSUM TABLE {tabs} EXTENDED').splitlines():
            k, v = line.split('\t')
            out[k] = v
    return out

def cek(nama, ok, info=''):
    hasil.append(bool(ok)); print(('PASS ' if ok else 'FAIL ') + nama + (f' ({info})' if info else ''), flush=True)

def pilih(pg, nama, nilai):
    pg.wait_for_selector(f'select[name={nama}] option[value="{nilai}"]', state='attached', timeout=15000)
    pg.select_option(f'select[name={nama}]', nilai)

sebelum = checksum()
print(f'checksum sebelum: {len(sebelum)} tabel (tanpa {sorted(LEWATI)})')
try:
    with sync_playwright() as p:
        b = p.chromium.launch(); pg = b.new_page(viewport={'width': 1280, 'height': 900})
        pg.goto(BASE + '/register'); pg.wait_for_load_state('networkidle')
        for k, v in {'email': EMAIL, 'password': SANDI, 'password_confirmation': SANDI, 'nik': NIK, 'nama_lengkap': 'Uji E2E Wilayah',
                     'tanggal_lahir': '1995-05-05', 'tempat_lahir': 'Surabaya', 'alamat': 'Jl. Contoh Uji 1', 'nomor_telepon': '080000000001'}.items():
            pg.fill(f'[name={k}]', v)
        pg.select_option('[name=jenis_kelamin]', 'PEREMPUAN')
        pilih(pg, 'kode_provinsi', '35'); pilih(pg, 'kode_kabupaten_kota', '35.78'); pilih(pg, 'kode_kecamatan', '35.78.03'); pilih(pg, 'kode_kelurahan', KEL1)
        cek('W1 dropdown bertingkat terisi lewat AJAX sampai kelurahan', pg.input_value('select[name=kode_kelurahan]') == KEL1)
        pg.screenshot(path=str(OUT / 'W01_registrasi_domisili_terpilih.png'), full_page=True)
        pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        idp = q(f"SELECT p.id_pendonor FROM udd_g2_test.pendonor p JOIN udd_g2_test.akun a USING(id_akun) WHERE a.email='{EMAIL}'")
        cek('W2 registrasi tersimpan dengan domisili kelurahan', idp and q(f'SELECT kode_kelurahan FROM udd_g2_test.pendonor WHERE id_pendonor={idp}') == KEL1, f'url={pg.url}')
        if 'login' in pg.url:
            pg.fill('input[name=email]', EMAIL); pg.fill('input[name=password]', SANDI); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        pg.goto(BASE + '/pendonor/jadwal'); pg.wait_for_load_state('networkidle')
        pg.locator('button', has_text='Daftar pada Jadwal Ini').first.click(); pg.wait_for_load_state('networkidle')
        pg.screenshot(path=str(OUT / 'W02_pendaftaran_jadwal_berhasil.png'), full_page=True)
        snap = q(f'SELECT kode_kelurahan_saat_pesan FROM udd_g2_test.pemesanan_donor WHERE id_pendonor={idp}') if idp else ''
        cek('W3 pendaftaran jadwal menyimpan snapshot domisili', snap == KEL1, f'snapshot={snap}')
        pg.goto(BASE + '/pendonor/profil'); pg.wait_for_load_state('networkidle')
        pilih(pg, 'kode_kelurahan', KEL2)
        pg.locator('button', has_text='Simpan Perubahan').click(); pg.wait_for_load_state('networkidle')
        pg.screenshot(path=str(OUT / 'W03_profil_domisili_diubah.png'), full_page=True)
        baru = q(f'SELECT kode_kelurahan FROM udd_g2_test.pendonor WHERE id_pendonor={idp}') if idp else ''
        snap2 = q(f'SELECT kode_kelurahan_saat_pesan FROM udd_g2_test.pemesanan_donor WHERE id_pendonor={idp}') if idp else ''
        cek('W4 profil mengubah domisili pendonor', baru == KEL2, f'baru={baru}')
        cek('W5 snapshot pendaftaran lama tidak ikut berubah', snap2 == KEL1, f'snapshot={snap2}')
        b.close()
finally:
    idp = q(f"SELECT p.id_pendonor FROM udd_g2_test.pendonor p JOIN udd_g2_test.akun a USING(id_akun) WHERE a.email='{EMAIL}'")
    if idp:
        q(f'DELETE k FROM udd_g2_test.jawaban_kuesioner k JOIN udd_g2_test.kuesioner_pradonasi kp USING(id_kuesioner) JOIN udd_g2_test.pemesanan_donor pd USING(id_pemesanan) WHERE pd.id_pendonor={idp}'
          f'; DELETE kp FROM udd_g2_test.kuesioner_pradonasi kp JOIN udd_g2_test.pemesanan_donor pd USING(id_pemesanan) WHERE pd.id_pendonor={idp}'
          f'; DELETE FROM udd_g2_test.pemberitahuan WHERE id_pendonor={idp}; DELETE FROM udd_g2_test.pemesanan_donor WHERE id_pendonor={idp}'
          f'; DELETE FROM udd_g2_test.pendonor WHERE id_pendonor={idp}')
    q(f"DELETE FROM udd_g2_test.akun WHERE email='{EMAIL}'")
    sesudah = checksum()
    beda = sorted(k for k in sebelum if sebelum[k] != sesudah.get(k))
    cek('W6 pembersihan: checksum OLTP dan DW sama dengan sebelum uji', not beda, f'beda={beda}')
print(f'RINGKAS wilayah: {sum(hasil)} PASS / {len(hasil) - sum(hasil)} FAIL')
sys.exit(0 if hasil and all(hasil) else 1)
