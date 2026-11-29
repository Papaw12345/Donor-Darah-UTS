"""Parser TERKONTROL lampiran Kepmendagri 300.2.2-2138/2025 (PDF) -> CSV kandidat master wilayah (BUKAN data produksi).
Kode dan nama dipasangkan memakai KOORDINAT kata (pdfplumber/pdfminer), bukan teks -layout (yang terbukti bergeser).
Setiap baris diberi metode pemasangan: SAMA_BARIS (kode & nama pada baris visual sama) atau GESER (nama terdekat
dalam +-9pt, perlu verifikasi) atau KOSONG. Pemakaian:
  python -I parse_kepmendagri.py <pdf> <out_dir> [hal_awal hal_akhir]
"""
import csv, os, re, sys, json, time
import pdfplumber

KODE = re.compile(r'^\d{2}\.\d{2}(\.\d{2}(\.\d{4})?)?$')
ANGKA = re.compile(r'^(?=.*\d)[\d.,\-*()]+$')   # wajib ada digit: '-' lepas (mis. 'Ambeng - ambeng') bukan angka


def nama_dari(tokens):
    out, prev = [], None
    for i, t in enumerate(tokens):
        s = t['text']
        if i == 0:
            s = re.sub(r'^\d+\.?', '', s)          # nomor urut (terpisah atau menempel, mis. '7Gandapura')
            if not s:
                continue
        jarak = (t['x0'] - prev['x1']) if prev is not None else 0
        # v5: pemutus berbasis JARAK. Kata dalam satu nama berjarak beberapa pt; kolom jumlah/luas jauh di kanan.
        # Angka yang menempel pada nama dipertahankan ('2 x 11 Kayu Tanam', '19 Nopember').
        if out and (jarak > 25 or (ANGKA.match(s) and jarak > 8)):
            break
        out.append(s)
        prev = t
    nama = ' '.join(out).strip()
    return nama if re.search('[A-Za-z]', nama) else ''   # hanya angka -> bukan nama


def parse_halaman(pg, nomor):
    words = pg.extract_words(x_tolerance=1.5, y_tolerance=2)
    luas = [w for w in words if w['text'] == 'LUAS' and w['top'] < pg.height * 0.3]
    x_akhir = (luas[0]['x0'] - 3) if luas else pg.width * 0.62
    kode = [w for w in words if KODE.match(w['text']) and w['x0'] < 80]
    garis = [e for e in pg.horizontal_edges if e['x1'] - e['x0'] > 20]   # garis batas baris tabel
    hasil = []
    pakai = set()
    for k in kode:
        sebaris = sorted([w for w in words if abs(w['top'] - k['top']) < 3 and k['x1'] < w['x0'] < x_akhir], key=lambda w: w['x0'])
        nama, metode = nama_dari(sebaris), 'SAMA_BARIS'
        if not nama:
            kandidat = []
            for w in words:
                if 0 < abs(w['top'] - k['top']) <= 9 and k['x1'] < w['x0'] < x_akhir and re.match(r'^\d+$', w['text']) and id(w) not in pakai:
                    baris = sorted([v for v in words if abs(v['top'] - w['top']) < 3 and w['x0'] <= v['x0'] < x_akhir and not KODE.match(v['text'])], key=lambda v: v['x0'])
                    if not any(KODE.match(v['text']) for v in words if abs(v['top'] - w['top']) < 3 and v['x0'] < 80):
                        kandidat.append((abs(w['top'] - k['top']), w, baris))
            if kandidat:
                _, w, baris = min(kandidat, key=lambda c: c[0])
                pakai.add(id(w))
                nama, metode = nama_dari(baris), 'GESER'
        if not nama:
            metode = 'KOSONG'
        elif sebaris and k['text'].count('.') >= 2:   # hanya kecamatan & kel/desa; daftar kab/kota (bagian B) tanpa garis baris
            # v2: sambungan nama terbungkus = kata di kolom nama yang sama, di bawah baris kode, sebelum garis batas sel berikutnya
            x_nama = next((w['x0'] for w in sebaris if not re.fullmatch(r'\d+', w['text'])), None)
            batas = [e['top'] for e in garis if e['top'] > k['top'] + 4 and e['x0'] <= (x_nama or 0) <= e['x1']]
            y_batas = min(batas) if batas else None            # tanpa garis sel yang terbukti -> tidak menyambung
            sambung = [] if y_batas is None else sorted([w for w in words if k['top'] + 4 < w['top'] < y_batas - 1 and x_nama is not None
                              and abs(w['x0'] - x_nama) < 2.5 and w['x0'] < x_akhir], key=lambda w: (w['top'], w['x0']))
            if sambung:
                baris_sambung = sorted([w for w in words if any(abs(w['top'] - s['top']) < 2 for s in sambung)
                                        and x_nama - 1 <= w['x0'] < x_akhir], key=lambda w: (round(w['top']), w['x0']))
                teks = ' '.join(w['text'] for w in baris_sambung if not ANGKA.match(w['text']))
                if teks:
                    nama, metode = f'{nama} {teks}', metode + '+SAMBUNG'
        hasil.append(dict(halaman=nomor, kode=k['text'], tingkat=k['text'].count('.') + 1, nama=nama, metode=metode, top=round(k['top'], 1)))
    return hasil


def main():
    pdf, out = sys.argv[1], sys.argv[2]
    os.makedirs(out, exist_ok=True)
    t0 = time.time()
    with pdfplumber.open(pdf) as p:
        a = int(sys.argv[3]) if len(sys.argv) > 3 else 1
        b = int(sys.argv[4]) if len(sys.argv) > 4 else len(p.pages)
        with open(os.path.join(out, f'mentah_{a}_{b}.csv'), 'w', newline='', encoding='utf-8') as f:
            w = csv.DictWriter(f, fieldnames=['halaman', 'kode', 'tingkat', 'nama', 'metode', 'top'], lineterminator='\n')
            w.writeheader()
            for n in range(a, b + 1):
                pg = p.pages[n - 1]
                w.writerows(parse_halaman(pg, n))
                pg.flush_cache()
                if n % 200 == 0:
                    print(f'halaman {n} ({time.time() - t0:.0f}s)', flush=True)
    print(json.dumps(dict(selesai=True, halaman=[a, b], detik=round(time.time() - t0))))


if __name__ == '__main__':
    main()
