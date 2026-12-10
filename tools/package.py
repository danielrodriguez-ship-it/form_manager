"""Build the M17 release ZIP locally (Windows or Linux). Nothing is deployed.

    python tools/package.py              # npm build + PHP/Python tests + ZIP
    python tools/package.py --skip-build --skip-tests

Output: dist/m17-release-<stamp>.zip, .zip.sha256, install.sh, discover.sh
The ZIP root is m17/ = contents of app/ with only the assets the current
index.html references, plus RELEASE.json (SHA-256 of every file).
"""
import argparse, datetime, hashlib, json, os, re, shutil, subprocess, sys, zipfile
from pathlib import Path, PurePosixPath

ROOT = Path(__file__).resolve().parents[1]
APP, DIST = ROOT / 'app', ROOT / 'dist'
FORBIDDEN = re.compile(r'(^|/)(\.env(\..*)?|\.git|node_modules|storage|data)(/|$)|\.(sqlite3?|sqlite-wal|sqlite-shm|db|bak|log|zip|key|pem)$', re.I)
SKIP = {'.gitkeep'}


def run(cmd, cwd):
    print('$', ' '.join(map(str, cmd)))
    subprocess.run(cmd, cwd=cwd, check=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--skip-build', action='store_true')
    parser.add_argument('--skip-tests', action='store_true')
    args = parser.parse_args()

    if not args.skip_tests:
        if args.skip_build: sys.exit('--skip-build requires --skip-tests; full verification rebuilds the frontend')
        run([sys.executable, 'tools/verify.py'], ROOT)
    elif not args.skip_build:
        npm = shutil.which('npm') or sys.exit('npm no encontrado')
        run([npm, 'run', 'build'], ROOT / 'frontend')

    for required in ('vendor/autoload.php', 'composer.lock', 'public/index.html', 'public/.htaccess', 'public/api/index.php',
                     'resources/m17-template.pdf', 'schema/m17.schema.json', 'schema/m17.layout.json'):
        if not (APP / required).is_file(): sys.exit('Falta app/' + required)
    index = (APP / 'public/index.html').read_text(encoding='utf-8')
    base_path = os.environ.get('M17_BASE_PATH', '/sandbox/m17')
    assets = set(re.findall(re.escape(base_path + '/') + r'(assets/[A-Za-z0-9_.-]+)', index))
    if not assets or any(not (APP / 'public' / a).is_file() for a in assets): sys.exit('index.html referencia assets inexistentes')

    files, skipped = {}, []
    for path in sorted(APP.rglob('*')):
        if not path.is_file(): continue
        rel = path.relative_to(APP).as_posix()
        if path.is_symlink(): sys.exit('Symlink no permitido: ' + rel)
        if FORBIDDEN.search(rel): sys.exit('Archivo prohibido en el paquete: app/' + rel)
        if path.name in SKIP: continue
        if rel.startswith('public/assets/') and rel.removeprefix('public/') not in assets:
            skipped.append(rel); continue
        files[rel] = path

    build = datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    revision = subprocess.run(['git', 'rev-parse', 'HEAD'], cwd=ROOT, capture_output=True, text=True) if shutil.which('git') else None
    manifest = {'build': build, 'base_path': base_path, 'git_commit': revision.stdout.strip() if revision and revision.returncode == 0 else None,
                'verification': 'not-run' if args.skip_tests else 'php-python-build-browser',
                'files': {rel: hashlib.sha256(p.read_bytes()).hexdigest() for rel, p in files.items()}}
    manifest['content_sha256'] = hashlib.sha256(json.dumps(manifest['files'], sort_keys=True).encode()).hexdigest()
    DIST.mkdir(exist_ok=True)
    target = DIST / f'm17-release-{build}.zip'
    with zipfile.ZipFile(target, 'x', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for rel, path in files.items():
            assert '..' not in PurePosixPath(rel).parts
            info = zipfile.ZipInfo('m17/' + rel, date_time=(2020, 1, 1, 0, 0, 0))
            info.external_attr = 0o600 << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            z.writestr(info, path.read_bytes())
        z.writestr('m17/RELEASE.json', json.dumps(manifest, indent=1))
    digest = hashlib.sha256(target.read_bytes()).hexdigest()
    (DIST / (target.name + '.sha256')).write_text(f'{digest}  {target.name}\n', encoding='ascii', newline='\n')
    for script in ('install.sh', 'discover.sh', 'snapshot.py'):
        data = (ROOT / 'deploy' / script).read_bytes().replace(b'\r\n', b'\n')
        (DIST / script).write_bytes(data)
    print(f'\nPaquete: {target}\nArchivos: {len(files)} · assets obsoletos excluidos: {len(skipped)}\nSHA-256: {digest}')


if __name__ == '__main__':
    main()
