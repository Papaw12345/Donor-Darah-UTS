"""v2 (caption ramah pengguna). Bukti JPivot (webapp Mondrian 3.5) pada DW DEMO yang sama dengan Laravel: drill-down, roll-up, slice, pivot.
Setiap langkah: klik nyata di halaman JPivot, cek angka, screenshot. Pemakaian: python -I jpivot_bukti.py <dir_bukti>"""
import re, sys, pathlib
from playwright.sync_api import sync_playwright

OUT = pathlib.Path(sys.argv[1]); OUT.mkdir(parents=True, exist_ok=True)
BASE = 'http://127.0.0.1:8090/mondrian/testpage.jsp?query='
hasil = []

def cek(nama, ok):
    hasil.append((nama, bool(ok))); print(('PASS ' if ok else 'FAIL ') + nama, flush=True)

def tabel(pg):
    return pg.locator('table').filter(has=pg.locator('input[src*="drill-position"]')).first.inner_text() \
        if pg.locator('input[src*="drill-position"]').count() else pg.inner_text('body')

def ikon(pg, label, jenis):
    return pg.locator(f'xpath=//*[self::th or self::td][.//text()[normalize-space()="{label}"]]//input[contains(@src,"drill-position-{jenis}")]').first

def klik(pg, loc):
    loc.click(); pg.wait_for_load_state('networkidle')

def shot(pg, nama):
    pg.screenshot(path=str(OUT / nama), full_page=True)

with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={'width': 1400, 'height': 900})
    pg.goto(BASE + 'demo_pelayanan'); pg.wait_for_load_state('networkidle')
    t = tabel(pg)
    cek('J01 total semua wilayah 1,266 / 408 / 1,038 / 831', all(x in t for x in ['1,266', '408', '1,038', '831']))
    shot(pg, 'J01_pelayanan_semua_wilayah.png')

    klik(pg, ikon(pg, 'Semua Wilayah', 'expand'))
    t = tabel(pg)
    cek('J02 drill-down ke Cakupan: 799 / 339 / 128', all(x in t for x in ['Kota Surabaya (kota fokus)', 'Luar Kota Surabaya', 'Domisili belum terpetakan', '799', '339', '128']) and 'KOTA_FOKUS' not in t)
    shot(pg, 'J02_drill_cakupan.png')

    klik(pg, ikon(pg, 'Kota Surabaya (kota fokus)', 'expand'))
    klik(pg, ikon(pg, 'Kota Surabaya', 'expand'))
    t = tabel(pg)
    cek('J03 drill-down Kab/Kota -> Kecamatan: Rungkut 45', re.search(r'Rungkut\s+45\b', t) is not None)
    shot(pg, 'J03_drill_kecamatan_surabaya.png')

    klik(pg, ikon(pg, 'Kota Surabaya', 'collapse'))
    t = tabel(pg)
    cek('J04 roll-up: kecamatan disembunyikan, Kota Surabaya 799', 'Rungkut' not in t and '799' in t)
    shot(pg, 'J04_rollup_kota.png')

    klik(pg, pg.locator('input[name="toolbar01.swapAxes"]'))
    t = pg.inner_text('body')
    cek('J05 pivot (swap axes): wilayah menjadi kolom, angka tetap', 'Jumlah Pendaftaran Jadwal Donor' in t and 'Jumlah Kehadiran Pendonor (Check-in)' in t and '1,266' in t)
    shot(pg, 'J05_pivot_swap_axes.png')

    # slice: ubah MDX lewat MDX Editor JPivot (where Tahun 2025)
    pg.goto(BASE + 'demo_pelayanan'); pg.wait_for_load_state('networkidle')
    klik(pg, pg.locator('input[name="toolbar01.mdxEditButton"]'))
    ta = pg.locator('textarea').first
    ta.fill('select {[Measures].[Jumlah Pemesanan], [Measures].[Pendonor Unik Memesan]} on columns, '
            '{[Wilayah].[Cakupan].Members} on rows from [Pelayanan Donor] where ([Waktu].[2025])')
    tombol = pg.locator('input[type=submit], button').filter(has_text=re.compile('Apply|OK', re.I))
    if tombol.count() == 0:
        tombol = pg.locator('input[type=submit][value*="Apply"], input[type=submit][value*="OK"]')
    klik(pg, tombol.first)
    t = pg.inner_text('body')
    shot(pg, 'J06_slice_tahun_2025.png')
    # nilai 2025 per cakupan harus menjumlah 389 (dicek independen di SQL); distinct tidak dijumlah
    angka = [int(x.replace(',', '')) for x in re.findall(r'(?m)^\S*(?:Kota Surabaya \(kota fokus\)|Luar Kota Surabaya|Domisili belum terpetakan)\s+([\d,]+)', t)]
    cek(f'J06 slice tahun 2025: jumlah pemesanan per cakupan {angka} = 389', sum(angka) == 389 and len(angka) == 3)

    pg.goto(BASE + 'demo_persediaan'); pg.wait_for_load_state('networkidle')
    t = pg.inner_text('body')
    cek('J07 persediaan Oktober 2026: Stok Akhir Periode FFP 49, rata-rata 52.0', re.search(r'FFP\s+49\s+52\.0', t) is not None)
    shot(pg, 'J07_persediaan_okt_2026.png')
    b.close()

gagal = [n for n, ok in hasil if not ok]
print(f'RINGKAS JPivot: {len(hasil) - len(gagal)} PASS / {len(gagal)} FAIL')
sys.exit(1 if gagal else 0)
