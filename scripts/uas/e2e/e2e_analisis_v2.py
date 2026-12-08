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
    item = page.locator('div.dashboard-summary-item', has=page.locator('dt', has_text=re.compile('^' + re.escape(label) + '$')))
    return item.locator('dd.summary-value').inner_text().strip() if item.count() == 1 else f'<{item.count()} kartu>'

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
    login(page, 'admin@udd.test', pw['ADMIN'])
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
        cek('penanda data sintetis + waktu pembaruan tampil', page.locator('.analisis-meta').inner_text().strip().startswith('Data sintetis, diperbarui '))
        cek('tanpa identitas pendonor di halaman (NIK 16 digit / email pendonor)', not re.search(r'\b\d{16}\b|sintetis\.p\d{5}@', html))
        # angka pembanding = SQL DW (docs/uas/evidence/ui_dashboard_final/11-15_*.txt), revisi D1-D11 8 Desember 2026
        harap = {'Total pendaftaran donor darah': '1.278', 'Total pendonor': '411', 'Tingkat kehadiran': '81,8%',
                 'Tingkat donor berhasil': '66,9%', 'Unit darah dibuat': '1.708', 'Didistribusikan': '82,9%',
                 'Belum didistribusikan': '74'}
        for label, nilai in harap.items():
            v = kpi(page, label)
            cek(f'kartu "{label}" = {nilai} (tampil {v})', v == nilai)
        tahap = page.locator('[aria-label*="tahapan pendaftaran"] .batang')
        cek('D2 tahapan pendaftaran: 4 tahap + 6 rincian berhenti = 10 batang', tahap.count() == 10)
        cek('D2 tanpa batang "Menjalani seleksi" dan tanpa tabel hasil akhir terpisah', 'Menjalani seleksi' not in body and 'Hasil akhir pendaftaran' not in body)
        cek('D2 tahap Pendaftaran 1.278 (100,0%), tanpa tabel tahapan yang mengulang grafik', '1.278 (100,0%)' in page.locator('[aria-label*="tahapan pendaftaran"] .batang-baris').first.inner_text() and 'Tabel tahapan' not in body)
        angka = lambda: page.locator('svg[aria-label*="pendaftaran donor darah per"] .angka-batang').all_text_contents()
        cek(f'D4 per tahun 452/396/430 (tampil {angka()})', angka() == ['452', '396', '430'])
        cek('D5 kelompok 1-5 kali = 354 (legenda grafik)', '354' in page.locator('.viz-legend span', has_text='1-5 kali').first.inner_text())
        cek('D9 golongan O+ = 136 pendonor', page.locator('[aria-label*="pendonor per golongan"] .batang-baris[title^="Golongan O+: 136 pendonor"]').count() == 1)
        d11 = page.locator('table.matriks-hari')
        cek('D11 matriks 26 pasangan berangka + 6 tanpa jumlah minimum', d11.locator('td[style]').count() == 26 and d11.locator('td.sel-kosong').count() == 6)
        cek('D11 judul pertanyaan dan pembagi hari tercatat', 'Darah yang paling sering hampir habis' in body and 'hari tercatat' in body and 'persen' not in d11.inner_text())
        cek('D11 tanda - dijelaskan: tidak pernah didistribusikan (data sintetis)', '– tidak pernah didistribusikan, kebutuhannya tidak bisa dihitung' in body and 'belum ditetapkan' not in body)
        page.screenshot(path=str(OUT / 'F01_analisis_semua_tahun.png'), full_page=True)
        # tata letak ponsel: halaman tidak lebih lebar dari layar (grafik SVG dan tabel boleh digeser di wadahnya sendiri)
        page.set_viewport_size({'width': 390, 'height': 844}); page.reload(); page.wait_for_load_state('networkidle')
        lebar = page.evaluate('document.documentElement.scrollWidth')
        cek(f'ponsel 390 px: halaman tidak melebar (scrollWidth {lebar})', lebar <= 390)
        page.screenshot(path=str(OUT / 'F08_ponsel_390.png'), full_page=True)
        page.set_viewport_size({'width': 1280, 'height': 900}); page.reload(); page.wait_for_load_state('networkidle')

        # D4 drill-down: klik label tahun 2025 di grafik, lalu roll-up lewat tombol kembali
        page.locator('svg[aria-label*="pendaftaran donor darah per tahun"] a', has_text='2025').click(); page.wait_for_load_state('networkidle')
        cek('D4 drill-down 2025: URL tahun=2025', 'tahun=2025' in page.url)
        cek('D4 judul per bulan 2025', page.locator('#tren').inner_text().strip() == 'Pendaftaran donor darah per bulan, tahun 2025')
        cek(f'D4 Januari-Maret 2025 = 43/29/20 (tampil {angka()[:3]})', angka()[:3] == ['43', '29', '20'])
        cek('tahun 2025: total pendaftaran 396', kpi(page, 'Total pendaftaran donor darah') == '396')
        page.screenshot(path=str(OUT / 'F02_filter_tahun_2025.png'), full_page=True)
        page.get_by_role('link', name='Kembali ke per tahun').click(); page.wait_for_load_state('networkidle')
        cek('D4 roll-up: kembali ke per tahun', page.locator('#tren').inner_text().strip() == 'Pendaftaran donor darah per tahun' and 'tahun=' not in page.url)
        ke(page, '/admin/analitik?tahun=2025')
        page.select_option('#abo', 'O'); page.click('.kepala-analisis button[type=submit]'); page.wait_for_load_state('networkidle')
        cek('golongan O 2025: unit darah dibuat 205', kpi(page, 'Unit darah dibuat') == '205')
        cek('golongan O 2025: didistribusikan 87,8%', kpi(page, 'Didistribusikan') == '87,8%')
        cek('golongan tidak mengubah pelayanan (tetap 396)', kpi(page, 'Total pendaftaran donor darah') == '396')
        page.screenshot(path=str(OUT / 'F03_filter_2025_golongan_O.png'), full_page=True)

        ke(page, '/admin/analitik')
        dom = 'section:has(#domisili)'
        t = page.locator(f'{dom} table').inner_text()
        cek('sebaran: 790 / 331 / 157', all(x in t for x in ['790', '331', '157']))
        page.locator(f'{dom} tbody tr', has_text='kota fokus').get_by_role('link').click(); page.wait_for_load_state('networkidle')
        cek('rincian kota fokus -> Kota Surabaya', 'Kota Surabaya' in page.locator(f'{dom} table').inner_text())
        page.locator(f'{dom} tbody tr', has_text='Kota Surabaya').get_by_role('link').click(); page.wait_for_load_state('networkidle')
        cek('rincian kecamatan: Rungkut 36', re.search(r'Rungkut\s+36\b', page.locator(f'{dom} table').inner_text()) is not None)
        cek('jalur wilayah menampilkan Kota Surabaya', 'Kota Surabaya' in page.locator('nav.jalur-wilayah').inner_text())
        cek('kecamatan Kota Surabaya tampil sendiri-sendiri (tanpa baris digabung)', 'digabung' not in page.locator(f'{dom} table').inner_text())
        page.locator(dom).screenshot(path=str(OUT / 'F04_rincian_kecamatan.png'))
        page.locator(f'{dom} tbody tr', has_text='Rungkut').first.get_by_role('link').click(); page.wait_for_load_state('networkidle')
        sel = [r.locator('td').all_inner_texts() for r in page.locator(f'{dom} tbody tr').all()]
        daftar = sum(int(c[1].replace('.', '')) for c in sel)
        cek(f'rincian kelurahan Rungkut lengkap: {len(sel)} kelurahan, jumlah pendaftaran {daftar} = 36, tanpa baris digabung',
            len(sel) > 1 and daftar == 36 and not any('digabung' in c[0] for c in sel))
        page.locator(dom).screenshot(path=str(OUT / 'F05_rincian_kelurahan_rungkut.png'))
        page.get_by_role('link', name='Kembali ke tingkat sebelumnya').click(); page.wait_for_load_state('networkidle')
        cek('kembali ke tingkat kecamatan', 'level=kecamatan' in page.url)

        ke(page, '/admin/analitik?tanggal=2026-10-31')
        per = 'section:has(#persediaan)'
        cek('persediaan FFP 2026-10-31 = 34', re.search(r'\t34\t', baris(page, f'{per} table', 'FFP')) is not None)
        cek('angka persediaan tanpa tanda *', re.search(r'\d\*', page.locator(f'{per} table').first.inner_text()) is None)
        cek('keterangan dihitung dari riwayat unit', 'dihitung ulang dari riwayat unit darah' in page.locator(per).inner_text())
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
        login(pg, 'petugas1@udd.test', pw['PETUGAS'])
        cek('PETUGAS /admin/analitik = 403', ke(pg, '/admin/analitik') == 403)
        for url in ['/petugas', '/petugas/persediaan', '/petugas/persediaan-rendah']:
            cek(f'PETUGAS {url} = 200', ke(pg, url) == 200)
        pd = b.new_context().new_page()
        login(pd, sys.argv[4] if len(sys.argv) > 4 else 'pendonor@udd.test', pw['PENDONOR'])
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
