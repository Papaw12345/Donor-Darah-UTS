"""Susun CSV KANDIDAT master wilayah (bukan data produksi) dari hasil parser + koreksi terdokumentasi.
- Nama kab/kota: kemunculan pertama (bagian B, tanpa kolom ibukota) -> mengoreksi 9 nama terpotong/bertambah ibukota.
- 3 apostrof yang rusak di pdfminer diganti versi xpdf (silang_beda.csv).
- Provinsi: tabel rekap Lampiran A hlm 1-3.
- Menandai dugaan nama terpotong (kata terakhir penghubung) untuk verifikasi manual.
Pemakaian: python -I finalisasi.py <pdf> <dir_penuh>"""
import csv, json, re, sys
from collections import Counter, defaultdict
import pdfplumber

pdf, d = sys.argv[1], sys.argv[2]
raw = list(csv.DictReader(open(f'{d}/mentah_1_4413.csv', encoding='utf-8')))
kand = {r['kode']: r for r in csv.DictReader(open(f'{d}/kandidat_wilayah.csv', encoding='utf-8'))}
occ = defaultdict(list)
for r in raw:
    occ[r['kode']].append(r)
koreksi = []
for k, v in occ.items():
    if kand[k]['tingkat'] in ('2', '3'):
        # kab/kota dari bagian B, kecamatan dari bagian C (kemunculan pertama, baris tunggal tanpa kolom ibukota/terbungkus)
        pertama = min((r for r in v if r['nama']), key=lambda r: int(r['halaman']), default=None)
        n = pertama['nama'] if pertama else kand[k]['nama']
        if n != kand[k]['nama']:
            koreksi.append((k, kand[k]['nama'], n, f"nama dari kemunculan pertama hlm {pertama['halaman']}"))
            kand[k]['nama'] = n
for k, v in {'53.07.01.2021': "Regapu'u", '53.07.08.2019': "Udek Du'en", '53.07.17.2010': "Bu Nuapu'u"}.items():
    koreksi.append((k, kand[k]['nama'], v, 'apostrof dari xpdf'))
    kand[k]['nama'] = v

NUM = re.compile(r'^\d{1,3}(\.\d{3})*$')
prov = {}
with pdfplumber.open(pdf) as p:
    for n in range(1, 4):
        L = {}
        for w in p.pages[n - 1].extract_words(x_tolerance=1.5, y_tolerance=2):
            L.setdefault(round(w['top']), []).append(w)
        for t in sorted(L):
            toks = [w['text'] for w in sorted([w for tt in L if abs(tt - t) <= 2 for w in L[tt]], key=lambda w: w['x0'])]
            if len(toks) > 3 and re.fullmatch(r'\d{1,2}', toks[0]) and re.fullmatch(r'\d{2}', toks[1]) and toks[1] not in prov:
                nm, i = [], 2
                while i < len(toks) and not NUM.match(toks[i]):
                    nm.append(toks[i]); i += 1
                prov[toks[1]] = ' '.join(nm)

PENGHUBUNG = {'dan', 'di', 'ke', 'kep.', 'kepulauan', 'pulau', 'sungai', 'tanjung', 'air', 'muara', 'batu', 'desa', 'kampung'}
dugaan = [(k, r['nama']) for k, r in kand.items() if r['tingkat'] in ('3', '4')
          and (not r['nama'] or r['nama'].endswith('-') or r['nama'].split(' ')[-1].lower() in PENGHUBUNG)]
TING = {2: 'KABUPATEN_KOTA', 3: 'KECAMATAN', 4: 'KELURAHAN_DESA'}
SUMBER = 'KEPMENDAGRI_300.2.2-2138_2025'
out = [dict(kode=k, nama=n, tingkat='PROVINSI', kode_induk='', sumber_data=SUMBER) for k, n in sorted(prov.items())]
out += [dict(kode=k, nama=r['nama'], tingkat=TING[int(r['tingkat'])], kode_induk=k.rsplit('.', 1)[0], sumber_data=SUMBER) for k, r in sorted(kand.items())]
kodes = {o['kode'] for o in out}
assert len(kodes) == len(out), 'kode duplikat'
yatim = [o['kode'] for o in out if o['kode_induk'] and o['kode_induk'] not in kodes]
assert not yatim, f'induk hilang: {yatim[:5]}'
with open(f'{d}/kandidat_wilayah_final.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=list(out[0]), lineterminator='\n'); w.writeheader(); w.writerows(out)
with open(f'{d}/dugaan_nama_terpotong.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.writer(f, lineterminator='\n'); w.writerow(['kode', 'nama']); w.writerows(dugaan)
with open(f'{d}/koreksi_nama.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.writer(f, lineterminator='\n'); w.writerow(['kode', 'sebelum', 'sesudah', 'alasan']); w.writerows(koreksi)
print(json.dumps(dict(provinsi=len(prov), total=len(out), per_tingkat=dict(Counter(o['tingkat'] for o in out)), koreksi=len(koreksi),
                      dugaan_terpotong=len(dugaan), contoh_dugaan=dugaan[:10], nama_terpanjang=max(len(o['nama']) for o in out),
                      nama_kosong=sum(1 for o in out if not o['nama'])), ensure_ascii=False, indent=1))
