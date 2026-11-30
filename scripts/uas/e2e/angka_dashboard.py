"""Ambil angka yang tampil di /admin/analitik (KPI, tabel hasil, wilayah, persediaan) sebagai JSON untuk dibandingkan sebelum/sesudah.
Pemakaian: py -3.12 angka_dashboard.py <base_url> <out.json>. Sandi akun sintetis dibaca dari folder rahasia, tidak dicetak."""
import json, pathlib, re, sys
from playwright.sync_api import sync_playwright

BASE, OUT = sys.argv[1], pathlib.Path(sys.argv[2])
SECRETS = pathlib.Path(r'C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\sintetis_passwords.txt')
pw = {l.split()[0]: l.split()[2] for l in SECRETS.read_text(encoding='utf-8').splitlines() if l.split()[:1] in (['ADMIN'], ['PETUGAS'], ['PENDONOR'])}
URL = ['', '?tahun=2025', '?tahun=2025&abo=O', '?level=kota&induk=KOTA_FOKUS', '?level=kecamatan&induk=35.78',
       '?level=kelurahan&induk=35.78.03', '?level=kelurahan&induk=35.78.01', '?tanggal=2026-10-31', '?tanggal=2026-10-31&abo=O']


def angka(t):
    return re.sub(r'\s+', ' ', t.replace('*', '')).strip()


hasil = {}
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page()
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'sintetis.admin@contoh.test'); pg.fill('input[name=password]', pw['ADMIN'])
    pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
    for u in URL:
        pg.goto(BASE + '/admin/analitik' + u); pg.wait_for_load_state('networkidle')
        r = {'kpi': [angka(x) for x in pg.locator('.summary-value').all_inner_texts()]}
        for sec in ['pelayanan', 'domisili', 'persediaan']:
            rows = pg.locator(f'section:has(#{sec}) table tbody tr')
            r[sec] = [angka(rows.nth(i).inner_text()) for i in range(rows.count())]
        hasil[u or '/'] = r
    b.close()
OUT.write_text(json.dumps(hasil, ensure_ascii=False, indent=1), encoding='utf-8')
print('halaman', len(hasil))
