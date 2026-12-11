"""Generator DATA SINTETIS (KHUSUS TEST) untuk skema OLTP Gerbang 2 (main@d6cd6dd + migration wilayah). Keluaran CSV saja.

Pola, bobot, dan masa simpan di sini ILUSTRATIF, bukan data epidemiologi atau SOP UDD; jangan disajikan sebagai kondisi nyata.
Aturan bisnis yang diikuti (path di working copy dev):
  usia >=17 (AuthController/PetugasSeleksiController), kapasitas (PendonorPemesananController), check-in hanya
  jam_mulai..jam_selesai (PetugasCheckinController), kriteria objektif LAYAK (PetugasSeleksiController:127-140),
  volume 350 >=45 kg / 450 >=55 kg (PetugasPenyumbanganController:184-195), unit hanya dari penyumbangan BERHASIL,
  golongan unit = golongan pendonor, distribusi sesudah pelulusan dan sebelum kedaluwarsa, snapshot domisili saat pesan.
Wilayah = kode KHUSUS_TEST dari WilayahKhususTestSeeder (T9 = dalam wilayah uji, T8 = luar wilayah uji); bukan kode Kemendagri.
Pemakaian: python -I gen_dummy_oltp_v2.py --out DIR [--seed 7] [--pendonor 400] [--mulai 2024-01-01] [--akhir 2026-12-06]
"""
import argparse, calendar, csv, datetime as dt, os, random
from collections import defaultdict

GOL = [(1, 'A', 'POSITIF'), (2, 'A', 'NEGATIF'), (3, 'B', 'POSITIF'), (4, 'B', 'NEGATIF'),
       (5, 'AB', 'POSITIF'), (6, 'AB', 'NEGATIF'), (7, 'O', 'POSITIF'), (8, 'O', 'NEGATIF')]   # urutan = GolonganDarahSeeder
GOL_W = [0.245, 0.0025, 0.285, 0.0025, 0.065, 0.0025, 0.395, 0.0025]                              # ilustratif: O > B > A > AB, Rh- < 1%
KOMP = [(1, 'WB', 'Whole Blood', 35), (2, 'PRC', 'Packed Red Cell', 42),
        (3, 'TC', 'Thrombocyte Concentrate', 5), (4, 'FFP', 'Fresh Frozen Plasma', 365)]         # masa simpan ilustratif
KEL = ['T9.01.01.0001', 'T9.01.01.0002', 'T9.01.02.0001', 'T9.01.02.0002', 'T9.02.01.2001', 'T8.01.01.0001']
KEL_W = [0.30, 0.20, 0.20, 0.12, 0.10, 0.08]                                                     # T8 = luar wilayah uji
SESI = [(dt.time(8, 0), dt.time(12, 0)), (dt.time(9, 0), dt.time(14, 0)), (dt.time(16, 0), dt.time(20, 0))]
N_PETUGAS = 6
N_HARI_STOK = 3   # Permenkes 91/2015 hlm. 192: jumlah hari stok harus tersedia (contoh 3, 4, atau 7); dipakai angka terkecil
LABEL = 'KHUSUS TEST'
AKHIR = dt.date(2026, 12, 6)
ACUAN = dt.date(2026, 12, 7)                          # "hari ini" data: jadwal sesudah tanggal ini = pendaftaran mendatang
MASA_SIMPAN_MAKS = {'WB': 35, 'PRC': 42, 'TC': 5, 'FFP': 730}   # sama dengan JenisKomponenDarah::MASA_SIMPAN_MAKS_HARI
# Sebaran umur mode realistis (ilustratif, mengikuti pola donor UDD PMI: terbanyak 25-44 tahun, sangat sedikit di atas 65).
UMUR_PITA = [((17, 19), 6), ((20, 24), 14), ((25, 29), 15), ((30, 34), 17), ((35, 39), 15), ((40, 44), 13),
             ((45, 49), 9), ((50, 54), 6), ((55, 59), 3.5), ((60, 64), 1.5), ((65, 67), 0.5)]
# Penundaan seleksi (ilustratif): perempuan lebih sering ditunda karena Hb (batas 12,5 g/dL sama untuk semua).
TUNDA_JK = {'LAKI_LAKI': (0.10, 0.60), 'PEREMPUAN': (0.17, 0.70)}   # (peluang ditunda, bagian karena Hb)
# Penurunan kunjungan (ilustratif): Ramadan dan libur akhir tahun.
MUSIM_RENDAH = [(dt.date(2024, 3, 11), dt.date(2024, 4, 16), 0.5), (dt.date(2025, 3, 1), dt.date(2025, 4, 6), 0.5),
                (dt.date(2026, 2, 18), dt.date(2026, 3, 26), 0.5), (dt.date(2024, 12, 20), dt.date(2025, 1, 5), 0.7),
                (dt.date(2025, 12, 20), dt.date(2026, 1, 5), 0.7),
                # 2022-2023 (dipakai bila --mulai lebih awal): Ramadan sampai seminggu setelah Idul Fitri (2 Mei 2022, 22 April 2023) dan libur akhir tahun
                (dt.date(2022, 4, 2), dt.date(2022, 5, 8), 0.5), (dt.date(2023, 3, 23), dt.date(2023, 4, 28), 0.5),
                (dt.date(2021, 12, 20), dt.date(2022, 1, 5), 0.7), (dt.date(2022, 12, 20), dt.date(2023, 1, 5), 0.7),
                (dt.date(2023, 12, 20), dt.date(2024, 1, 5), 0.7)]
ALASAN_DITUNDA = {'kadar_hb': 'Kadar Hb {v} g/dL di bawah batas 12,5 g/dL', 'tekanan_sistolik': 'Tekanan sistolik {v} mmHg di atas batas 160 mmHg',
                  'berat_badan': 'Berat badan {v} kg di bawah batas 45 kg',
                  'suhu_tubuh': 'Suhu tubuh {v} derajat Celsius di atas batas 37,5', 'denyut_nadi': 'Denyut nadi {v} per menit di luar batas 50 sampai 100'}
ALASAN_DITOLAK = ['Riwayat hepatitis (penolakan permanen)', 'Riwayat penyakit jantung (penolakan permanen)',
                  'Riwayat kanker (penolakan permanen)', 'Riwayat penggunaan narkoba suntik (penolakan permanen)']


LABEL_DEMO = 'DATA SINTETIS/DEMO'
FOKUS_DEMO = '35.78'                                   # Kota Surabaya: KANDIDAT fokus analitik (belum keputusan resmi)
LUAR_DEMO = ['35.15', '35.25', '35.73', '35.26']       # Sidoarjo, Gresik, Kota Malang, Bangkalan (pembanding luar fokus, semua Jawa Timur)


def wilayah_demo(csv_path, n_luar_per_kab=12):
    """Kode kelurahan/desa RESMI dari CSV kandidat master (bukan karangan): seluruh kelurahan kota fokus (bobot 65%)
    + n kode berjarak rata (tersebar lintas kecamatan) dari tiap kab/kota pembanding (bobot 35%). Deterministik."""
    with open(csv_path, encoding='utf-8') as f:
        rows = [r for r in csv.DictReader(f) if r['tingkat'] == 'KELURAHAN_DESA']
    fokus = sorted(r['kode'] for r in rows if r['kode'].startswith(FOKUS_DEMO + '.'))
    def sebar(kab):   # n kode berjarak rata di urutan kode: tersebar ke banyak kecamatan, bukan menumpuk di satu kecamatan
        semua = sorted(r['kode'] for r in rows if r['kode'].startswith(kab + '.'))
        return semua[::max(1, len(semua) // n_luar_per_kab)][:n_luar_per_kab]
    luar = [k for kab in LUAR_DEMO for k in sebar(kab)]
    if not fokus or len(luar) < len(LUAR_DEMO):
        raise SystemExit('CSV master tidak memuat kode fokus/pembanding yang diharapkan')
    # Porsi luar kota (ilustratif): Sidoarjo > Gresik > Bangkalan > Kota Malang, sesuai kedekatan dengan Surabaya.
    porsi = {'35.15': 0.13, '35.25': 0.10, '35.26': 0.07, '35.73': 0.05}
    w_luar = []
    for kab in LUAR_DEMO:
        n = sum(1 for k in luar if k.startswith(kab + '.'))
        w_luar += [porsi[kab] / n] * n
    return fokus + luar, [0.65 / len(fokus)] * len(fokus) + w_luar


def _tambah_bulan(tgl, n):
    """Sama dengan Carbon addMonthsNoOverflow (aturan jarak donor di PendonorDonorBerikutnyaCalculator)."""
    b = tgl.month - 1 + n
    th, bl = tgl.year + b // 12, b % 12 + 1
    return dt.date(th, bl, min(tgl.day, calendar.monthrange(th, bl)[1]))


def _musim(tgl):
    return next((f for a, b, f in MUSIM_RENDAH if a <= tgl <= b), 1.0)


def _angka(v):
    return str(v).replace('.', ',')


def _usia(lahir, pada):
    return pada.year - lahir.year - ((pada.month, pada.day) < (lahir.month, lahir.day))


def _vital_layak(rnd, min_bb):
    sis = rnd.randint(100, 150)
    return dict(berat_badan=round(rnd.uniform(min_bb, 95), 2), tekanan_sistolik=sis,
                tekanan_diastolik=rnd.randint(65, min(95, sis - 21)), denyut_nadi=rnd.randint(60, 95),
                suhu_tubuh=round(rnd.uniform(36.5, 37.4), 1), kadar_hb=round(rnd.uniform(12.5, 16.5), 1))


def generate(seed=7, n_pendonor=400, mulai=dt.date(2024, 1, 1), akhir=AKHIR, legacy_hari=60,
             fixture_tepi=True, acuan=ACUAN, kel=None, kel_w=None, label=None, realistis=False):
    kel, kel_w, label = kel or KEL, kel_w or KEL_W, label or LABEL   # default = mode uji T8/T9 (tidak berubah)
    rnd = random.Random(seed)
    legacy_sebelum = dt.date.min if realistis else mulai + dt.timedelta(legacy_hari)   # realistis: tidak ada data lama tanpa snapshot       # pemesanan sebelum tanggal ini = data lama tanpa snapshot

    akun, petugas = [], []
    for i in range(1, N_PETUGAS + 1):
        akun.append(dict(id_akun=i, email=f'sintetis.petugas{i:02d}@contoh.test', peran='PETUGAS', status_akun='AKTIF'))
        petugas.append(dict(id_petugas=i, id_akun=i, nomor_petugas=f'SIN-PTG-{i:02d}', nama_petugas=f'{label} Petugas {i:02d}',
                            boleh_meninjau_kuesioner=1 if i <= 2 else 0))
    peninjau = [p['id_petugas'] for p in petugas if p['boleh_meninjau_kuesioner']]

    # Pendonor + riwayat domisili (sebagian pindah sekali); kode_kelurahan pendonor = domisili terkini.
    pendonor, gol_asli, domisili = [], {}, {}
    for i in range(1, n_pendonor + 1):
        if realistis:
            (u0, u1), _ = rnd.choices(UMUR_PITA, [w for _, w in UMUR_PITA])[0]
            lahir = dt.date(2025 - rnd.randint(u0, u1), rnd.randint(1, 12), rnd.randint(1, 28))
            legacy = False                                  # semua pendonor punya alamat
        else:
            lahir = dt.date(rnd.randint(1958, 2008), rnd.randint(1, 12), rnd.randint(1, 28))
            legacy = rnd.random() < 0.05
        jk = rnd.choices(['LAKI_LAKI', 'PEREMPUAN'], [0.75, 0.25])[0] if realistis else None
        k0 = None if legacy else rnd.choices(kel, kel_w)[0]
        riwayat = [(dt.date.min, k0)]
        if not legacy and rnd.random() < 0.12:
            pindah = mulai + dt.timedelta(rnd.randint(90, (akhir - mulai).days - 30))
            riwayat.append((pindah, rnd.choice([k for k in kel if k != k0])))
        domisili[i] = riwayat
        aid = N_PETUGAS + i
        akun.append(dict(id_akun=aid, email=f'sintetis.p{i:05d}@contoh.test', peran='PENDONOR', status_akun='AKTIF'))
        pendonor.append(dict(id_pendonor=i, id_akun=aid, id_golongan_darah=None, nik=f'9999{i:012d}', nomor_donor=f'DNR-{i:06d}',
                             nama_lengkap=f'{label} Pendonor {i:05d}', jenis_kelamin=jk or rnd.choice(['LAKI_LAKI', 'PEREMPUAN']),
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
    terisi, berhasil_terakhir, kode_terpakai, ditolak_permanen = defaultdict(int), {}, set(), set()
    pid = kid = sid = yid = uid = 0

    def kode_baru():
        while True:
            k = 'UDD-' + ''.join(rnd.choice('0123456789ABCDEF') for _ in range(12))
            if k not in kode_terpakai:
                kode_terpakai.add(k)
                return k

    for p in pendonor:
        if realistis:   # sebagian besar pendonor datang sekali; pendonor rutin minoritas (laki-laki maks 6x, perempuan 4x per tahun)
            n_kunjungan = rnd.choices([1, 2, 3, 4, 6, 9], [48, 22, 13, 9, 6, 2])[0]
            bobot = lambda t: _musim(t) * (0.85 + 0.06 * (t - mulai).days / 365)         # kegiatan donor tumbuh pelan antartahun
        else:
            n_kunjungan = rnd.choice([1, 1, 2, 3, 4, 6, 8])                                   # pendonor berulang
            bobot = _musim
        # Sampel berbobot musim tanpa pengembalian (kunci u^(1/w)).
        pilihan = sorted(jadwal, key=lambda x: rnd.random() ** (1 / bobot(x['tanggal'])), reverse=True)[:n_kunjungan]
        for j in sorted(pilihan, key=lambda x: x['tanggal']):
            if p['id_pendonor'] in ditolak_permanen:                                       # S1: penolakan permanen
                break
            if _usia(p['tanggal_lahir'], j['tanggal']) < 17 or terisi[j['id_jadwal']] >= j['kapasitas']:
                continue
            last = berhasil_terakhir.get(p['id_pendonor'])
            if last and j['tanggal'] < _tambah_bulan(last, 2):                             # jarak 2 bulan kalender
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
            k = dict(id_kuesioner=kid, id_pemesanan=pid, waktu_pengisian=wisi.replace(microsecond=0), waktu_persetujuan=wisi.replace(microsecond=0),
                     status_tinjauan='TIDAK_PERLU',
                     id_petugas_peninjau=None, waktu_tinjauan=None, alasan_tinjauan=None, pola_jawaban='AMAN', butir_pemicu=None)
            if status == 'DIHENTIKAN_PRASELEKSI' or rnd.random() < 0.08:
                k.update(pola_jawaban='MEMICU', butir_pemicu=rnd.randint(2, 41), id_petugas_peninjau=rnd.choice(peninjau),
                         waktu_tinjauan=(wisi + (mulai_dt - wisi) * rnd.uniform(0.1, 0.9)).replace(microsecond=0))
                if status == 'DIHENTIKAN_PRASELEKSI':
                    st_ = rnd.choices(['DITUNDA', 'DITOLAK'], [0.7, 0.3])[0]
                    k.update(status_tinjauan=st_, alasan_tinjauan='Jawaban kuesioner perlu ditunda sampai kondisi pulih.' if st_ == 'DITUNDA'
                             else 'Jawaban kuesioner menunjukkan risiko tinggi; tidak dapat donor pada jadwal ini.')
                else:
                    k.update(status_tinjauan='DILANJUTKAN', alasan_tinjauan='Jawaban sudah diklarifikasi; pendonor dapat lanjut.')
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
            if realistis:
                pt = TUNDA_JK[p['jenis_kelamin']][0]
                kep = rnd.choices(['LAYAK', 'DITUNDA', 'DITOLAK'], [0.99 - pt, pt, 0.01])[0]
            else:
                kep = rnd.choices(['LAYAK', 'DITUNDA', 'DITOLAK'], [0.86, 0.13, 0.01])[0]
            ws = checkin + dt.timedelta(minutes=rnd.randint(10, 40))
            vital = _vital_layak(rnd, 45)
            alasan = None
            if kep == 'DITUNDA':                                       # satu kriteria objektif di luar batas; Hb rendah paling sering
                ph = TUNDA_JK[p['jenis_kelamin']][1] if realistis else 0.6
                if realistis:   # kriteria objektif lain di seleksi: suhu 36,5-37,5 dan nadi 50-100 (PetugasSeleksiController)
                    cacat = rnd.choices(['kadar_hb', 'tekanan_sistolik', 'berat_badan', 'suhu_tubuh', 'denyut_nadi'],
                                        [ph, (1 - ph) * 0.45, (1 - ph) * 0.25, (1 - ph) * 0.18, (1 - ph) * 0.12])[0]
                else:
                    cacat = rnd.choices(['kadar_hb', 'tekanan_sistolik', 'berat_badan'], [ph, (1 - ph) * 0.625, (1 - ph) * 0.375])[0]
                vital[cacat] = {'kadar_hb': round(rnd.uniform(10.5, 12.4), 1), 'tekanan_sistolik': rnd.randint(161, 175),
                                'berat_badan': round(rnd.uniform(38, 44.9), 2), 'suhu_tubuh': round(rnd.uniform(37.6, 38.4), 1),
                                'denyut_nadi': rnd.randint(101, 115)}[cacat]
                alasan = ALASAN_DITUNDA[cacat].format(v=_angka(vital[cacat]))
            elif kep == 'DITOLAK':                                     # penolakan permanen dari riwayat penyakit
                alasan = rnd.choice(ALASAN_DITOLAK)
                ditolak_permanen.add(p['id_pendonor'])
            sel.append(dict(id_seleksi=sid, id_pemesanan=pid, id_petugas=rnd.randint(1, N_PETUGAS), waktu_seleksi=ws, **vital,
                            hasil_pemeriksaan_kesehatan=None, keputusan_seleksi=kep, alasan_keputusan=alasan))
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
                            alasan_gagal=None if ok else rnd.choice(['Aliran darah berhenti sebelum volume tercapai',
                                                                     'Pendonor pusing saat pengambilan', 'Vena sulit ditusuk'])))
            if not ok:
                continue
            berhasil_terakhir[p['id_pendonor']] = j['tanggal']
            # V2: satu kantong = WB saja, atau diolah menjadi PRC (+ TC/FFP), masing-masing satu unit.
            olah = [KOMP[0]] if rnd.random() < 0.2 else [KOMP[1]] + [c for c in KOMP[2:] if rnd.random() < 0.6]
            for kid_, kode_k, _, simpan in olah:
                uid += 1
                buat = wp.date(); kdl = buat + dt.timedelta(simpan)
                st, wl, wd, pel, cat = 'MENUNGGU_PELULUSAN', None, None, None, None
                if buat + dt.timedelta(2) <= akhir:
                    wl = dt.datetime.combine(buat + dt.timedelta(rnd.randint(0, 2)), dt.time(rnd.randint(8, 16), 0))
                    if wl <= wp: wl = wp + dt.timedelta(minutes=rnd.randint(30, 240))
                    pel = rnd.randint(1, N_PETUGAS)
                    st = 'DITOLAK' if rnd.random() < 0.04 else 'TERSEDIA'
                    if st == 'DITOLAK': cat = rnd.choice(['Kantong bocor', 'Volume tidak memenuhi syarat', 'Hasil uji saring IMLTD reaktif'])
                    if st == 'TERSEDIA' and wl.date() <= kdl and rnd.random() < (0.8 if kode_k == 'TC' else 0.93):
                        dd = wl.date() + dt.timedelta(rnd.randint(0, max(0, min((kdl - wl.date()).days, 30))))
                        cand = max(dt.datetime.combine(dd, dt.time(rnd.randint(8, 20), 0)), wl + dt.timedelta(minutes=rnd.randint(5, 120)))
                        if cand.date() <= kdl and cand.date() <= akhir:
                            wd, st = cand, 'DIDISTRIBUSIKAN'
                unit.append(dict(id_unit=uid, nomor_unit=f'SIN-{uid:07d}', id_penyumbangan=yid, id_jenis_komponen=kid_,
                                 id_golongan_darah=p['id_golongan_darah'], id_petugas_pencatat=rnd.randint(1, N_PETUGAS),
                                 id_petugas_pelulus=pel, tanggal_pembuatan=buat, tanggal_kedaluwarsa=kdl, waktu_pelulusan=wl,
                                 status_unit=st, catatan_pelulusan=cat, waktu_distribusi=wd))

    # Permenkes 91/2015 hlm. 191-192 metode 2: stok minimal = rerata pemakaian harian per golongan ABO+Rh x N_HARI_STOK,
    # pemakaian = unit didistribusikan. Pasangan tanpa riwayat distribusi tidak diberi ambang (tidak dapat dihitung).
    hari = (akhir - mulai).days + 1
    pakai = defaultdict(int)
    for u in unit:
        if u['waktu_distribusi']:
            pakai[(u['id_jenis_komponen'], u['id_golongan_darah'])] += 1
    ambang = []
    for k, _, _, _ in KOMP:
        for g, _, _ in GOL:
            if pakai[(k, g)] or realistis:   # mode realistis: admin menetapkan batas untuk semua pasangan (minimal 1 unit)
                ambang.append(dict(id_ambang=len(ambang) + 1, id_jenis_komponen=k, id_golongan_darah=g,
                                   jumlah_minimum=max(1, -(-pakai[(k, g)] * N_HARI_STOK // hari))))   # pembulatan ke atas

    data = dict(golongan_darah=[dict(id_golongan_darah=g, abo=a, rhesus=r) for g, a, r in GOL],
                jenis_komponen_darah=[dict(id_jenis_komponen=k, kode_komponen=c, nama_komponen=n) for k, c, n, _ in KOMP],
                akun=akun, petugas=petugas, pendonor=pendonor, jadwal_pelayanan=jadwal, pemesanan_donor=pem,
                kuesioner_pradonasi=kue, seleksi_donor=sel, penyumbangan=pen, unit_komponen_darah=unit, ambang_persediaan=ambang)
    if fixture_tepi:   # ditambahkan SESUDAH dataset utama dengan RNG terpisah -> baris dataset utama tidak berubah
        tambah_fixture_tepi(data, random.Random(seed * 1000 + 17), akhir, acuan, domisili, kel, label)
    beri_nama(data, random.Random(seed * 1000 + 31))   # RNG terpisah: hanya nama dan email yang berubah
    check_invariants(data, domisili_pada, legacy_sebelum)
    # invarian kode domisili: hanya kode dari daftar wilayah yang dipakai (atau NULL legacy)
    sah = set(kel)
    asing = {p['kode_kelurahan'] for p in data['pendonor'] if p['kode_kelurahan'] and p['kode_kelurahan'] not in sah} | \
            {x['kode_kelurahan_saat_pesan'] for x in data['pemesanan_donor'] if x['kode_kelurahan_saat_pesan'] and x['kode_kelurahan_saat_pesan'] not in sah}
    assert not asing, f'kode domisili di luar daftar wilayah: {sorted(asing)[:5]}'
    return data


NAMA_DEPAN = {
    'LAKI_LAKI': ['Agus', 'Bagus', 'Budi', 'Dimas', 'Eko', 'Fajar', 'Galih', 'Hendra', 'Ilham', 'Joko', 'Kurniawan', 'Lukman',
                  'Mochammad', 'Nanda', 'Oki', 'Putra', 'Rizky', 'Satria', 'Taufik', 'Wahyu', 'Yoga', 'Zainal', 'Arif', 'Dedi'],
    'PEREMPUAN': ['Ayu', 'Bella', 'Citra', 'Dewi', 'Endah', 'Fitri', 'Gita', 'Hana', 'Indah', 'Kartika', 'Lestari', 'Maya',
                  'Nadia', 'Putri', 'Ratna', 'Sari', 'Tika', 'Utami', 'Wulan', 'Yuni', 'Anisa', 'Dina', 'Rina', 'Siti']}
NAMA_BELAKANG = ['Santoso', 'Wijaya', 'Pratama', 'Saputra', 'Hidayat', 'Kusuma', 'Nugroho', 'Setiawan', 'Purnomo', 'Wibowo',
                 'Rahmawati', 'Lestari', 'Susanto', 'Hartono', 'Gunawan', 'Firmansyah', 'Ramadhan', 'Permana', 'Utomo',
                 'Handayani', 'Maharani', 'Anggraini', 'Prasetyo', 'Suryadi', 'Halim', 'Kurniasih', 'Wardhani', 'Syahputra']
DEMO_PENDONOR = ('Lintang Mantep', 'pendonor@udd.test')   # akun pendonor untuk demo


def beri_nama(d, rn):
    """Nama orang dan email biasa. Petugas: petugasN@udd.test. Satu pendonor demo: pendonor terbanyak donor berhasil, tidak pernah DITOLAK."""
    akun = {a['id_akun']: a for a in d['akun']}
    for p in d['petugas']:
        p['nama_petugas'] = f"{rn.choice(rn.choice(list(NAMA_DEPAN.values())))} {rn.choice(NAMA_BELAKANG)}"
        akun[p['id_akun']]['email'] = f"petugas{p['id_petugas']}@udd.test"
    dipakai = set()
    for p in d['pendonor']:
        depan, belakang = rn.choice(NAMA_DEPAN[p['jenis_kelamin']]), rn.choice(NAMA_BELAKANG)
        dasar, n = f'{depan}.{belakang}'.lower(), 1
        while (f'{dasar}{n if n > 1 else ""}') in dipakai: n += 1
        dasar += str(n) if n > 1 else ''
        dipakai.add(dasar)
        p['nama_lengkap'], akun[p['id_akun']]['email'] = f'{depan} {belakang}', f'{dasar}@contoh.test'
    pendonor_pem = {x['id_pemesanan']: x['id_pendonor'] for x in d['pemesanan_donor']}
    sel_pem = {s['id_seleksi']: s['id_pemesanan'] for s in d['seleksi_donor']}
    ditolak = {pendonor_pem[s['id_pemesanan']] for s in d['seleksi_donor'] if s['keputusan_seleksi'] == 'DITOLAK'}
    berhasil = defaultdict(int)
    for y in d['penyumbangan']:
        if y['hasil_penyumbangan'] == 'BERHASIL': berhasil[pendonor_pem[sel_pem[y['id_seleksi']]]] += 1
    demo = min((p for p in d['pendonor'] if p['id_pendonor'] not in ditolak), key=lambda p: (-berhasil[p['id_pendonor']], p['id_pendonor']))
    demo['nama_lengkap'], akun[demo['id_akun']]['email'] = DEMO_PENDONOR


def tambah_fixture_tepi(d, rf, akhir, acuan, domisili, kel=KEL, label=LABEL):
    """Kasus tepi KHUSUS TEST: pendonor Rh-negatif, unit MENUNGGU_PELULUSAN, pemesanan TERJADWAL mendatang
    (dengan/ tanpa kode, MENUNGGU_TINJAUAN), tinjauan KEDALUWARSA & DIBATALKAN, serta pemberitahuan."""
    nxt = {t: max((next(iter(r.values())) for r in rows), default=0) for t, rows in d.items()}

    def nid(t):
        nxt[t] += 1
        return nxt[t]
    peninjau = [p['id_petugas'] for p in d['petugas'] if p['boleh_meninjau_kuesioner']]
    pm_ = {x['id_pemesanan']: x for x in d['pemesanan_donor']}
    ditolak = {pm_[s['id_pemesanan']]['id_pendonor'] for s in d['seleksi_donor'] if s['keputusan_seleksi'] == 'DITOLAK'}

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
                                             waktu_persetujuan=wisi, status_tinjauan=status, id_petugas_peninjau=peninjau_, waktu_tinjauan=wt, alasan_tinjauan=alasan,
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
    calon = [p for p in d['pendonor'][:400] if p['kode_kelurahan'] and p['id_pendonor'] not in ditolak
             and (acuan - sukses.get(p['id_pendonor'], dt.date.min)).days > 90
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
            kues(x, wpesan + dt.timedelta(hours=2), 'DIBATALKAN', 'MEMICU', None, wpesan + dt.timedelta(hours=5), 'Pendaftaran dibatalkan oleh pendonor.')
        else:          # tanpa kuesioner (belum diisi)
            pesan(p, j, 'TERJADWAL', wpesan)

    # (3) Tinjauan KEDALUWARSA: tertahan sampai jam pelayanan berakhir, ditutup peninjau
    jk = jadwal(akhir - dt.timedelta(20), 8, 12, 'DITUTUP')
    p = next(p for p in d['pendonor'][:400] if p['kode_kelurahan'] and p not in calon and p['id_pendonor'] not in ditolak
             and (jk['tanggal'] - sukses.get(p['id_pendonor'], dt.date.min)).days > 90 and _usia(p['tanggal_lahir'], jk['tanggal']) >= 17)
    mulai_dt = dt.datetime.combine(jk['tanggal'], jk['jam_mulai'])
    x = pesan(p, jk, 'DIHENTIKAN_PRASELEKSI', mulai_dt - dt.timedelta(days=2))
    kues(x, mulai_dt - dt.timedelta(days=1), 'KEDALUWARSA', 'MEMICU', peninjau[0], dt.datetime.combine(jk['tanggal'], dt.time(13, 0)),
         'Ditutup karena jadwal sudah lewat sebelum ditinjau.')

    # (4) Pemberitahuan
    for n in range(30):
        p = rf.choice([p for p in d['pendonor'][:400] if p['id_pendonor'] not in ditolak])
        dibuat = dt.datetime.combine(acuan - dt.timedelta(days=rf.randint(1, 300)), dt.time(rf.randint(8, 17), rf.randint(0, 59)))
        d.setdefault('pemberitahuan', []).append(dict(id_pemberitahuan=n + 1, id_pendonor=p['id_pendonor'], id_petugas_pengirim=rf.choice([1, 2, 3]),
                                                       isi_pesan='Persediaan darah menipis. Kami mengundang Anda donor pada jadwal terdekat.', waktu_dibuat=dibuat,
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
    # S1: tidak ada pendaftaran sesudah penolakan permanen; jarak donor 2 bulan kalender.
    tolak, sukses = {}, defaultdict(list)
    for s in data['seleksi_donor']:
        if s['keputusan_seleksi'] == 'DITOLAK':
            pid_ = pm[s['id_pemesanan']]['id_pendonor']
            tolak[pid_] = min(tolak.get(pid_, s['waktu_seleksi']), s['waktu_seleksi'])
    for y in data['penyumbangan']:
        if y['hasil_penyumbangan'] == 'BERHASIL':
            sukses[pm[sl[y['id_seleksi']]['id_pemesanan']]['id_pendonor']].append(y['waktu_pengambilan'].date())
    for x in data['pemesanan_donor']:
        assert x['id_pendonor'] not in tolak or x['waktu_pemesanan'] <= tolak[x['id_pendonor']], 'pendaftaran sesudah penolakan permanen'
        tgl = jd[x['id_jadwal']]['tanggal']
        sebelum = [t for t in sukses[x['id_pendonor']] if t < tgl]
        assert not sebelum or tgl >= _tambah_bulan(max(sebelum), 2), 'jarak donor kurang dari 2 bulan'
    # V1 + V2 + V3
    kode_k = {k['id_jenis_komponen']: k['kode_komponen'] for k in data['jenis_komponen_darah']}
    per_kantong = defaultdict(list)
    for u in data['unit_komponen_darah']:
        per_kantong[u['id_penyumbangan']].append(kode_k[u['id_jenis_komponen']])
        assert (u['tanggal_kedaluwarsa'] - u['tanggal_pembuatan']).days <= MASA_SIMPAN_MAKS[kode_k[u['id_jenis_komponen']]], 'masa simpan'
    for kodes in per_kantong.values():
        assert len(set(kodes)) == len(kodes) and ('WB' not in kodes or kodes == ['WB']), 'WB bersama komponen lain / komponen berulang'
    for y in data['penyumbangan']:
        assert y['waktu_pengambilan'] >= pm[sl[y['id_seleksi']]['id_pemesanan']]['waktu_checkin'], 'pengambilan sebelum check-in'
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
    ap.add_argument('--mulai', default='2024-01-01'); ap.add_argument('--akhir', default=AKHIR.isoformat())
    ap.add_argument('--wilayah-resmi', help='CSV kandidat master Kepmendagri; aktifkan mode DEMO')
    a = ap.parse_args()
    kel = kel_w = label = None
    if a.wilayah_resmi:                                # mode DEMO: kode wilayah resmi kandidat, label DATA SINTETIS/DEMO
        kel, kel_w = wilayah_demo(a.wilayah_resmi)
        label = LABEL_DEMO
    data = generate(a.seed, a.pendonor, dt.date.fromisoformat(a.mulai), dt.date.fromisoformat(a.akhir), kel=kel, kel_w=kel_w, label=label,
                    realistis=bool(a.wilayah_resmi))
    write_csv(data, a.out)
    print('OK invarian | ' + ' '.join(f'{t}={len(r)}' for t, r in data.items()))


if __name__ == '__main__':
    main()
