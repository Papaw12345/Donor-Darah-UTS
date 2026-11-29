"""Rekap Lampiran A (hlm 1-3): jumlah kab, kota, kec, kel, desa per provinsi, dibandingkan dengan hasil parser."""
import csv, json, re, sys, pdfplumber
from collections import Counter
pdf, kandidat, out = sys.argv[1], sys.argv[2], sys.argv[3]
NUM = re.compile(r'^\d{1,3}(\.\d{3})*$')
rek = {}
with pdfplumber.open(pdf) as p:
    for n in range(1, 4):
        words = p.pages[n-1].extract_words(x_tolerance=1.5, y_tolerance=2)
        lines = {}
        for w in words: lines.setdefault(round(w['top']), []).append(w)
        tops = sorted(lines)
        for t in tops:
            ws = sorted([w for tt in tops if abs(tt - t) <= 2 for w in lines[tt]], key=lambda w: w['x0'])
            toks = [w['text'] for w in ws]
            if len(toks) > 3 and re.fullmatch(r'\d{1,2}', toks[0]) and re.fullmatch(r'\d{2}', toks[1]) and toks[1] not in rek:
                nama, i = [], 2
                while i < len(toks) and not NUM.match(toks[i]): nama.append(toks[i]); i += 1
                angka = [int(x.replace('.', '')) for x in toks[i:i+5] if NUM.match(x)]
                if len(angka) == 5:
                    rek[toks[1]] = dict(provinsi=' '.join(nama), kab=angka[0], kota=angka[1], kec=angka[2], kel=angka[3], desa=angka[4])
rows = list(csv.DictReader(open(kandidat, encoding='utf-8')))
c = Counter()
for r in rows:
    k, t = r['kode'], int(r['tingkat'])
    if t == 2: c[(k[:2], 'kabkota')] += 1
    if t == 3: c[(k[:2], 'kec')] += 1
    if t == 4: c[(k[:2], 'kel' if k[-4] == '1' else 'desa' if k[-4] == '2' else 'lain')] += 1
hasil, cocok = [], 0
for kp, r in sorted(rek.items()):
    a = dict(kode=kp, provinsi=r['provinsi'], rekap_kabkota=r['kab']+r['kota'], parser_kabkota=c[(kp,'kabkota')], rekap_kec=r['kec'], parser_kec=c[(kp,'kec')],
             rekap_keldesa=r['kel']+r['desa'], parser_keldesa=c[(kp,'kel')]+c[(kp,'desa')]+c[(kp,'lain')], rekap_kel=r['kel'], parser_kel=c[(kp,'kel')])
    a['cocok'] = a['rekap_kabkota']==a['parser_kabkota'] and a['rekap_kec']==a['parser_kec'] and a['rekap_keldesa']==a['parser_keldesa']
    cocok += a['cocok']; hasil.append(a)
with open(out, 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=list(hasil[0]), lineterminator='\n'); w.writeheader(); w.writerows(hasil)
tot = {k: sum(h[k] for h in hasil) for k in ['rekap_kabkota','parser_kabkota','rekap_kec','parser_kec','rekap_keldesa','parser_keldesa']}
print(json.dumps(dict(provinsi_rekap=len(rek), provinsi_cocok=cocok, total=tot, tidak_cocok=[h for h in hasil if not h['cocok']]), ensure_ascii=False, indent=1))
