"""Build verified Moodle archives or check production redirects without credentials."""
import hashlib
import http.client
import json
import re
import sys
import tarfile
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / 'moodle/public/local/lightyears'
OUT = ROOT / 'output'
HOST = 'lightyears.tech'
ROUTES = dict(teacher='hub', family='family', learn='student', student='student',
              academy='academy', director='director')


def require(condition, message):
    if not condition:
        raise ValueError(message)


def check_routes():
    config = json.loads((ROOT / 'deploy/portals.compose.yaml').read_text())
    labels = config['services']['portal-routes']['labels']
    php = (PLUGIN / 'portals.php').read_text(encoding='utf8')
    for name, page in ROUTES.items():
        require(f"'{name}' => '{page}'" in php and (PLUGIN / (page+'.php')).is_file(), name)
        router = 'traefik.http.routers.ly-' + name + '.'
        dest = f'https://{HOST}/local/lightyears/{page}.php'
        for field, value in {
            'rule': 'Host(\x60' + name + '.' + HOST + '\x60) && Path(\x60/\x60)',
            'tls': 'true', 'tls.certresolver': 'letsencrypt', 'entrypoints': 'websecure',
            'service': 'noop@internal'
        }.items():
            require(labels[router + field] == value, router + field)
        mid = 'traefik.http.middlewares.' + labels[router + 'middlewares'] + '.redirectregex.'
        for suffix in ['/', '/?returnto=https://example.org']:
            actual = re.sub(labels[mid + 'regex'], labels[mid + 'replacement'],
                            f'https://{name}.{HOST}{suffix}')
            require(actual == dest and labels[mid+'permanent'] == 'false', name)
    print('Six fixed redirect targets match Moodle.')


def build():
    version = re.search(r'\$plugin->version\s*=\s*(\d+)', (PLUGIN/'version.php').read_text())[1]
    files = {}
    for p in sorted(PLUGIN.rglob('*')):
        require(not p.is_symlink(), str(p))
        if p.is_file():
            require(p.suffix in {'.php', '.css', '.mustache', '.xml', '.png', '.json'}, str(p))
            files[p.relative_to(PLUGIN.parent).as_posix()] = p
    OUT.mkdir(exist_ok=True)
    base = OUT / f'lightyears-{version}'
    with zipfile.ZipFile(base.with_suffix('.zip'), 'w', zipfile.ZIP_DEFLATED) as z, \
            tarfile.open(base.with_suffix('.tgz'), 'w:gz') as t:
        for name, path in files.items():
            z.write(path, name)
            info = t.gettarinfo(str(path), arcname=name)
            info.mode = 0o644
            info.uid = info.gid = 0
            info.uname = info.gname = ''
            with path.open('rb') as stream:
                t.addfile(info, stream)
    with zipfile.ZipFile(base.with_suffix('.zip')) as z, tarfile.open(base.with_suffix('.tgz')) as t:
        require(z.namelist() == t.getnames() == list(files), 'archive file list mismatch')
        for name, path in files.items():
            require(z.read(name) == t.extractfile(name).read() == path.read_bytes(), name)
    print(f'Verified {len(files)} files in both archives.')
    for ext in ['.tgz', '.zip']:
        archive = base.with_suffix(ext)
        line = hashlib.sha256(archive.read_bytes()).hexdigest() + '  ' + archive.name
        archive.with_suffix(ext+'.sha256').write_bytes((line+'\n').encode())
        print(line)


def check_live():
    def get(host, path):
        conn = http.client.HTTPSConnection(host, timeout=12)
        try:
            conn.request('GET', path)
            res = conn.getresponse()
            return res.status, res.getheader('Location', '')
        finally:
            conn.close()

    failed = []
    checks = [(f'{key}.{HOST}', '/', {302}, f'https://{HOST}/local/lightyears/{page}.php')
              for key, page in ROUTES.items()]
    checks += [(HOST, '/local/lightyears/'+page+'.php', {302, 303}, f'https://{HOST}/login/index.php')
               for page in sorted({'start', *ROUTES.values()})]
    checks += [(HOST, '/login/index.php', {200}, ''), (HOST, '/', {200}, ''),
               ('library.'+HOST, '/', {200}, ''), ('library.'+HOST, '/library', {200}, '')]
    for host, path, allowed, expected in checks:
        try:
            status, location = get(host, path)
            ok = status in allowed and location == expected
            print('PASS' if ok else 'FAIL', host + path, status)
        except (OSError, http.client.HTTPException) as error:
            ok = False
            print('FAIL', host + path, str(error))
        if not ok:
            failed.append(host + path)
    if failed:
        sys.exit(f'{len(failed)} checks failed. Keep portal aliases disabled.')


if __name__ == '__main__':
    check_routes()
    if sys.argv[1:] == ['--live']:
        check_live()
    elif not sys.argv[1:]:
        build()
    else:
        sys.exit('Usage: portal-release.py [--live]')

