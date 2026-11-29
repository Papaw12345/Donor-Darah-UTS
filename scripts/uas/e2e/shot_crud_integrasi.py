"""Screenshot halaman CRUD/operasional existing pada salinan integrasi, per peran (data sintetis, hanya GET, tanpa kirim form).
Pemakaian: python -I shot_crud_integrasi.py <base_url> <dir_bukti>"""
import sys, pathlib
from playwright.sync_api import sync_playwright

BASE, OUT = sys.argv[1], pathlib.Path(sys.argv[2]); OUT.mkdir(parents=True, exist_ok=True)
SECRETS = pathlib.Path(__file__).resolve().parent.parent / 'poc' / 'secrets' / 'sintetis_passwords.txt'
pw = {l.split()[0]: l.split()[2] for l in SECRETS.read_text(encoding='utf-8').splitlines() if l.split()[:1] in (['ADMIN'], ['PETUGAS'], ['PENDONOR'])}
AKUN = {'ADMIN': 'sintetis.admin@contoh.test', 'PETUGAS': 'sintetis.petugas01@contoh.test', 'PENDONOR': 'sintetis.p00001@contoh.test'}
HALAMAN = [('ADMIN', 'R03_admin_jadwal_crud', '/admin/jadwal', 'Jadwal'),
           ('ADMIN', 'R04_admin_petugas_crud', '/admin/petugas', 'Petugas'),
           ('PETUGAS', 'R05_petugas_dashboard', '/petugas', 'Persediaan'),
           ('PETUGAS', 'R06_petugas_checkin', '/petugas/check-in', 'Check-in'),
           ('PENDONOR', 'R07_pendonor_jadwal', '/pendonor/jadwal', 'Jadwal')]
hasil = []
with sync_playwright() as p:
    b = p.chromium.launch()
    for peran in AKUN:
        ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
        pg.goto(BASE + '/login'); pg.fill('input[name=email]', AKUN[peran]); pg.fill('input[name=password]', pw[peran])
        pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        for per, nama, url, teks in HALAMAN:
            if per != peran:
                continue
            r = pg.goto(BASE + url); pg.wait_for_load_state('networkidle')
            ok = r.status == 200 and teks.lower() in pg.inner_text('body').lower() and 'Server Error' not in pg.inner_text('body')
            hasil.append(ok); print(('PASS ' if ok else 'FAIL ') + f'{nama} {peran} GET {url} HTTP {r.status}', flush=True)
            pg.screenshot(path=str(OUT / f'{nama}.png'), full_page=True)
        ctx.close()
    b.close()
print(f'RINGKAS crud: {sum(hasil)} PASS / {len(hasil) - sum(hasil)} FAIL')
sys.exit(0 if all(hasil) else 1)
