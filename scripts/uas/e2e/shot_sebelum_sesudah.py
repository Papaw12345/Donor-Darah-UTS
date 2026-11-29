"""Screenshot sebelum (main@d6cd6dd, SQLite sementara) dan sesudah (DEVELOPMENT) untuk form registrasi.
Tidak mengisi atau mengirim form. Pemakaian: python -I shot_sebelum_sesudah.py <dir_bukti>"""
import sys, pathlib
from playwright.sync_api import sync_playwright

OUT = pathlib.Path(sys.argv[1]); OUT.mkdir(parents=True, exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch()
    for nama, url in [('C01_registrasi_sebelum_main_d6cd6dd', 'http://127.0.0.1:8013/register'),
                      ('C02_registrasi_sesudah_dev_g2', 'http://127.0.0.1:8010/register')]:
        pg = b.new_page(viewport={'width': 1280, 'height': 900})
        r = pg.goto(url); pg.wait_for_load_state('networkidle')
        teks = pg.inner_text('body')
        print(nama, 'HTTP', r.status, '| field domisili:', all(x in teks for x in ['Provinsi', 'Kabupaten', 'Kecamatan', 'Kelurahan']))
        pg.screenshot(path=str(OUT / f'{nama}.png'), full_page=True)
    b.close()
