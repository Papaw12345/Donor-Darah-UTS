"""Generator DATA SINTETIS (KHUSUS TEST) untuk skema OLTP Gerbang 2 (main@d6cd6dd + migration wilayah). Keluaran CSV saja.

Pola, bobot, dan masa simpan di sini ILUSTRATIF, bukan data epidemiologi atau SOP UDD; jangan disajikan sebagai kondisi nyata.
Aturan bisnis yang diikuti (path di working copy dev):
  usia >=17 (AuthController/PetugasSeleksiController), kapasitas (PendonorPemesananController), check-in hanya
  jam_mulai..jam_selesai (PetugasCheckinController), kriteria objektif LAYAK (PetugasSeleksiController:127-140),
  volume 350 >=45 kg / 450 >=55 kg (PetugasPenyumbanganController:184-195), unit hanya dari penyumbangan BERHASIL,
  golongan unit = golongan pendonor, distribusi sesudah pelulusan dan sebelum kedaluwarsa, snapshot domisili saat pesan.
Wilayah = kode KHUSUS_TEST dari WilayahKhususTestSeeder (T9 = dalam wilayah uji, T8 = luar wilayah uji); bukan kode Kemendagri.
Pemakaian: python -I gen_dummy_oltp_v2.py --out DIR [--seed 7] [--pendonor 400] [--mulai 2024-01-01] [--akhir 2026-10-31]
"""
import argparse, csv, datetime as dt, os, random
from collections import defaultdict

GOL = [(1, 'A', 'POSITIF'), (2, 'A', 'NEGATIF'), (3, 'B', 'POSITIF'), (4, 'B', 'NEGATIF'),
       (5, 'AB', 'POSITIF'), (6, 'AB', 'NEGATIF'), (7, 'O', 'POSITIF'), (8, 'O', 'NEGATIF')]   # urutan = GolonganDarahSeeder
GOL_W = [0.26, 0.005, 0.27, 0.005, 0.07, 0.002, 0.37, 0.006]                                    # ilustratif
KOMP = [(1, 'WB', 'Whole Blood', 35), (2, 'PRC', 'Packed Red Cell', 42),
        (3, 'TC', 'Thrombocyte Concentrate', 5), (4, 'FFP', 'Fresh Frozen Plasma', 365)]         # masa simpan ilustratif
KEL = ['T9.01.01.0001', 'T9.01.01.0002', 'T9.01.02.0001', 'T9.01.02.0002', 'T9.02.01.2001', 'T8.01.01.0001']
KEL_W = [0.30, 0.20, 0.20, 0.12, 0.10, 0.08]                                                     # T8 = luar wilayah uji
SESI = [(dt.time(8, 0), dt.time(12, 0)), (dt.time(9, 0), dt.time(14, 0)), (dt.time(16, 0), dt.time(20, 0))]
N_PETUGAS = 6
LABEL = 'KHUSUS TEST'


LABEL_DEMO = 'DATA SINTETIS/DEMO'
FOKUS_DEMO = '35.78'                                   # Kota Surabaya: KANDIDAT fokus analitik (belum keputusan resmi)
LUAR_DEMO = ['35.15', '35.25', '35.73', '31.74']       # Sidoarjo, Gresik, Kota Malang, Jakarta Selatan (pembanding luar fokus)


def wilayah_demo(csv_path, n_luar_per_kab=12):
    """Kode kelurahan/desa RESMI dari CSV kandidat master (bukan karangan): seluruh kelurahan kota fokus (bobot 65%)
    + n kode pertama (urut kode) dari tiap kab/kota pembanding (bobot 35%). Deterministik."""
    with open(csv_path, encoding='utf-8') as f:
        rows = [r for r in csv.DictReader(f) if r['tingkat'] == 'KELURAHAN_DESA']
    fokus = sorted(r['kode'] for r in rows if r['kode'].startswith(FOKUS_DEMO + '.'))
    luar = [k for kab in LUAR_DEMO for k in sorted(r['kode'] for r in rows if r['kode'].startswith(kab + '.'))[:n_luar_per_kab]]
    if not fokus or len(luar) < len(LUAR_DEMO):
        raise SystemExit('CSV master tidak memuat kode fokus/pembanding yang diharapkan')
    return fokus + luar, [0.65 / len(fokus)] * len(fokus) + [0.35 / len(luar)] * len(luar)


def _usia(lahir, pada):
    return pada.year - lahir.year - ((pada.month, pada.day) < (lahir.month, lahir.day))


def _vital_layak(rnd, min_bb):
    sis = rnd.randint(100, 150)
    return dict(berat_badan=round(rnd.uniform(min_bb, 95), 2), tekanan_sistolik=sis,
                tekanan_diastolik=rnd.randint(65, min(95, sis - 21)), denyut_nadi=rnd.randint(60, 95),
                suhu_tubuh=round(rnd.uniform(36.5, 37.4), 1), kadar_hb=round(rnd.uniform(12.5, 16.5), 1))


def generate(seed=7, n_pendonor=400, mulai=dt.date(2024, 1, 1), akhir=dt.date(2026, 10, 31), legacy_hari=60,
             fixture_tepi=True, acuan=dt.date(2026, 11, 28), kel=None, kel_w=None, label=None):
    kel, kel_w, label = kel or KEL, kel_w or KEL_W, label or LABEL   # default = mode uji T8/T9 (tidak berubah)
    rnd = random.Random(seed)
    legacy_sebelum = mulai + dt.timedelta(legacy_hari)       # pemesanan sebelum tanggal ini = data lama tanpa snapshot

    akun, petugas = [], []
    for i in range(1, N_PETUGAS + 1):
        akun.append(dict(id_akun=i, email=f'sintetis.petugas{i:02d}@contoh.test', peran='PETUGAS', status_akun='AKTIF'))
        petugas.append(dict(id_petugas=i, id_akun=i, nomor_petugas=f'SIN-PTG-{i:02d}', nama_petugas=f'{label} Petugas {i:02d}',
                            boleh_meninjau_kuesioner=1 if i <= 2 else 0))
    peninjau = [p['id_petugas'] for p in petugas if p['boleh_meninjau_kuesioner']]

    # Pendonor + riwayat domisili (sebagian pindah sekali); kode_kelurahan pendonor = domisili terkini.
    pendonor, gol_asli, domisili = [], {}, {}
    for i in range(1, n_pendonor + 1):
        lahir = dt.date(rnd.randint(1958, 2008), rnd.randint(1, 12), rnd.randint(1, 28))
        legacy = rnd.random() < 0.05
        k0 = None if legacy else rnd.choices(kel, kel_w)[0]
        riwayat = [(dt.date.min, k0)]
        if not legacy and rnd.random() < 0.12:
            pindah = mulai + dt.timedelta(rnd.randint(90, (akhir - mulai).days - 30))
            riwayat.append((pindah, rnd.choice([k for k in kel if k != k0])))
        domisili[i] = riwayat
        aid = N_PETUGAS + i
        akun.append(dict(id_akun=aid, email=f'sintetis.p{i:05d}@contoh.test', peran='PENDONOR', status_akun='AKTIF'))
        pendonor.append(dict(id_pendonor=i, id_akun=aid, id_golongan_darah=None, nik=f'9999{i:012d}', nomor_donor=f'DNR-{i:06d}',
                             nama_lengkap=f'{label} Pendonor {i:05d}', jenis_kelamin=rnd.choice(['LAKI_LAKI', 'PEREMPUAN']),
                             tanggal_lahir=lahir, tempat_lahir='Kota Uji', alamat=f'Jl. Sintetis No. {i} ({label})',
                             kode_kelurahan=riwayat[-1][1], nomor_telepon=f'0899{i:08d}',
                             pekerjaan=rnd.choice([None, 'Karyawan', 'Mahasiswa', 'Wiraswasta', 'Guru']), alamat_kantor=None))
        gol_asli[i] = rnd.choices([g[0] for g in GOL], GOL_W)[0]

    def domisili_pada(pid, tanggal):
        kode = None
        for mulai_berlaku, k in domisili[pid]:
            if tanggal >= mulai_berlaku:
                kode = k
        return kode

    jadwal, d, jid = [], mulai, 0
    while d <= akhir:
        if d.weekday() in (1, 3, 5) and rnd.random() < 0.8:
            jid += 1
            jm, js = rnd.choice(SESI)
            jadwal.append(dict(id_jadwal=jid, tanggal=d, jam_mulai=jm, jam_selesai=js, kapasitas=rnd.randint(20, 40),
                               status_jadwal='DIBATALKAN' if rnd.random() < 0.02 else 'DITUTUP'))
        d += dt.timedelta(1)

    pem, kue, sel, pen, unit = [], [], [], [], []
    terisi, berhasil_terakhir, kode_terpakai = defaultdict(int), {}, set()
    pid = kid = sid = yid = uid = 0

    def kode_baru():
        while True:
            k = 'UDD-' + ''.join(rnd.choice('0123456789ABCDEF') for _ in range(12))
            if k not in kode_terpakai:
                kode_terpakai.add(k)
                return k

    for p in pendonor:
        n_kunjungan = rnd.choice([1, 1, 2, 3, 4, 6, 8])                                   # pendonor berulang
        for j in sorted(rnd.sample(jadwal, min(n_kunjungan, len(jadwal))), key=lambda x: x['tanggal']):
            if _usia(p['tanggal_lahir'], j['tanggal']) < 17 or terisi[j['id_jadwal']] >= j['kapasitas']:
                continue
            last = berhasil_terakhir.get(p['id_pendonor'])
            if last and (j['tanggal'] - last).days < 60:                                    # jeda ilustratif 60 hari
                continue
            mulai_dt = dt.datetime.combine(j['tanggal'], j['jam_mulai'])
            selesai_dt = dt.datetime.combine(j['tanggal'], j['jam_selesai'])
            wpesan = mulai_dt - dt.timedelta(days=rnd.randint(0, 14), minutes=rnd.randint(30, 600))
            r = rnd.random()
            if j['status_jadwal'] == 'DIBATALKAN' or r < 0.06: status = 'DIBATALKAN'
            elif r < 0.12: status = 'TIDAK_HADIR'
            elif r < 0.15: status = 'DIHENTIKAN_PRASELEKSI'
            else: status = 'SELESAI'
            terisi[j['id_jadwal']] += 1
            pid += 1
            snapshot = None if wpesan.date() < legacy_sebelum else domisili_pada(p['id_pendonor'], wpesan.date())
            row = dict(id_pemesanan=pid, id_pendonor=p['id_pendonor'], id_jadwal=j['id_jadwal'], waktu_pemesanan=wpesan,
                       kode_checkin=None, waktu_checkin=None, status_pemesanan=status, kode_kelurahan_saat_pesan=snapshot)
            pem.append(row)
            if status == 'DIBATALKAN':
                continue
            # Kuesioner sebelum jam mulai; MEMICU -> ditinjau petugas berhak (DILANJUTKAN / DITUNDA / DITOLAK).
            kid += 1
            wisi = wpesan + (mulai_dt - wpesan) * rnd.uniform(0.05, 0.6)
            k = dict(id_kuesioner=kid, id_pemesanan=pid, waktu_pengisian=wisi.replace(microsecond=0), status_tinjauan='TIDAK_PERLU',
                     id_petugas_peninjau=None, waktu_tinjauan=None, alasan_tinjauan=None, pola_jawaban='AMAN', butir_pemicu=None)
            if status == 'DIHENTIKAN_PRASELEKSI' or rnd.random() < 0.08:
                k.update(pola_jawaban='MEMICU', butir_pemicu=rnd.randint(2, 41), id_petugas_peninjau=rnd.choice(peninjau),
                         waktu_tinjauan=(wisi + (mulai_dt - wisi) * rnd.uniform(0.1, 0.9)).replace(microsecond=0))
                if status == 'DIHENTIKAN_PRASELEKSI':
                    k.update(status_tinjauan=rnd.choices(['DITUNDA', 'DITOLAK'], [0.7, 0.3])[0], alasan_tinjauan=f'{label}: keputusan peninjau sintetis')
                else:
                    k.update(status_tinjauan='DILANJUTKAN', alasan_tinjauan=f'{label}: klarifikasi diterima')
            kue.append(k)
            if status == 'DIHENTIKAN_PRASELEKSI':
                continue
            row['kode_checkin'] = kode_baru()
            if status == 'TIDAK_HADIR':
                continue
            durasi = int((selesai_dt - mulai_dt).total_seconds() // 60)
            checkin = mulai_dt + dt.timedelta(minutes=rnd.randint(0, durasi - 60))
            row['waktu_checkin'] = checkin
            sid += 1
            kep = rnd.choices(['LAYAK', 'DITUNDA', 'DITOLAK'], [0.85, 0.12, 0.03])[0]
            ws = checkin + dt.timedelta(minutes=rnd.randint(10, 40))
            vital = _vital_layak(rnd, 45)
            if kep != 'LAYAK':                                         # satu kriteria objektif di luar batas
                cacat = rnd.choice(['kadar_hb', 'tekanan_sistolik', 'berat_badan'])
                vital[cacat] = {'kadar_hb': round(rnd.uniform(10.5, 12.4), 1), 'tekanan_sistolik': rnd.randint(161, 175),
                                'berat_badan': round(rnd.uniform(38, 44.9), 2)}[cacat]
            sel.append(dict(id_seleksi=sid, id_pemesanan=pid, id_petugas=rnd.randint(1, N_PETUGAS), waktu_seleksi=ws, **vital,
                            hasil_pemeriksaan_kesehatan=None, keputusan_seleksi=kep,
                            alasan_keputusan=None if kep == 'LAYAK' else f'{label}: kriteria objektif tidak terpenuhi'))
            if p['id_golongan_darah'] is None:
                p['id_golongan_darah'] = gol_asli[p['id_pendonor']]   # dikonfirmasi pada seleksi pertama
            if kep != 'LAYAK':
                continue
            yid += 1
            ok = rnd.random() > 0.05
            wp = ws + dt.timedelta(minutes=rnd.randint(10, 30))
            vol = (450 if vital['berat_badan'] >= 55 and rnd.random() < 0.6 else 350) if ok else None
            pen.append(dict(id_penyumbangan=yid, id_seleksi=sid, id_petugas_pencatat=rnd.randint(1, N_PETUGAS), waktu_pengambilan=wp,
                            volume_ml=vol, hasil_penyumbangan='BERHASIL' if ok else 'GAGAL',
                            alasan_gagal=None if ok else f'{label}: pengambilan dihentikan'))
            if not ok:
                continue
            berhasil_terakhir[p['id_pendonor']] = j['tanggal']
            for kid_, _, _, simpan in rnd.sample(KOMP, rnd.choice([1, 2, 3])):
                uid += 1
                buat = wp.date(); kdl = buat + dt.timedelta(simpan)
                st, wl, wd, pel, cat = 'MENUNGGU_PELULUSAN', None, None, None, None
                if buat + dt.timedelta(2) <= akhir:
                    wl = dt.datetime.combine(buat + dt.timedelta(rnd.randint(0, 2)), dt.time(rnd.randint(8, 16), 0))
                    if wl <= wp: wl = wp + dt.timedelta(minutes=rnd.randint(30, 240))
                    pel = rnd.randint(1, N_PETUGAS)
                    st = 'DITOLAK' if rnd.random() < 0.04 else 'TERSEDIA'
                    if st == 'DITOLAK': cat = f'{label}: tidak lulus uji sintetis'
                    if st == 'TERSEDIA' and wl.date() <= kdl and rnd.random() < 0.75:
                        dd = wl.date() + dt.timedelta(rnd.randint(0, max(0, min((kdl - wl.date()).days, 30))))
                        cand = max(dt.datetime.combine(dd, dt.time(rnd.randint(8, 20), 0)), wl + dt.timedelta(minutes=rnd.randint(5, 120)))
                        if cand.date() <= kdl and cand.date() <= akhir:
                            wd, st = cand, 'DIDISTRIBUSIKAN'
                unit.append(dict(id_unit=uid, nomor_unit=f'SIN-{uid:07d}', id_penyumbangan=yid, id_jenis_komponen=kid_,
                                 id_golongan_darah=p['id_golongan_darah'], id_petugas_pencatat=rnd.randint(1, N_PETUGAS),
                                 id_petugas_pelulus=pel, tanggal_pembuatan=buat, tanggal_kedaluwarsa=kdl, waktu_pelulusan=wl,
                                 status_unit=st, catatan_pelulusan=cat, waktu_distribusi=wd))

    ambang = []
    for k, _, _, _ in KOMP:
        for g, _, _ in GOL:
            if rnd.random() < 0.8:
                ambang.append(dict(id_ambang=len(ambang) + 1, id_jenis_komponen=k, id_golongan_darah=g, jumlah_minimum=rnd.choice([2, 3, 5, 8])))

    data = dict(golongan_darah=[dict(id_golongan_darah=g, abo=a, rhesus=r) for g, a, r in GOL],
                jenis_komponen_darah=[dict(id_jenis_komponen=k, kode_komponen=c, nama_komponen=n) for k, c, n, _ in KOMP],
                akun=akun, petugas=petugas, pendonor=pendonor, jadwal_pelayanan=jadwal, pemesanan_donor=pem,
                kuesioner_pradonasi=kue, seleksi_donor=sel, penyumbangan=pen, unit_komponen_darah=unit, ambang_persediaan=ambang)
    if fixture_tepi:   # ditambahkan SESUDAH dataset utama dengan RNG terpisah -> baris dataset utama tidak berubah
        tambah_fixture_tepi(data, random.Random(seed * 1000 + 17), akhir, acuan, domisili, kel, label)
    check_invariants(data, domisili_pada, legacy_sebelum)
    # invarian kode domisili: hanya kode dari daftar wilayah yang dipakai (atau NULL legacy)
    sah = set(kel)
    asing = {p['kode_kelurahan'] for p in data['pendonor'] if p['kode_kelurahan'] and p['kode_kelurahan'] not in sah} | \
            {x['kode_kelurahan_saat_pesan'] for x in data['pemesanan_donor'] if x['kode_kelurahan_saat_pesan'] and x['kode_kelurahan_saat_pesan'] not in sah}
    assert not asing, f'kode domisili di luar daftar wilayah: {sorted(asing)[:5]}'
    return data


def tambah_fixture_tepi(d, rf, akhir, acuan, domisili, kel=KEL, label=LABEL):
    """Kasus tepi KHUSUS TEST: pendonor Rh-negatif, unit MENUNGGU_PELULUSAN, pemesanan TERJADWAL mendatang
    (dengan/ tanpa kode, MENUNGGU_TINJAUAN), tinjauan KEDALUWARSA & DIBATALKAN, serta pemberitahuan."""
    nxt = {t: max((next(iter(r.values())) for r in rows), default=0) for t, rows in d.items()}

    def nid(t):
        nxt[t] += 1
        return nxt[t]
    peninjau = [p['id_petugas'] for p in d['petugas'] if p['boleh_meninjau_kuesioner']]

    def jadwal(tgl, jm, js, status, kap=30):
        j = dict(id_jadwal=nid('jadwal_pelayanan'), tanggal=tgl, jam_mulai=dt.time(jm), jam_selesai=dt.time(js), kapasitas=kap, status_jadwal=status)
        d['jadwal_pelayanan'].append(j)
        return j

    def pesan(p, j, status, wpesan, kode=None, checkin=None):
        x = dict(id_pemesanan=nid('pemesanan_donor'), id_pendonor=p['id_pendonor'], id_jadwal=j['id_jadwal'], waktu_pemesanan=wpesan,
                 kode_checkin=kode, waktu_checkin=checkin, status_pemesanan=status, kode_kelurahan_saat_pesan=p['kode_kelurahan'])
        d['pemesanan_donor'].append(x)
        return x

    def kues(x, wisi, status, pola='AMAN', peninjau_=None, wt=None, alasan=None):
        d['kuesioner_pradonasi'].append(dict(id_kuesioner=nid('kuesioner_pradonasi'), id_pemesanan=x['id_pemesanan'], waktu_pengisian=wisi,
                                             status_tinjauan=status, id_petugas_peninjau=peninjau_, waktu_tinjauan=wt, alasan_tinjauan=alasan,
                                             pola_jawaban=pola, butir_pemicu=rf.randint(2, 41) if pola == 'MEMICU' else None))

    def kode():
        return 'UDD-F' + ''.join(rf.choice('0123456789ABCDEF') for _ in range(11))

    # (1) 12 pendonor Rh-negatif, dua donasi berhasil: kunjungan kedua (akhir-1) menghasilkan unit MENUNGGU_PELULUSAN
    jb, ja = jadwal(akhir - dt.timedelta(70), 8, 12, 'DITUTUP'), jadwal(akhir - dt.timedelta(1), 8, 12, 'DITUTUP')
    for n, g in enumerate([2, 4, 6, 8] * 3):
        i = nid('pendonor'); aid = nid('akun'); kode_kel = kel[n % len(kel)]
        d['akun'].append(dict(id_akun=aid, email=f'sintetis.rhneg{n + 1:02d}@contoh.test', peran='PENDONOR', status_akun='AKTIF'))
        p = dict(id_pendonor=i, id_akun=aid, id_golongan_darah=g, nik=f'9998{i:012d}', nomor_donor=f'DNR-{i:06d}',
                 nama_lengkap=f'{label} Rh-negatif {n + 1:02d}', jenis_kelamin=['LAKI_LAKI', 'PEREMPUAN'][n % 2], tanggal_lahir=dt.date(1990, 1 + n % 12, 10),
                 tempat_lahir='Kota Uji', alamat=f'Jl. Sintetis Fixture No. {n + 1} ({label})', kode_kelurahan=kode_kel,
                 nomor_telepon=f'0898{i:08d}', pekerjaan=None, alamat_kantor=None)
        d['pendonor'].append(p); domisili[i] = [(dt.date.min, kode_kel)]
        for j, pending in ((jb, False), (ja, True)):
            mulai_dt = dt.datetime.combine(j['tanggal'], j['jam_mulai'])
            x = pesan(p, j, 'SELESAI', mulai_dt - dt.timedelta(days=3), kode(), mulai_dt + dt.timedelta(minutes=10 + n))
            kues(x, mulai_dt - dt.timedelta(days=2), 'TIDAK_PERLU')
            ws = x['waktu_checkin'] + dt.timedelta(minutes=15)
            sid = nid('seleksi_donor')
            d['seleksi_donor'].append(dict(id_seleksi=sid, id_pemesanan=x['id_pemesanan'], id_petugas=1, waktu_seleksi=ws, **_vital_layak(rf, 56),
                                           hasil_pemeriksaan_kesehatan=None, keputusan_seleksi='LAYAK', alasan_keputusan=None))
            wp = ws + dt.timedelta(minutes=20); yid = nid('penyumbangan')
            d['penyumbangan'].append(dict(id_penyumbangan=yid, id_seleksi=sid, id_petugas_pencatat=2, waktu_pengambilan=wp, volume_ml=450,
                                          hasil_penyumbangan='BERHASIL', alasan_gagal=None))
            for k_, simpan in ((2, 42), (3, 5) if pending else (4, 365)):
                lulus = None if pending else wp + dt.timedelta(hours=3)
                d['unit_komponen_darah'].append(dict(id_unit=nid('unit_komponen_darah'), nomor_unit=f'SIN-{nxt["unit_komponen_darah"]:07d}',
                                                     id_penyumbangan=yid, id_jenis_komponen=k_, id_golongan_darah=g, id_petugas_pencatat=3,
                                                     id_petugas_pelulus=None if pending else 4, tanggal_pembuatan=wp.date(),
                                                     tanggal_kedaluwarsa=wp.date() + dt.timedelta(simpan), waktu_pelulusan=lulus,
                                                     status_unit='MENUNGGU_PELULUSAN' if pending else 'TERSEDIA', catatan_pelulusan=None, waktu_distribusi=None))

    # (2) Pemesanan mendatang (sesudah tanggal acuan): pendonor utama tanpa donasi berhasil 90 hari terakhir
    sukses = {}
    for y in d['penyumbangan']:
        if y['hasil_penyumbangan'] == 'BERHASIL':
            pid_ = next(x for x in d['pemesanan_donor'] if x['id_pemesanan'] == next(s for s in d['seleksi_donor'] if s['id_seleksi'] == y['id_seleksi'])['id_pemesanan'])['id_pendonor']
            sukses[pid_] = max(sukses.get(pid_, dt.date.min), y['waktu_pengambilan'].date())
    f1, f2 = jadwal(acuan + dt.timedelta(5), 9, 14, 'DIBUKA', 20), jadwal(acuan + dt.timedelta(12), 16, 20, 'DIBUKA', 20)
    calon = [p for p in d['pendonor'][:400] if p['kode_kelurahan'] and (acuan - sukses.get(p['id_pendonor'], dt.date.min)).days > 90
             and _usia(p['tanggal_lahir'], f2['tanggal']) >= 17][:9]
    for n, p in enumerate(calon):
        j = f1 if n % 2 == 0 else f2
        wpesan = dt.datetime.combine(acuan - dt.timedelta(days=1 + n % 5), dt.time(10, n))
        if n < 5:      # kuesioner tanpa pemicu -> kode terbit
            x = pesan(p, j, 'TERJADWAL', wpesan, kode()); kues(x, wpesan + dt.timedelta(hours=2), 'TIDAK_PERLU')
        elif n < 7:    # tertahan menunggu tinjauan Z2
            x = pesan(p, j, 'TERJADWAL', wpesan); kues(x, wpesan + dt.timedelta(hours=2), 'MENUNGGU_TINJAUAN', 'MEMICU')
        elif n < 8:    # dibatalkan pendonor saat tertahan
            x = pesan(p, j, 'DIBATALKAN', wpesan)
            kues(x, wpesan + dt.timedelta(hours=2), 'DIBATALKAN', 'MEMICU', None, wpesan + dt.timedelta(hours=5), f'{label}: pemesanan dibatalkan oleh Pendonor')
        else:          # tanpa kuesioner (belum diisi)
            pesan(p, j, 'TERJADWAL', wpesan)

    # (3) Tinjauan KEDALUWARSA: tertahan sampai jam pelayanan berakhir, ditutup peninjau
    jk = jadwal(akhir - dt.timedelta(20), 8, 12, 'DITUTUP')
    p = next(p for p in d['pendonor'][:400] if p['kode_kelurahan'] and p not in calon and _usia(p['tanggal_lahir'], jk['tanggal']) >= 17)
    mulai_dt = dt.datetime.combine(jk['tanggal'], jk['jam_mulai'])
    x = pesan(p, jk, 'DIHENTIKAN_PRASELEKSI', mulai_dt - dt.timedelta(days=2))
    kues(x, mulai_dt - dt.timedelta(days=1), 'KEDALUWARSA', 'MEMICU', peninjau[0], dt.datetime.combine(jk['tanggal'], dt.time(13, 0)),
         f'{label}: ditutup karena waktu pelayanan berakhir')

    # (4) Pemberitahuan
    for n in range(30):
        p = d['pendonor'][rf.randrange(400)]
        dibuat = dt.datetime.combine(acuan - dt.timedelta(days=rf.randint(1, 300)), dt.time(rf.randint(8, 17), rf.randint(0, 59)))
        d.setdefault('pemberitahuan', []).append(dict(id_pemberitahuan=n + 1, id_pendonor=p['id_pendonor'], id_petugas_pengirim=rf.choice([1, 2, 3]),
                                                       isi_pesan=f'{label}: undangan donor (pesan sintetis)', waktu_dibuat=dibuat,
                                                       waktu_dibaca=dibuat + dt.timedelta(hours=rf.randint(1, 72)) if rf.random() < 0.6 else None))


def check_invariants(data, domisili_pada=None, legacy_sebelum=None):
    """Gagal = AssertionError. Dipanggil generator; test unit memanggilnya juga pada data yang sengaja dirusak."""
    by = {t: {next(iter(r.values())): r for r in rows} for t, rows in data.items()}
    pd_, jd, pm, sl, py = by['pendonor'], by['jadwal_pelayanan'], by['pemesanan_donor'], by['seleksi_donor'], by['penyumbangan']
    for t, rows in data.items():
        assert len(by[t]) == len(rows), f'PK unik {t}'
    fk = [('petugas', 'id_akun', 'akun'), ('pendonor', 'id_akun', 'akun'), ('pemesanan_donor', 'id_pendonor', 'pendonor'),
          ('pemesanan_donor', 'id_jadwal', 'jadwal_pelayanan'), ('kuesioner_pradonasi', 'id_pemesanan', 'pemesanan_donor'),
          ('seleksi_donor', 'id_pemesanan', 'pemesanan_donor'), ('seleksi_donor', 'id_petugas', 'petugas'),
          ('penyumbangan', 'id_seleksi', 'seleksi_donor'), ('penyumbangan', 'id_petugas_pencatat', 'petugas'),
          ('unit_komponen_darah', 'id_penyumbangan', 'penyumbangan'), ('unit_komponen_darah', 'id_jenis_komponen', 'jenis_komponen_darah'),
          ('unit_komponen_darah', 'id_golongan_darah', 'golongan_darah'), ('unit_komponen_darah', 'id_petugas_pencatat', 'petugas'),
          ('unit_komponen_darah', 'id_petugas_pelulus', 'petugas'), ('kuesioner_pradonasi', 'id_petugas_peninjau', 'petugas'),
          ('pendonor', 'id_golongan_darah', 'golongan_darah'), ('ambang_persediaan', 'id_jenis_komponen', 'jenis_komponen_darah'),
          ('ambang_persediaan', 'id_golongan_darah', 'golongan_darah'),
          ('pemberitahuan', 'id_pendonor', 'pendonor'), ('pemberitahuan', 'id_petugas_pengirim', 'petugas')]
    for b in data.get('pemberitahuan', []):
        assert b['waktu_dibaca'] is None or b['waktu_dibaca'] >= b['waktu_dibuat'], 'dibaca sebelum dibuat'
    for t, col, ref in fk:
        for r in data.get(t, []):
            assert r[col] is None or r[col] in by[ref], f'orphan {t}.{col}={r[col]}'
    for t, cols in [('akun', ['email']), ('pendonor', ['nik', 'nomor_donor', 'id_akun']), ('petugas', ['nomor_petugas', 'id_akun']),
                    ('unit_komponen_darah', ['nomor_unit']), ('kuesioner_pradonasi', ['id_pemesanan']), ('seleksi_donor', ['id_pemesanan']),
                    ('penyumbangan', ['id_seleksi'])]:
        for c in cols:
            vals = [r[c] for r in data[t]]
            assert len(set(vals)) == len(vals), f'duplikat {t}.{c}'
    kode = [r['kode_checkin'] for r in data['pemesanan_donor'] if r['kode_checkin']]
    assert len(set(kode)) == len(kode), 'duplikat kode_checkin'
    terisi = defaultdict(int)
    kue_by_pm = {k['id_pemesanan']: k for k in data['kuesioner_pradonasi']}
    sel_by_pm = {s['id_pemesanan']: s for s in data['seleksi_donor']}
    for x in data['pemesanan_donor']:
        j, p = jd[x['id_jadwal']], pd_[x['id_pendonor']]
        terisi[j['id_jadwal']] += 1
        assert x['status_pemesanan'] in ('TERJADWAL', 'CHECK_IN', 'SELESAI', 'DIBATALKAN', 'TIDAK_HADIR', 'DIHENTIKAN_PRASELEKSI')
        assert _usia(p['tanggal_lahir'], j['tanggal']) >= 17, 'usia'
        mulai_dt = dt.datetime.combine(j['tanggal'], j['jam_mulai']); selesai_dt = dt.datetime.combine(j['tanggal'], j['jam_selesai'])
        assert x['waktu_pemesanan'] < mulai_dt, 'pesan sebelum jadwal'
        if j['status_jadwal'] == 'DIBATALKAN': assert x['status_pemesanan'] == 'DIBATALKAN'
        k = kue_by_pm.get(x['id_pemesanan'])
        if x['waktu_checkin'] is not None:
            assert mulai_dt <= x['waktu_checkin'] <= selesai_dt, 'check-in di luar jam layanan'
            assert x['kode_checkin'] and k and k['waktu_pengisian'] <= x['waktu_checkin']
        assert (x['id_pemesanan'] in sel_by_pm) == (x['waktu_checkin'] is not None) == (x['status_pemesanan'] == 'SELESAI')
        if x['status_pemesanan'] == 'DIHENTIKAN_PRASELEKSI':
            assert k and k['status_tinjauan'] in ('DITUNDA', 'DITOLAK', 'KEDALUWARSA') and x['kode_checkin'] is None
        if x['kode_checkin']:
            assert k and k['status_tinjauan'] in ('TIDAK_PERLU', 'DILANJUTKAN')
        if k:
            st = k['status_tinjauan']
            assert x['waktu_pemesanan'] <= k['waktu_pengisian'] <= mulai_dt
            assert (st == 'TIDAK_PERLU') == (k['pola_jawaban'] == 'AMAN'), 'pola jawaban vs status tinjauan'
            if st in ('DILANJUTKAN', 'DITUNDA', 'DITOLAK', 'KEDALUWARSA'):
                assert by['petugas'][k['id_petugas_peninjau']]['boleh_meninjau_kuesioner'] == 1, 'peninjau tanpa hak Z2'
                assert k['alasan_tinjauan'] and k['waktu_tinjauan'] >= k['waktu_pengisian']
                if st == 'KEDALUWARSA':
                    assert k['waktu_tinjauan'] > selesai_dt and x['status_pemesanan'] == 'DIHENTIKAN_PRASELEKSI', 'KEDALUWARSA hanya sesudah jam selesai'
                else:
                    assert k['waktu_tinjauan'] <= mulai_dt
            elif st == 'MENUNGGU_TINJAUAN':
                assert x['status_pemesanan'] == 'TERJADWAL' and x['kode_checkin'] is None and k['id_petugas_peninjau'] is None and k['waktu_tinjauan'] is None
            elif st == 'DIBATALKAN':
                assert x['status_pemesanan'] == 'DIBATALKAN' and k['id_petugas_peninjau'] is None and k['waktu_tinjauan'] >= k['waktu_pengisian'] and k['alasan_tinjauan']
            else:
                assert st == 'TIDAK_PERLU' and k['id_petugas_peninjau'] is None and k['waktu_tinjauan'] is None
        if x['status_pemesanan'] == 'DIBATALKAN' and k:
            assert k['status_tinjauan'] == 'DIBATALKAN', 'pemesanan batal dengan kuesioner aktif'
        if domisili_pada is not None:
            harap = None if x['waktu_pemesanan'].date() < legacy_sebelum else domisili_pada(x['id_pendonor'], x['waktu_pemesanan'].date())
            assert x['kode_kelurahan_saat_pesan'] == harap, 'snapshot domisili saat pesan'
    for jid, n in terisi.items():
        assert n <= jd[jid]['kapasitas'], 'kapasitas'
    for s in data['seleksi_donor']:
        x = pm[s['id_pemesanan']]
        assert s['waktu_seleksi'] >= x['waktu_checkin']
        layak = (s['berat_badan'] >= 45 and 90 <= s['tekanan_sistolik'] <= 160 and 60 <= s['tekanan_diastolik'] <= 100
                 and s['tekanan_sistolik'] - s['tekanan_diastolik'] > 20 and 50 <= s['denyut_nadi'] <= 100
                 and 36.5 <= s['suhu_tubuh'] <= 37.5 and 12.5 <= s['kadar_hb'] <= 17)
        if s['keputusan_seleksi'] == 'LAYAK': assert layak, 'LAYAK tanpa kriteria objektif'
        assert pd_[x['id_pendonor']]['id_golongan_darah'] is not None, 'golongan dikonfirmasi saat seleksi'
    for y in data['penyumbangan']:
        s = sl[y['id_seleksi']]
        assert s['keputusan_seleksi'] == 'LAYAK' and y['waktu_pengambilan'] >= s['waktu_seleksi']
        if y['hasil_penyumbangan'] == 'BERHASIL':
            assert y['volume_ml'] in (350, 450)
            assert s['berat_badan'] >= (55 if y['volume_ml'] == 450 else 45), 'volume vs berat badan'
    for u in data['unit_komponen_darah']:
        y = py[u['id_penyumbangan']]
        assert y['hasil_penyumbangan'] == 'BERHASIL', 'unit dari penyumbangan GAGAL'
        assert u['tanggal_kedaluwarsa'] >= u['tanggal_pembuatan'] == y['waktu_pengambilan'].date()
        if u['status_unit'] == 'MENUNGGU_PELULUSAN':
            assert u['waktu_pelulusan'] is None and u['waktu_distribusi'] is None and u['id_petugas_pelulus'] is None
        else:
            assert u['waktu_pelulusan'] is not None and u['waktu_pelulusan'] >= y['waktu_pengambilan'] and u['id_petugas_pelulus']
        if u['status_unit'] == 'DIDISTRIBUSIKAN':
            assert u['waktu_distribusi'] >= u['waktu_pelulusan'] and u['waktu_distribusi'].date() <= u['tanggal_kedaluwarsa']
        else:
            assert u['waktu_distribusi'] is None
        gol = pd_[pm[sl[y['id_seleksi']]['id_pemesanan']]['id_pendonor']]['id_golongan_darah']
        assert u['id_golongan_darah'] == gol, 'golongan unit = golongan pendonor'


def _fmt(v):
    if v is None: return ''
    if isinstance(v, dt.datetime): return v.strftime('%Y-%m-%d %H:%M:%S')
    if isinstance(v, (dt.date, dt.time)): return v.isoformat()
    return v


def write_csv(data, out):
    os.makedirs(out, exist_ok=True)
    for nama, rows in data.items():
        with open(os.path.join(out, nama + '.csv'), 'w', newline='', encoding='utf-8') as f:
            w = csv.DictWriter(f, fieldnames=list(rows[0]), lineterminator='\n')
            w.writeheader()
            w.writerows({k: _fmt(v) for k, v in r.items()} for r in rows)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', required=True); ap.add_argument('--seed', type=int, default=7); ap.add_argument('--pendonor', type=int, default=400)
    ap.add_argument('--mulai', default='2024-01-01'); ap.add_argument('--akhir', default='2026-10-31')
    ap.add_argument('--wilayah-resmi', help='CSV kandidat master Kepmendagri; aktifkan mode DEMO')
    a = ap.parse_args()
    kel = kel_w = label = None
    if a.wilayah_resmi:                                # mode DEMO: kode wilayah resmi kandidat, label DATA SINTETIS/DEMO
        kel, kel_w = wilayah_demo(a.wilayah_resmi)
        label = LABEL_DEMO
    data = generate(a.seed, a.pendonor, dt.date.fromisoformat(a.mulai), dt.date.fromisoformat(a.akhir), kel=kel, kel_w=kel_w, label=label)
    write_csv(data, a.out)
    print('OK invarian | ' + ' '.join(f'{t}={len(r)}' for t, r in data.items()))


if __name__ == '__main__':
    main()
