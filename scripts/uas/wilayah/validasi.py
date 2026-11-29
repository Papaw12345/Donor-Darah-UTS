"""Validasi hasil parser Kepmendagri: dedupe, format, keunikan, relasi induk, konflik nama, dan rekap jumlah."""
import csv, json, re, sys
from collections import Counter, defaultdict

src, out = sys.argv[1], sys.argv[2]
rows = list(csv.DictReader(open(src, encoding='utf-8')))
per_kode = defaultdict(list)
for r in rows:
    per_kode[r['kode']].append(r)


def pilih_nama(rs):
    """Nama terpendek yang menjadi prefiks nama lain (kolom ibukota menempel pada sebagian kemunculan kab/kota)."""
    nama = sorted({r['nama'] for r in rs if r['nama']}, key=len)
    if not nama:
        return '', 'KOSONG'
    if all(n.startswith(nama[0]) for n in nama):
        return nama[0], 'KONSISTEN' if len(nama) == 1 else 'PREFIKS'
    return nama[0], 'KONFLIK'


hasil, status = {}, Counter()
for k, rs in per_kode.items():
    n, st = pilih_nama(rs)
    hasil[k] = dict(kode=k, tingkat=int(rs[0]['tingkat']), nama=n, status_nama=st, kemunculan=len(rs),
                    metode=','.join(sorted({r['metode'] for r in rs})), halaman=rs[0]['halaman'])
    status[st] += 1

induk_hilang = [k for k in hasil if hasil[k]['tingkat'] > 2 and k.rsplit('.', 1)[0] not in hasil]
per_tingkat = Counter(h['tingkat'] for h in hasil.values())
prov = Counter(k[:2] for k, h in hasil.items() if h['tingkat'] == 4)
format_salah = [k for k in hasil if not re.fullmatch(r'\d{2}\.\d{2}(\.\d{2}(\.\d{4})?)?', k)]
kel_desa = Counter('KELURAHAN(1xxx)' if k[-4] == '1' else 'DESA(2xxx)' if k[-4] == '2' else 'LAIN' for k, h in hasil.items() if h['tingkat'] == 4)

with open(f'{out}/kandidat_wilayah.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=list(next(iter(hasil.values()))), lineterminator='\n')
    w.writeheader(); w.writerows(sorted(hasil.values(), key=lambda h: h['kode']))
ringkas = dict(baris_mentah=len(rows), kode_unik=len(hasil), per_tingkat={2: per_tingkat[2], 3: per_tingkat[3], 4: per_tingkat[4]},
               provinsi_dari_kode_kelurahan=len(prov), status_nama=dict(status), induk_hilang=len(induk_hilang), contoh_induk_hilang=induk_hilang[:15],
               format_salah=len(format_salah), metode=dict(Counter(r['metode'] for r in rows)), kel_vs_desa=dict(kel_desa),
               contoh_konflik=[(k, sorted({r['nama'] for r in per_kode[k]})) for k in hasil if hasil[k]['status_nama'] == 'KONFLIK'][:15],
               kelurahan_desa_per_provinsi=dict(sorted(prov.items())))
json.dump(ringkas, open(f'{out}/validasi_ringkas.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print(json.dumps({k: v for k, v in ringkas.items() if k != 'kelurahan_desa_per_provinsi'}, ensure_ascii=False, indent=1))
