"""Cari baris teks di kolom nama (antara kolom kode dan LUAS) yang TIDAK punya kode dan TIDAK punya nomor urut.
Kategori: PINDAH/HAPUS (keterangan sebaris memuat 'menjadi', 'semula', 'pindah', 'hapus', 'gabung', 'mekar')
atau KANDIDAT_LANJUTAN (mungkin sambungan nama yang terbungkus) -> diverifikasi visual."""
import csv, re, sys
import pdfplumber

KODE = re.compile(r'^\d{2}\.\d{2}(\.\d{2}(\.\d{4})?)?$')
KET = re.compile(r'menjadi|semula|pindah|dihapus|hapus|gabung|mekar|perda|qanun|undang', re.I)
pdf, out = sys.argv[1], sys.argv[2]
hasil = []
with pdfplumber.open(pdf) as p:
    for n in range(4, len(p.pages) + 1):
        pg = p.pages[n - 1]
        words = pg.extract_words(x_tolerance=1.5, y_tolerance=2)
        luas = [w for w in words if w['text'] == 'LUAS' and w['top'] < pg.height * 0.3]
        if not luas:
            pg.flush_cache(); continue
        xa = luas[0]['x0'] - 3
        kode_tops = [w['top'] for w in words if KODE.match(w['text']) and w['x0'] < 80]
        if not kode_tops:
            pg.flush_cache(); continue
        L = {}
        for w in words:
            L.setdefault(round(w['top'] / 2.5), []).append(w)
        for key, ws in L.items():
            ws = sorted(ws, key=lambda w: w['x0'])
            if any(KODE.match(w['text']) and w['x0'] < 80 for w in ws):
                continue
            nama = [w for w in ws if 80 < w['x0'] < xa]
            if not nama or re.fullmatch(r'\d+', nama[0]['text']) or not re.match(r'[A-Za-z]', nama[0]['text']):
                continue
            top = nama[0]['top']
            if min(abs(top - t) for t in kode_tops) > 30:
                continue                      # jauh dari baris berkode (judul/catatan)
            ket = ' '.join(w['text'] for w in ws if w['x0'] >= xa)
            hasil.append(dict(halaman=n, top=round(top, 1), teks=' '.join(w['text'] for w in nama),
                              kategori='PINDAH/HAPUS' if KET.search(ket) else 'KANDIDAT_LANJUTAN', keterangan=ket[:80]))
        pg.flush_cache()
with open(out, 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=['halaman', 'top', 'teks', 'kategori', 'keterangan'], lineterminator='\n')
    w.writeheader(); w.writerows(hasil)
from collections import Counter
print(dict(Counter(h['kategori'] for h in hasil)), len(hasil))
