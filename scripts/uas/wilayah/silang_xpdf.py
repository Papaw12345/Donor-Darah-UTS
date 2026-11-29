"""Uji silang nama: hasil parser (pdfminer/pdfplumber, koordinat) vs mesin independen xpdf `pdftotext -table`.
Juga mendeteksi kemungkinan nama terbungkus (baris lanjutan tanpa kode tepat di bawah baris berkode, pada kolom nama yang sama)."""
import csv, json, re, sys
from collections import Counter

kandidat, xpdf, out = sys.argv[1], sys.argv[2], sys.argv[3]
KODE = re.compile(r'^\s{0,12}(\d{2}\.\d{2}(?:\.\d{2}(?:\.\d{4})?)?)\s+(.*)$')
norm = lambda s: re.sub(r'\s+', ' ', s).strip().lower()

lines = open(xpdf, encoding='utf-8', errors='replace').read().split('\n')
x_nama, lanjutan = {}, {}
for i, ln in enumerate(lines):
    m = KODE.match(ln)
    if not m:
        continue
    kode, sisa = m.group(1), m.group(2)
    col = len(ln) - len(sisa)
    seg = re.split(r'\s{4,}', sisa.strip())        # kolom dipisah >=4 spasi
    nama = ''
    for s in seg:
        s2 = re.sub(r'^\d+\s+', '', s).strip()       # buang nomor urut
        s2 = re.sub(r'^\d+(?=[A-Za-z])', '', s2)      # nomor menempel
        if s2 and not re.fullmatch(r'[\d.,\-*() ]+', s2):
            nama = s2
            break
    x_nama.setdefault(kode, set()).add(nama)
    # baris berikut tanpa kode, berisi teks huruf pada posisi kolom nama -> kemungkinan nama terbungkus
    if i + 1 < len(lines) and nama:
        nxt = lines[i + 1]
        pos = ln.find(nama.split(' ')[0])
        if pos > 0 and not KODE.match(nxt) and len(nxt) > pos and nxt[:pos].strip() == '' and re.match(r'[A-Za-z(]', nxt[pos:pos + 1] or ''):
            lanjutan[kode] = nxt[pos:].split('   ')[0].strip()

rows = list(csv.DictReader(open(kandidat, encoding='utf-8')))
TK = {'PROVINSI': 1, 'KABUPATEN_KOTA': 2, 'KECAMATAN': 3, 'KELURAHAN_DESA': 4}
for r in rows:   # CSV final memakai nama tingkat, CSV antara memakai angka
    r['tingkat'] = str(TK.get(r['tingkat'], r['tingkat']))
rows = [r for r in rows if r['tingkat'] != '1']   # provinsi diverifikasi lewat rekap, bukan baris berkode 4 bagian
stat, beda = Counter(), []
for r in rows:
    xs = {norm(n) for n in x_nama.get(r['kode'], set()) if n}
    p = norm(r['nama'])
    if not xs:
        st = 'TIDAK_ADA_DI_XPDF'
    elif p in xs:
        st = 'SAMA'
    elif any(x.startswith(p) or p.startswith(x) for x in xs):
        st = 'PREFIKS'   # biasanya ibukota menempel pada salah satu mesin
    else:
        st = 'BEDA'
    stat[(int(r['tingkat']), st)] += 1
    if st in ('BEDA', 'TIDAK_ADA_DI_XPDF'):
        beda.append(dict(kode=r['kode'], parser=r['nama'], xpdf=' | '.join(sorted(xs))))
terbungkus = [dict(kode=k, lanjutan=v, parser=next((r['nama'] for r in rows if r['kode'] == k), '')) for k, v in lanjutan.items()]
with open(f'{out}/silang_beda.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=['kode', 'parser', 'xpdf'], lineterminator='\n'); w.writeheader(); w.writerows(beda)
with open(f'{out}/kemungkinan_terbungkus.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=['kode', 'parser', 'lanjutan'], lineterminator='\n'); w.writeheader(); w.writerows(terbungkus)
ring = dict(per_tingkat_status={f'{t}:{s}': n for (t, s), n in sorted(stat.items())}, total=len(rows),
            sama_persis=sum(n for (t, s), n in stat.items() if s == 'SAMA'), beda=len(beda), kemungkinan_terbungkus=len(terbungkus),
            contoh_beda=beda[:12], contoh_terbungkus=terbungkus[:12])
json.dump(ring, open(f'{out}/silang_ringkas.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print(json.dumps(ring, ensure_ascii=False, indent=1))
