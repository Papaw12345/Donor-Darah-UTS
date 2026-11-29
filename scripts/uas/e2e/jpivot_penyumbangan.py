"""Bukti JPivot cube Penyumbangan (Mondrian 3.5, data sintetis): total, drill-down waktu ke tahun, roll-up, dan dice
(tahun 2025 x golongan O). Angka pembanding dari rekonsiliasi SQL DW vs OLTP (D1, D6).
Pemakaian: python -I jpivot_penyumbangan.py <dir_bukti>"""
import re, sys, pathlib
from playwright.sync_api import sync_playwright

OUT = pathlib.Path(sys.argv[1]); OUT.mkdir(parents=True, exist_ok=True)
BASE = 'http://127.0.0.1:8090/mondrian/testpage.jsp?query='
hasil = []

def cek(nama, ok, info=''):
    hasil.append(bool(ok)); print(('PASS ' if ok else 'FAIL ') + nama + (f' ({info})' if info else ''), flush=True)

def ikon(pg, label, jenis):
    return pg.locator(f'xpath=//*[self::th or self::td][.//text()[normalize-space()="{label}"]]//input[contains(@src,"drill-position-{jenis}")]').first

def klik(pg, loc):
    loc.click(); pg.wait_for_load_state('networkidle')

def angka_baris(t, label):
    m = re.search(rf'(?m)^\S*{re.escape(label)}\s+([\d,]+)', t)
    return int(m.group(1).replace(',', '')) if m else None

with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={'width': 1400, 'height': 900})
    pg.goto(BASE + 'demo_penyumbangan'); pg.wait_for_load_state('networkidle')
    t = pg.inner_text('body')
    cek('J08 Penyumbangan total: donasi berhasil 831, volume 331,450', all(x in t for x in ['831', '331,450']) and 'Penyumbangan Darah' in t)
    pg.screenshot(path=str(OUT / 'J08_penyumbangan_total.png'), full_page=True)

    klik(pg, ikon(pg, 'Semua Waktu', 'expand'))
    t = pg.inner_text('body')
    tahun = {y: angka_baris(t, y) for y in ['2024', '2025', '2026']}
    cek('J09 drill-down Semua Waktu ke Tahun: jumlah per tahun = 831', None not in tahun.values() and sum(tahun.values()) == 831, str(tahun))
    pg.screenshot(path=str(OUT / 'J09_penyumbangan_drill_tahun.png'), full_page=True)

    klik(pg, ikon(pg, 'Semua Waktu', 'collapse'))
    t = pg.inner_text('body')
    cek('J10 roll-up kembali ke Semua Waktu: baris tahun hilang, total 831', angka_baris(t, '2025') is None and '831' in t)

    klik(pg, pg.locator('input[name="toolbar01.mdxEditButton"]'))
    pg.locator('textarea').first.fill('select {[Measures].[Donasi Berhasil], [Measures].[Pendonor Unik Berhasil], [Measures].[Volume mL]} on columns, '
                                      '{[Golongan].[O]} on rows from [Penyumbangan] where ([Waktu].[2025])')
    tombol = pg.locator('input[type=submit], button').filter(has_text=re.compile('Apply|OK', re.I))
    if tombol.count() == 0:
        tombol = pg.locator('input[type=submit][value*="Apply"], input[type=submit][value*="OK"]')
    klik(pg, tombol.first)
    t = pg.inner_text('body')
    cek('J11 dice tahun 2025 x golongan O: 100 donasi, 75 orang, 39,400 mL (= rekonsiliasi D6)', re.search(r'(?m)^\S*O\s+100\s+75\s+39,400', t) is not None)
    pg.screenshot(path=str(OUT / 'J11_penyumbangan_dice_2025_golongan_O.png'), full_page=True)
    b.close()
print(f'RINGKAS JPivot penyumbangan: {sum(hasil)} PASS / {len(hasil) - sum(hasil)} FAIL')
sys.exit(0 if hasil and all(hasil) else 1)
