"""C2: test otomatis generator sintetis (stdlib unittest; pytest tidak terpasang dan tidak dipasang).
Jalankan: python -I -m unittest -v test_gen_dummy_oltp_v2   (dari folder generator)"""
import copy, datetime as dt, hashlib, os, sys, tempfile, unittest
from collections import Counter

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import gen_dummy_oltp_v2 as g

DATA7 = g.generate(seed=7)


def digest(data):
    with tempfile.TemporaryDirectory() as d:
        g.write_csv(data, d)
        h = hashlib.sha256()
        for n in sorted(os.listdir(d)):
            with open(os.path.join(d, n), 'rb') as f:
                h.update(n.encode()); h.update(f.read())
        return h.hexdigest()


class Determinisme(unittest.TestCase):
    def test_seed_sama_menghasilkan_csv_identik_byte_per_byte(self):
        self.assertEqual(digest(DATA7), digest(g.generate(seed=7)))

    def test_seed_berbeda_menghasilkan_data_berbeda(self):
        d11 = g.generate(seed=11)
        self.assertNotEqual(digest(DATA7), digest(d11))
        self.assertNotEqual(len(DATA7['pemesanan_donor']), 0)


class AmbangPermenkes(unittest.TestCase):
    """Permenkes 91/2015 hlm. 191-192 metode 2: stok minimal = rerata pemakaian harian per golongan ABO+Rh x jumlah hari stok."""
    def test_ambang_sama_dengan_rumus_dan_tanpa_riwayat_tidak_diberi_ambang(self):
        self.assertEqual(3, g.N_HARI_STOK)
        d = g.generate(seed=7, fixture_tepi=False)
        hari = (g.AKHIR - dt.date(2024, 1, 1)).days + 1
        pakai = Counter((u['id_jenis_komponen'], u['id_golongan_darah']) for u in d['unit_komponen_darah'] if u['waktu_distribusi'])
        harapan = {kg: -(-n * g.N_HARI_STOK // hari) for kg, n in pakai.items()}
        aktual = {(a['id_jenis_komponen'], a['id_golongan_darah']): a['jumlah_minimum'] for a in d['ambang_persediaan']}
        self.assertEqual(harapan, aktual)
        self.assertTrue(all(v >= 1 for v in aktual.values()))


class Integritas(unittest.TestCase):
    def test_tidak_ada_orphan_fk(self):
        ids = {t: {next(iter(r.values())) for r in rows} for t, rows in DATA7.items()}
        self.assertTrue(all(r['id_pemesanan'] in ids['pemesanan_donor'] for r in DATA7['seleksi_donor']))
        self.assertTrue(all(r['id_penyumbangan'] in ids['penyumbangan'] for r in DATA7['unit_komponen_darah']))
        self.assertTrue(all(r['id_akun'] in ids['akun'] for r in DATA7['pendonor']))

    def test_nomor_unit_dan_kode_checkin_unik(self):
        nu = [u['nomor_unit'] for u in DATA7['unit_komponen_darah']]
        kc = [p['kode_checkin'] for p in DATA7['pemesanan_donor'] if p['kode_checkin']]
        self.assertEqual(len(nu), len(set(nu)))
        self.assertEqual(len(kc), len(set(kc)))

    def test_kronologi_unit(self):
        for u in DATA7['unit_komponen_darah']:
            if u['waktu_distribusi']:
                self.assertGreaterEqual(u['waktu_distribusi'], u['waktu_pelulusan'])
                self.assertLessEqual(u['waktu_distribusi'].date(), u['tanggal_kedaluwarsa'])

    def test_checkin_dalam_jam_layanan(self):
        jd = {j['id_jadwal']: j for j in DATA7['jadwal_pelayanan']}
        for p in DATA7['pemesanan_donor']:
            if p['waktu_checkin']:
                j = jd[p['id_jadwal']]
                self.assertGreaterEqual(p['waktu_checkin'].time(), j['jam_mulai'])
                self.assertLessEqual(p['waktu_checkin'].time(), j['jam_selesai'])

    def test_status_valid_dan_semua_status_muncul(self):
        self.assertEqual({p['status_pemesanan'] for p in DATA7['pemesanan_donor']},
                         {'TERJADWAL', 'SELESAI', 'DIBATALKAN', 'TIDAK_HADIR', 'DIHENTIKAN_PRASELEKSI'})
        self.assertEqual({u['status_unit'] for u in DATA7['unit_komponen_darah']},
                         {'MENUNGGU_PELULUSAN', 'TERSEDIA', 'DITOLAK', 'DIDISTRIBUSIKAN'})
        self.assertEqual({k['status_tinjauan'] for k in DATA7['kuesioner_pradonasi']},
                         {'TIDAK_PERLU', 'DILANJUTKAN', 'DITUNDA', 'DITOLAK', 'MENUNGGU_TINJAUAN', 'KEDALUWARSA', 'DIBATALKAN'})

    def test_fixture_tepi_tidak_mengubah_dataset_utama(self):
        utama = g.generate(seed=7, fixture_tepi=False)
        for t, rows in utama.items():   # fixture hanya MENAMBAH baris sesudah baris utama
            self.assertEqual(DATA7[t][:len(rows)], rows, t)

    def test_fixture_tepi_menutup_celah_cakupan(self):
        acuan = g.ACUAN
        jd = {j['id_jadwal']: j for j in DATA7['jadwal_pelayanan']}
        rhneg = [p for p in DATA7['pendonor'] if p['id_golongan_darah'] in (2, 4, 6, 8)]
        self.assertGreaterEqual(len(rhneg), 12)
        self.assertGreaterEqual(sum(u['status_unit'] == 'MENUNGGU_PELULUSAN' for u in DATA7['unit_komponen_darah']), 20)
        masa_depan = [p for p in DATA7['pemesanan_donor'] if p['status_pemesanan'] == 'TERJADWAL' and jd[p['id_jadwal']]['tanggal'] > acuan]
        self.assertGreaterEqual(len(masa_depan), 7)
        self.assertGreater(len(DATA7['pemberitahuan']), 0)

    def test_jumlah_baris_per_tabel_positif(self):
        for t, rows in DATA7.items():
            self.assertGreater(len(rows), 0, t)
        self.assertEqual(len(DATA7['golongan_darah']), 8)
        self.assertEqual(len(DATA7['akun']), len(DATA7['pendonor']) + len(DATA7['petugas']))


class ValidatorTidakFalseGreen(unittest.TestCase):
    """Data sengaja dirusak harus ditolak check_invariants (bukti validator benar-benar memeriksa)."""
    def rusak(self, fn):
        d = copy.deepcopy(DATA7); fn(d)
        with self.assertRaises(AssertionError):
            g.check_invariants(d)

    def test_orphan_fk_ditolak(self):
        self.rusak(lambda d: d['seleksi_donor'][0].update(id_pemesanan=10 ** 9))

    def test_nomor_unit_duplikat_ditolak(self):
        self.rusak(lambda d: d['unit_komponen_darah'][1].update(nomor_unit=d['unit_komponen_darah'][0]['nomor_unit']))

    def test_distribusi_sebelum_pelulusan_ditolak(self):
        def f(d):
            u = next(x for x in d['unit_komponen_darah'] if x['status_unit'] == 'DIDISTRIBUSIKAN')
            u['waktu_distribusi'] = u['waktu_pelulusan'] - dt.timedelta(hours=1)
        self.rusak(f)

    def test_checkin_sebelum_jam_mulai_ditolak(self):
        def f(d):
            p = next(x for x in d['pemesanan_donor'] if x['waktu_checkin'])
            p['waktu_checkin'] = p['waktu_checkin'].replace(hour=0, minute=1)
        self.rusak(f)

    def test_volume_450_berat_kurang_55_ditolak(self):
        def f(d):
            y = next(x for x in d['penyumbangan'] if x['volume_ml'] == 450)
            next(s for s in d['seleksi_donor'] if s['id_seleksi'] == y['id_seleksi'])['berat_badan'] = 50
        self.rusak(f)

    def test_menunggu_tinjauan_dengan_kode_ditolak(self):
        def f(d):
            x = next(k for k in d['kuesioner_pradonasi'] if k['status_tinjauan'] == 'MENUNGGU_TINJAUAN')
            next(p for p in d['pemesanan_donor'] if p['id_pemesanan'] == x['id_pemesanan'])['kode_checkin'] = 'UDD-FFFFFFFFFFFF'
        self.rusak(f)

    def test_unit_dari_penyumbangan_gagal_ditolak(self):
        def f(d):
            gagal = next(x for x in d['penyumbangan'] if x['hasil_penyumbangan'] == 'GAGAL')
            d['unit_komponen_darah'][0]['id_penyumbangan'] = gagal['id_penyumbangan']
        self.rusak(f)

    def test_wb_bersama_komponen_lain_ditolak(self):
        def f(d):
            u = next(u for u in d['unit_komponen_darah'] if u['id_jenis_komponen'] == 2)   # PRC
            u2 = dict(u, id_unit=10**7, nomor_unit='SIN-RUSAK', id_jenis_komponen=1)
            d['unit_komponen_darah'].append(u2)
        self.rusak(f)

    def test_pendaftaran_sesudah_penolakan_permanen_ditolak(self):
        def f(d):
            pm = {x['id_pemesanan']: x for x in d['pemesanan_donor']}
            s = next(s for s in d['seleksi_donor'] if s['keputusan_seleksi'] == 'DITOLAK')
            x = pm[s['id_pemesanan']]
            lain = next(y for y in d['pemesanan_donor'] if y['waktu_pemesanan'] > s['waktu_seleksi'] and y['status_pemesanan'] == 'DIBATALKAN')
            lain['id_pendonor'] = x['id_pendonor']
        self.rusak(f)

    def test_jarak_donor_kurang_dari_dua_bulan_ditolak(self):
        def f(d):
            pm = {x['id_pemesanan']: x for x in d['pemesanan_donor']}
            sl = {s['id_seleksi']: s for s in d['seleksi_donor']}
            jd = {j['id_jadwal']: j for j in d['jadwal_pelayanan']}
            for y in d['penyumbangan']:
                if y['hasil_penyumbangan'] != 'BERHASIL':
                    continue
                t0 = y['waktu_pengambilan'].date()
                lain = next((z for z in d['pemesanan_donor'] if z['status_pemesanan'] == 'DIBATALKAN'
                             and t0 < jd[z['id_jadwal']]['tanggal'] < g._tambah_bulan(t0, 2)), None)
                if lain:
                    lain['id_pendonor'] = pm[sl[y['id_seleksi']]['id_pemesanan']]['id_pendonor']
                    return
        self.rusak(f)

    def test_pengambilan_sebelum_check_in_ditolak(self):
        def f(d):
            y = d['penyumbangan'][0]
            y['waktu_pengambilan'] = y['waktu_pengambilan'] - dt.timedelta(days=1)
        self.rusak(f)


class CakupanAnalitik(unittest.TestCase):
    """C4 (ringkas): variasi yang dibutuhkan F1-F4 tersedia di data sintetis."""
    def test_cakupan(self):
        pm, pd_ = DATA7['pemesanan_donor'], DATA7['pendonor']
        self.assertGreaterEqual(len({p['waktu_pemesanan'].year for p in pm}), 3)
        snap = Counter((p['kode_kelurahan_saat_pesan'] or '-')[:2] for p in pm)
        self.assertTrue(snap['T9'] and snap['T8'] and snap['-'])          # dalam, luar wilayah uji, legacy NULL
        self.assertEqual({p['jenis_kelamin'] for p in pd_}, {'LAKI_LAKI', 'PEREMPUAN'})
        self.assertEqual(len({p['id_golongan_darah'] for p in pd_ if p['id_golongan_darah']}), 8)
        self.assertEqual({p['volume_ml'] for p in DATA7['penyumbangan']}, {350, 450, None})
        self.assertGreater(sum(1 for c in Counter(p['id_pendonor'] for p in pm).values() if c > 1), 0)
        pindah = [p for p in pd_ if len({x['kode_kelurahan_saat_pesan'] for x in pm if x['id_pendonor'] == p['id_pendonor'] and x['kode_kelurahan_saat_pesan']}) > 1]
        self.assertGreater(len(pindah), 0, 'ada pendonor yang pindah domisili antar pemesanan')


_SINI = os.path.dirname(os.path.abspath(__file__))
# Lokasi di repository (scripts/uas/sintetis -> database/data/wilayah); cadangan: tata letak runtime lama.
MASTER = next((p for p in [os.path.join(_SINI, '..', '..', '..', 'database', 'data', 'wilayah', 'kandidat_wilayah_final.csv'),
                           os.path.join(_SINI, '..', 'wilayah_parser', 'penuh_v5', 'kandidat_wilayah_final.csv')]
               if os.path.exists(p)), 'kandidat_wilayah_final.csv tidak ditemukan')


@unittest.skipUnless(os.path.exists(MASTER), 'CSV master kandidat tidak tersedia')
class ModeDemoWilayahResmi(unittest.TestCase):
    """Mode DEMO: kode wilayah resmi (kandidat Kepmendagri), label DATA SINTETIS/DEMO."""
    @classmethod
    def setUpClass(cls):
        import csv
        with open(MASTER, encoding='utf-8') as f:
            cls.kel_master = {r['kode'] for r in csv.DictReader(f) if r['tingkat'] == 'KELURAHAN_DESA'}
        kel, kel_w = g.wilayah_demo(MASTER)
        cls.d = g.generate(seed=7, kel=kel, kel_w=kel_w, label=g.LABEL_DEMO, realistis=True)   # check_invariants dijalankan di dalam

    def test_semua_kode_domisili_ada_di_master_dan_tanpa_kode_uji(self):
        kode = {p['kode_kelurahan'] for p in self.d['pendonor'] if p['kode_kelurahan']} | \
               {x['kode_kelurahan_saat_pesan'] for x in self.d['pemesanan_donor'] if x['kode_kelurahan_saat_pesan']}
        self.assertTrue(kode <= self.kel_master, kode - self.kel_master)
        self.assertFalse(any(k.startswith(('T8', 'T9')) for k in kode))

    def test_cakupan_surabaya_luar_dan_belum_terpetakan(self):
        snap = Counter('FOKUS' if (x['kode_kelurahan_saat_pesan'] or '').startswith('35.78.') else
                       'NULL' if x['kode_kelurahan_saat_pesan'] is None else 'LUAR' for x in self.d['pemesanan_donor'])
        self.assertGreater(snap['FOKUS'], snap['LUAR'])
        self.assertGreater(snap['LUAR'], 50)
        self.assertEqual(snap['NULL'], 0, 'mode realistis: semua pendaftaran punya alamat')
        self.assertTrue(any(x['kode_kelurahan_saat_pesan'] and x['kode_kelurahan_saat_pesan'].startswith('35.26.') for x in self.d['pemesanan_donor']),
                        'pendonor Bangkalan memakai kode Bangkalan, tidak dipaksa Surabaya')
        # semua pembanding luar kota berada di Jawa Timur (dekat Surabaya), tidak ada lagi kode Jakarta
        luar = {x['kode_kelurahan_saat_pesan'][:5] for x in self.d['pemesanan_donor']
                if x['kode_kelurahan_saat_pesan'] and not x['kode_kelurahan_saat_pesan'].startswith('35.78.')}
        self.assertEqual({'35.15', '35.25', '35.26', '35.73'}, luar)

    def test_sebaran_realistis(self):
        pd_ = {p['id_pendonor']: p for p in self.d['pendonor']}
        sel = {p['id_pemesanan']: p for p in self.d['pemesanan_donor']}
        laki = sum(p['jenis_kelamin'] == 'LAKI_LAKI' for p in pd_.values()) / len(pd_)
        self.assertTrue(0.68 < laki < 0.82, laki)
        umur = [2025 - p['tanggal_lahir'].year for p in pd_.values()]
        self.assertLess(sum(u >= 65 for u in umur) / len(umur), 0.02)
        self.assertGreater(sum(25 <= u <= 44 for u in umur) / len(umur), 0.5)
        kab = Counter(x['kode_kelurahan_saat_pesan'][:5] for x in self.d['pemesanan_donor'] if not x['kode_kelurahan_saat_pesan'].startswith('35.78.'))
        self.assertEqual([k for k, _ in kab.most_common()][:1], ['35.15'])
        self.assertGreater(kab['35.15'], kab['35.25']); self.assertGreater(kab['35.25'], kab['35.26']); self.assertGreater(kab['35.26'], kab['35.73'])
        hb = {'LAKI_LAKI': [0, 0], 'PEREMPUAN': [0, 0]}
        for s_ in self.d['seleksi_donor']:
            jk = pd_[sel[s_['id_pemesanan']]['id_pendonor']]['jenis_kelamin']
            hb[jk][1] += 1
            hb[jk][0] += (s_['keputusan_seleksi'] == 'DITUNDA' and 'Hb' in (s_['alasan_keputusan'] or ''))
        self.assertGreater(hb['PEREMPUAN'][0] / hb['PEREMPUAN'][1], 1.3 * hb['LAKI_LAKI'][0] / hb['LAKI_LAKI'][1])   # perempuan lebih sering tertunda karena Hb

    def test_nama_dan_email_akun_wajar(self):
        self.assertFalse(any(p['nama_lengkap'].startswith('DATA SINTETIS') for p in self.d['pendonor']))
        email = {a['email'] for a in self.d['akun']}
        self.assertIn('pendonor@udd.test', email)
        self.assertTrue({f'petugas{i}@udd.test' for i in range(1, g.N_PETUGAS + 1)} <= email)
        demo = next(p for p in self.d['pendonor'] if p['nama_lengkap'] == 'Lintang Mantep')
        pem = {x['id_pemesanan'] for x in self.d['pemesanan_donor'] if x['id_pendonor'] == demo['id_pendonor']}
        self.assertFalse(any(s['keputusan_seleksi'] == 'DITOLAK' for s in self.d['seleksi_donor'] if s['id_pemesanan'] in pem))

    def test_deterministik(self):
        kel, kel_w = g.wilayah_demo(MASTER)
        self.assertEqual(digest(self.d), digest(g.generate(seed=7, kel=kel, kel_w=kel_w, label=g.LABEL_DEMO, realistis=True)))


if __name__ == '__main__':
    unittest.main()
