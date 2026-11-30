"""Screenshot final dashboard Analisis Donor (data sintetis, localhost). Sandi dari folder rahasia, tidak dicetak.
D01 bagian atas, D02 kecamatan Kota Surabaya, D03 kelurahan Rungkut, D04 persediaan 31-10-2026."""
import pathlib, sys
from playwright.sync_api import sync_playwright

BASE, OUT = sys.argv[1], pathlib.Path(sys.argv[2])
OUT.mkdir(parents=True, exist_ok=True)
SECRETS = pathlib.Path(r'C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME\poc\secrets\sintetis_passwords.txt')
pw = {l.split()[0]: l.split()[2] for l in SECRETS.read_text(encoding='utf-8').splitlines() if l.split()[:1] in (['ADMIN'],)}


def potret(pg, sel, nama):
    # full_page + clip: elemen fixed tersembunyi (skip-link) tidak ikut terekam seperti pada screenshot elemen yang panjang
    pg.screenshot(path=str(OUT / nama), full_page=True, clip=pg.locator(sel).first.bounding_box())


def buka(pg, url):
    pg.goto(BASE + url); pg.wait_for_load_state('networkidle')
    pg.evaluate('document.activeElement && document.activeElement.blur()'); pg.mouse.move(0, 0)


with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={'width': 1366, 'height': 900})
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'sintetis.admin@contoh.test'); pg.fill('input[name=password]', pw['ADMIN'])
    pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
    buka(pg, '/admin/analitik'); pg.screenshot(path=str(OUT / 'D01_bagian_atas_ringkas.png'))
    buka(pg, '/admin/analitik?level=kecamatan&induk=35.78'); potret(pg, 'section:has(#domisili)', 'D02_kecamatan_kota_surabaya.png')
    buka(pg, '/admin/analitik?level=kelurahan&induk=35.78.03'); potret(pg, 'section:has(#domisili)', 'D03_kelurahan_rungkut.png')
    buka(pg, '/admin/analitik?tanggal=2026-10-31'); potret(pg, 'section:has(#persediaan)', 'D04_persediaan_2026-10-31_tanpa_bintang.png')
    b.close()
print('ok 4 screenshot')
