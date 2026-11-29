"""Screenshot final dari salinan integrasi (main + 4 patch) untuk G2-UI (form registrasi) dan K (urutan golongan persediaan).
Tidak mengirim form; sandi akun sintetis dibaca dari file rahasia dan tidak dicetak.
Pemakaian: python -I shot_final_integrasi.py <base_url> <dir_bukti>"""
import sys, pathlib
from playwright.sync_api import sync_playwright

BASE, OUT = sys.argv[1], pathlib.Path(sys.argv[2]); OUT.mkdir(parents=True, exist_ok=True)
SECRETS = pathlib.Path(__file__).resolve().parent.parent / 'poc' / 'secrets' / 'sintetis_passwords.txt'
pw = {l.split()[0]: l.split()[2] for l in SECRETS.read_text(encoding='utf-8').splitlines() if l.split()[:1] == ['PETUGAS']}
hasil = []
def cek(nama, ok, info=''):
    hasil.append(ok); print(('PASS ' if ok else 'FAIL ') + nama + (f' ({info})' if info else ''), flush=True)

with sync_playwright() as p:
    b = p.chromium.launch()
    pg = b.new_page(viewport={'width': 1280, 'height': 900})
    r = pg.goto(BASE + '/register'); pg.wait_for_load_state('networkidle')
    legend = [t.strip() for t in pg.locator('legend').all_inner_texts()]
    cek('R01 registrasi HTTP 200', r.status == 200, str(r.status))
    cek('R01 urutan bagian registrasi', legend == ['Informasi akun', 'Identitas pendonor', 'Alamat', 'Domisili administratif', 'Kontak dan pekerjaan'], ' > '.join(legend))
    cek('R01 tanpa judul "(lanjutan)"', '(lanjutan)' not in pg.inner_text('body'))
    pg.screenshot(path=str(OUT / 'R01_registrasi_integrasi.png'), full_page=True)

    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'sintetis.petugas01@contoh.test')
    pg.fill('input[name=password]', pw['PETUGAS']); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
    r = pg.goto(BASE + '/petugas/persediaan'); pg.wait_for_load_state('networkidle')
    rows = [[c.strip() for c in tr.locator('td').all_inner_texts()] for tr in pg.locator('table.data-table tbody tr').all()]
    cek('R02 persediaan HTTP 200 dan berisi', r.status == 200 and len(rows) > 0, f'{r.status}, {len(rows)} baris')
    per_komp = {}
    for row in rows:
        per_komp.setdefault(row[0], []).append((row[1], row[2]))
    urut_ok = all(v == sorted(v) for v in per_komp.values())
    cek('R02 dalam tiap komponen: ABO lalu Rhesus urut teks (A, AB, B, O; NEGATIF sebelum POSITIF)', urut_ok,
        '; '.join(f"{k}: {','.join(a + ('-' if rh.upper().startswith('NEG') else '+') for a, rh in v)}" for k, v in list(per_komp.items())[:2]))
    pg.screenshot(path=str(OUT / 'R02_persediaan_petugas_integrasi.png'), full_page=True)
    b.close()
print(f'RINGKAS final: {sum(hasil)} PASS / {len(hasil) - sum(hasil)} FAIL')
sys.exit(0 if all(hasil) else 1)
