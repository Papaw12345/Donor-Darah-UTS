"""Pemindai rahasia v2 (baca-saja, tidak menulis file apa pun). Gagal (exit 1) bila ada temuan; tidak pernah mencetak nilai.

Lapisan:
  1. NILAI: sandi/kunci asli yang dikumpulkan dari folder rahasia runtime dan .env DEVELOPMENT dicari byte-per-byte.
  2. POLA: pola kredensial umum (private key, APP_KEY, *_PASSWORD= berisi, elemen password PDI terisi, atribut password XML terisi,
     jdbcPassword, token GitHub/AWS/Google/Slack, URL dengan user:pass).
  3. PATH: nama file sensitif (.env, *.cnf, kettle.properties, databaseMeta.xml, workbench.properties, kunci, dump).
Keterbatasan: hanya mengenal nilai yang ada di folder rahasia saat ini dan pola di atas; kredensial berformat lain
tetap bisa lolos. Bukan satu-satunya perlindungan: skrip Git juga memakai allowlist manifest dan denylist path.

Pemakaian:
  python -I scan_rahasia.py <folder_atau_zip> [...]
  python -I scan_rahasia.py --akar <folder> --daftar <file_berisi_path_relatif>
"""
import os, re, sys, zipfile

RT = r'C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME'
SEC = os.path.join(RT, 'poc', 'secrets')
LEWATI_DIR = {'vendor', 'node_modules', '.git'}
PLACEHOLDER = re.compile(r'^(|\$\{[^}]*\}|ISI_[A-Za-z0-9_./]*|null|NULL|""|\'\'|<[^>]*>|\*+|secret|password)$')


def kumpulkan_nilai():
    nilai = set()
    for d, _, fs in os.walk(SEC):
        for f in fs:
            t = open(os.path.join(d, f), encoding='utf-8', errors='ignore').read()
            nilai |= set(re.findall(r'(?im)^\s*password\s*=\s*(\S+)', t))
            nilai |= set(re.findall(r'(?m)^DEMO_ETL_PASSWORD=(\S+)', t))
            if f.endswith('passwords.txt'):
                nilai |= set(re.findall(r'(?m)^\S+=(\S{8,})$', t))
                for l in t.splitlines():
                    p = l.split()
                    if len(p) >= 3 and p[0] in ('ADMIN', 'PETUGAS', 'PENDONOR') and len(p[2]) >= 8:
                        nilai.add(p[2])
    env = open(os.path.join(RT, 'udd_g2_dev', '.env'), encoding='utf-8').read()
    for k in ['DB_PASSWORD', 'DW_DB_PASSWORD', 'APP_KEY']:
        m = re.search(rf'(?m)^{k}=(.+)$', env)
        if m and m.group(1).strip().strip('"'):
            v = m.group(1).strip().strip('"'); nilai.add(v)
            if v.startswith('base64:'):
                nilai.add(v[7:])
    return [v.encode() for v in nilai if len(v) >= 8 and not v.startswith('${')]


POLA = [
    ('private_key', re.compile(rb'-----BEGIN [A-Z ]*PRIVATE KEY-----')),
    ('app_key', re.compile(rb'(?m)^[ \t]*APP_KEY[ \t]*=[ \t]*base64:[A-Za-z0-9+/=]{20,}')),
    ('env_password', re.compile(rb'(?m)^[ \t]*[A-Z_]*PASSWORD[ \t]*=[ \t]*([^\s#]+)')),
    ('pdi_password', re.compile(rb'<password>([^<]+)</password>')),
    ('xml_password_attr', re.compile(rb'(?i)\bpassword[ \t]*=[ \t]*"([^"]*)"')),
    ('jdbc_password', re.compile(rb'(?i)jdbcPassword[ \t]*[=:][ \t]*([^\s;"]+)')),
    ('github_token', re.compile(rb'\b(ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{30,}')),
    ('aws_key', re.compile(rb'\bAKIA[0-9A-Z]{16}\b')),
    ('google_key', re.compile(rb'\bAIza[0-9A-Za-z_\-]{35}\b')),
    ('slack_token', re.compile(rb'\bxox[baprs]-[A-Za-z0-9-]{10,}')),
    ('url_userpass', re.compile(rb'(?i)\b(mysql|jdbc:mysql|https?)://[^/\s:@]+:([^@\s/]+)@')),
]
POLA_BERNILAI = {'env_password', 'pdi_password', 'xml_password_attr', 'jdbc_password', 'url_userpass'}
PATH_SENSITIF = re.compile(r'(^|/)\.env($|\.(?!example$))|\.cnf$|(^|/)kettle\.properties$|databaseMeta\.xml$|workbench\.properties$|'
                           r'\.(key|pem|pfx|p12|kdbx)$|(^|/)secrets?/|dump[^/]*\.sql$|(^|/)mysql/data/')


def periksa(nama, data, nilai, temuan):
    rel = nama.replace(os.sep, '/')
    if PATH_SENSITIF.search(rel):
        temuan.append((rel, 0, 'path_sensitif'))
    for i, p in enumerate(nilai):
        if p in data:
            temuan.append((rel, data[:data.index(p)].count(b'\n') + 1, f'nilai_rahasia#{i}'))
    if b'\x00' in data[:8000]:
        return  # biner: hanya lapisan nilai dan path
    for jenis, rx in POLA:
        for m in rx.finditer(data):
            if jenis in POLA_BERNILAI:
                v = m.group(m.lastindex).decode('utf-8', 'replace').strip().strip('"\'')
                if PLACEHOLDER.match(v) or v.startswith(('env(', 'config(', '$', '{{')):
                    continue
            temuan.append((rel, data[:m.start()].count(b'\n') + 1, jenis))


def main(argv):
    nilai = kumpulkan_nilai()
    print(f'nilai rahasia yang dicari: {len(nilai)}; pola umum: {len(POLA)}; aturan path sensitif: 1')
    total = 0
    if argv[:1] == ['--akar']:
        akar, daftar = argv[1], argv[3]
        temuan, n = [], 0
        for rel in open(daftar, encoding='utf-8').read().split('\n'):
            rel = rel.strip()
            if not rel:
                continue
            p = os.path.join(akar, *rel.split('/'))
            n += 1
            if os.path.isfile(p):
                periksa(rel, open(p, 'rb').read(), nilai, temuan)
        targets = [(f'{akar} (daftar {n} path)', temuan)]
    else:
        targets = []
        for target in argv:
            temuan = []
            if target.lower().endswith('.zip'):
                with zipfile.ZipFile(target) as z:
                    for info in z.infolist():
                        if not info.is_dir():
                            periksa(info.filename, z.read(info), nilai, temuan)
            else:
                for d, ds, fs in os.walk(target):
                    ds[:] = [x for x in ds if x not in LEWATI_DIR]
                    for f in fs:
                        p = os.path.join(d, f)
                        if os.path.getsize(p) <= 200 * 1024 * 1024:
                            periksa(os.path.relpath(p, target), open(p, 'rb').read(), nilai, temuan)
            targets.append((target, temuan))
    for target, temuan in targets:
        total += len(temuan)
        print(f'{target}: temuan={len(temuan)}')
        for rel, baris, jenis in temuan[:40]:
            print(f'   TEMUAN {jenis} di {rel}:{baris}')
    return 1 if total else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
