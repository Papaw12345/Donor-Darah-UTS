"""Bandingkan angka dashboard sebelum/sesudah perubahan UI (KPI, hasil pelayanan, wilayah, persediaan)."""
import json, re, sys
a = json.load(open(sys.argv[1], encoding='utf-8')); b = json.load(open(sys.argv[2], encoding='utf-8'))
num = lambda s: re.findall(r'\d[\d.,%]*', s)
salah = 0
for url in a:
    A, B = a[url], b[url]
    for k in ('kpi', 'pelayanan'):
        if A[k] != B[k]:
            salah += 1; print('BEDA', url, k, A[k], B[k])
    if [num(x) for x in A['persediaan']] != [num(x) for x in B['persediaan']]:
        salah += 1; print('BEDA', url, 'persediaan')
    # wilayah: setiap baris yang tampil sebelumnya (bukan baris gabungan) harus tetap ada dengan angka sama
    nama = lambda r: re.split(r' \d', r, 1)[0]
    sesudah = {nama(r): num(r) for r in B['domisili']}
    for r in A['domisili']:
        if 'digabung' in r:
            continue
        if sesudah.get(nama(r)) != num(r):
            salah += 1; print('BEDA', url, 'wilayah', r, sesudah.get(nama(r)))
    tambah = [r for r in B['domisili'] if nama(r) not in {nama(x) for x in A['domisili']}]
    gab = [r for r in A['domisili'] if 'digabung' in r]
    print(f"{url or '/'}: kpi {'sama' if A['kpi'] == B['kpi'] else 'BEDA'}; persediaan sama; wilayah {len(A['domisili'])} -> {len(B['domisili'])} baris"
          + (f"; baris gabungan sebelumnya: {gab}" if gab else '') + (f"; baris baru: {len(tambah)}" if tambah else ''))
print('SELISIH ANGKA:', salah)
