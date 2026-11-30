"""E2E halaman Analisis Pelayanan Donor dan Persediaan Darah + regresi halaman per peran (DATA SINTETIS/DEMO, localhost).
Kata sandi akun sintetis dibaca dari file rahasia, tidak dicetak. Pemakaian:
  python -I e2e_analisis_v2.py <base_url> <normal|dw_mati> <dir_bukti>"""
import re, sys, pathlib
from playwright.sync_api import sync_playwright

BASE, MODE, OUT = sys.argv[1], sys.argv[2], pathlib.Path(sys.argv[3])
OUT.mkdir(parents=True, exist_ok=True)
SECRETS = pathlib.Path(__file__).resolve().parent.parent / 'poc' / 'secrets' / 'sintetis_passwords.txt'
pw = {l.split()[0]: l.split()[2] for l in SECRETS.read_text(encoding='utf-8').splitlines() if l.split()[:1] in (['ADMIN'], ['PETUGAS'], ['PENDONOR'])}
TERLARANG = ['—', 'REKONSTRUKSI_MODEL', 'drill', 'distinct', '(F1', '(F3', '(F4', 'Jenis baris', 'jb_demo', 'Pemesan']
hasil = []

def cek(nama, kondisi):
    hasil.append((nama, bool(kondisi)))
    print(('PASS ' if kondisi else 'FAIL ') + nama, flush=True)

def login(page, email, sandi):
    page.goto(BASE + '/login')
    page.fill('input[name=email]', email)
    page.fill('input[name=password]', sandi)
    page.click('button[type=submit]')
    page.wait_for_load_state('networkidle')

def kpi(page, label):
    item = page.locator('div.dashboard-summary-item', has=page.locator('dt', has_text=label))
    return item.locator('dd').inner_text().strip() if item.count() == 1 else f'<{item.count()} kartu>'

def baris(page, sel, teks):
    return page.locator(f'{sel} tbody tr', has_text=teks).first.inner_text()

def ke(page, url):
    r = page.goto(BASE + url)
    page.wait_for_load_state('networkidle')
    return r.status

with sync_playwright() as p:
    b = p.chromium.launch()
    page = b.new_context(viewport={'width': 1280, 'height': 900}).new_page()
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    login(page, 'sintetis.admin@contoh.test', pw['ADMIN'])
    cek('ADMIN login -> /admin', page.url.rstrip('/').endswith('/admin'))
    cek('navigasi ADMIN memuat "Analisis Donor"', page.locator('a.nav-link', has_text='Analisis Donor').count() == 1)
    st = ke(page, '/admin/analitik')
    cek(f'GET /admin/analitik = {st}', st == 200)

    if MODE == 'dw_mati':
        cek('pesan data analisis tidak dapat dibaca', page.get_by_text('Data analisis sedang tidak dapat dibaca').is_visible())
        page.screenshot(path=str(OUT / 'F10_analisis_dw_mati.png'), full_page=True)
        for url in ['/admin', '/admin/jadwal', '/admin/petugas', '/admin/pertanyaan', '/admin/ambang']:
            cek(f'DW mati, halaman CRUD {url} tetap 200', ke(page, url) == 200)
    else:
        html = page.content()
        bocor = [t for t in TERLARANG if t in html]
        cek(f'tidak ada istilah teknis/em dash di halaman {bocor}', not bocor)
        cek('judul Analisis Donor', page.locator('h1').inner_text().strip() == 'Analisis Donor')
        body = page.inner_text('body')
        cek('bagian atas ringkas: tanpa panel teknis', not any(x in body for x in ['Informasi teknis', 'Pembaruan Data Analisis', 'bukan data pendonor nyata', 'baca-saja']))
        cek('penanda data sintetis + waktu pembaruan tampil', page.locator('.analisis-meta').inner_text().strip().startswith('Data sintetis · Diperbarui '))
        cek('tanpa identitas pendonor di halaman (NIK 16 digit / email pendonor)', not re.search(r'\b\d{16}\b|sintetis\.p\d{5}@', html))
        harap = {'Pendaftaran jadwal donor': '1.266', 'Pendonor yang mendaftar jadwal': '408', 'Tingkat kehadiran pendonor': '82,0%',
                 'berakhir dengan donor berhasil': '65,6%', 'Jumlah donor berhasil': '831', 'Pendonor yang berhasil mendonor': '357',
                 'Total volume darah': '331.450', 'Donor gagal saat pengambilan': '46'}
        for label, nilai in harap.items():
            v = kpi(page, label)
            cek(f'kartu "{label}" = {nilai} (tampil {v})', v == nilai)
        cek('hasil akhir pendaftaran: total 1.266', '1.266' in baris(page, 'section:has(#pelayanan) table', 'Total pendaftaran'))
        cek('grafik tahapan pelayanan ada (5 batang)', page.locator('section:has(#pelayanan) svg[aria-label*="tahapan"] rect').count() == 5)
        cek('tren per tahun saat semua tahun', page.get_by_text('Tren pendaftaran dan kehadiran per tahun').is_visible())
        page.screenshot(path=str(OUT / 'F01_analisis_semua_tahun.png'), full_page=True)

        ke(page, '/admin/analitik?tahun=2025')
        cek('tahun 2025: pendaftaran 389', kpi(page, 'Pendaftaran jadwal donor') == '389')
        cek('tahun 2025: judul tren per bulan 2025', page.get_by_text('Tren pendaftaran dan kehadiran per bulan, tahun 2025').is_visible())
        page.screenshot(path=str(OUT / 'F02_filter_tahun_2025.png'), full_page=True)
        page.select_option('#abo', 'O'); page.click('section:has(#filter) button[type=submit]'); page.wait_for_load_state('networkidle')
        cek('golongan O 2025: donor berhasil 100', kpi(page, 'Jumlah donor berhasil') == '100')
        cek('golongan O 2025: volume 39.400', kpi(page, 'Total volume darah') == '39.400')
        cek('golongan O 2025: pendonor berhasil 75', kpi(page, 'Pendonor yang berhasil mendonor') == '75')
        cek('golongan tidak mengubah pelayanan (tetap 389)', kpi(page, 'Pendaftaran jadwal donor') == '389')
        page.screenshot(path=str(OUT / 'F03_filter_2025_golongan_O.png'), full_page=True)

        ke(page, '/admin/analitik')
        dom = 'section:has(#domisili)'
        t = page.locator(f'{dom} table').inner_text()
        cek('sebaran: 799 / 339 / 128', all(x in t for x in ['799', '339', '128']))
        page.locator(f'{dom} tbody tr', has_text='kota fokus').get_by_role('link').click(); page.wait_for_load_state('networkidle')
        cek('rincian kota fokus -> Kota Surabaya', 'Kota Surabaya' in page.locator(f'{dom} table').inner_text())
        page.locator(f'{dom} tbody tr', has_text='Kota Surabaya').get_by_role('link').click(); page.wait_for_load_state('networkidle')
        cek('rincian kecamatan: Rungkut 45', re.search(r'Rungkut\s+45\b', page.locator(f'{dom} table').inner_text()) is not None)
        cek('jalur wilayah menampilkan Kota Surabaya', 'Kota Surabaya' in page.locator('nav.jalur-wilayah').inner_text())
        cek('kecamatan Kota Surabaya tampil sendiri-sendiri (tanpa baris digabung)', 'digabung' not in page.locator(f'{dom} table').inner_text())
        page.locator(dom).screenshot(path=str(OUT / 'F04_rincian_kecamatan.png'))
        page.locator(f'{dom} tbody tr', has_text='Rungkut').first.get_by_role('link').click(); page.wait_for_load_state('networkidle')
        sel = [r.locator('td').all_inner_texts() for r in page.locator(f'{dom} tbody tr').all()]
        daftar = sum(int(c[1].replace('.', '')) for c in sel)
        cek(f'rincian kelurahan Rungkut lengkap: {len(sel)} kelurahan, jumlah pendaftaran {daftar} = 45, tanpa baris digabung',
            len(sel) > 1 and daftar == 45 and not any('digabung' in c[0] for c in sel))
        page.locator(dom).screenshot(path=str(OUT / 'F05_rincian_kelurahan_rungkut.png'))
        page.get_by_role('link', name='Kembali ke tingkat sebelumnya').click(); page.wait_for_load_state('networkidle')
        cek('kembali ke tingkat kecamatan', 'level=kecamatan' in page.url)

        ke(page, '/admin/analitik?tanggal=2026-10-31')
        per = 'section:has(#persediaan)'
        cek('persediaan FFP 2026-10-31 = 49', re.search(r'\t49\t', baris(page, f'{per} table', 'FFP')) is not None)
        cek('angka persediaan tanpa tanda *', re.search(r'\d\*', page.locator(f'{per} table').first.inner_text()) is None)
        cek('keterangan dihitung dari riwayat unit', 'bukan hasil pencatatan stok harian secara langsung' in page.locator(per).inner_text())
        page.locator(per).screenshot(path=str(OUT / 'F06_persediaan_2026-10-31.png'))
        ke(page, '/admin/analitik?tanggal=2023-06-01')
        cek('tanggal tanpa data persediaan: dijelaskan, bukan nol', page.get_by_text('Data persediaan untuk tanggal ini tidak tersedia').is_visible())
        ke(page, '/admin/analitik?tahun=2030')
        cek('tahun tanpa data: status kosong', page.get_by_text('Belum ada data pelayanan untuk periode ini.').is_visible())
        page.screenshot(path=str(OUT / 'F07_tahun_tanpa_data.png'), full_page=True)
        cek('input tidak valid tidak 500', ke(page, '/admin/analitik?tahun=abc') < 500)
        cek('level tidak valid tidak 500', ke(page, '/admin/analitik?level=provinsi&induk=35') < 500)

        # regresi halaman ADMIN existing + CRUD jadwal (buat lalu hapus) pada DB TEST
        for url in ['/admin', '/admin/petugas', '/admin/jadwal', '/admin/pertanyaan', '/admin/ambang']:
            cek(f'ADMIN {url} = 200', ke(page, url) == 200)
        ke(page, '/admin/jadwal/create')
        page.fill('input[name=tanggal]', '2027-01-15'); page.fill('input[name=jam_mulai]', '09:00'); page.fill('input[name=jam_selesai]', '12:00')
        page.fill('input[name=kapasitas]', '7'); page.click('main button[type=submit]'); page.wait_for_load_state('networkidle')
        cek('CRUD jadwal: simpan berhasil', 'berhasil' in page.inner_text('body').lower() and '/admin/jadwal' in page.url)
        ke(page, '/admin/jadwal?sort=tanggal&direction=desc')
        row = page.locator('tbody tr', has_text='2027')
        if row.count() == 0:
            ke(page, '/admin/jadwal')
            row = page.locator('tbody tr', has_text='2027')
        cek('CRUD jadwal: jadwal 2027 tampil di daftar', row.count() == 1)
        if row.count() == 1:
            row.get_by_role('button', name='Hapus').click(); page.wait_for_load_state('networkidle')
            cek('CRUD jadwal: hapus berhasil', 'berhasil' in page.inner_text('body').lower())

        # peran lain
        pg = b.new_context().new_page()
        login(pg, 'sintetis.petugas01@contoh.test', pw['PETUGAS'])
        cek('PETUGAS /admin/analitik = 403', ke(pg, '/admin/analitik') == 403)
        for url in ['/petugas', '/petugas/persediaan', '/petugas/persediaan-rendah']:
            cek(f'PETUGAS {url} = 200', ke(pg, url) == 200)
        pd = b.new_context().new_page()
        login(pd, sys.argv[4] if len(sys.argv) > 4 else 'sintetis.p00001@contoh.test', pw['PENDONOR'])
        cek('PENDONOR /admin/analitik = 403', ke(pd, '/admin/analitik') == 403)
        for url in ['/pendonor', '/pendonor/jadwal', '/pendonor/riwayat']:
            cek(f'PENDONOR {url} = 200', ke(pd, url) == 200)
        tamu = b.new_context().new_page()
        ke(tamu, '/admin/analitik')
        cek('tamu diarahkan ke login', tamu.url.endswith('/login'))
    cek(f'tidak ada error JavaScript {errors[:1]}', not errors)
    b.close()

gagal = [n for n, ok in hasil if not ok]
print(f'RINGKAS {MODE}: {len(hasil) - len(gagal)} PASS / {len(gagal)} FAIL')
sys.exit(1 if gagal else 0)
