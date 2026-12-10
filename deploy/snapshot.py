"""Private SQLite + signed PDFs + configuration snapshots. Never overwrite live data.

create --app APP --storage STORAGE --destination NEW_DIRECTORY
verify SNAPSHOT
restore-copy SNAPSHOT NEW_DIRECTORY  (storage/ and config.env for an isolated drill)
"""
import argparse
from contextlib import closing
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import sqlite3
import subprocess


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def regular(root, relative):
    if not re.fullmatch(r'(applications\.sqlite|env|SNAPSHOT\.json|signed/[A-Za-z0-9_-]+\.pdf)', relative):
        raise ValueError('Invalid snapshot entry')
    path = root / relative
    if any(p.is_symlink() for p in [path, *path.parents]) or not path.is_file():
        raise ValueError('Missing file or symbolic link in snapshot')
    if not path.resolve().is_relative_to(root.resolve()):
        raise ValueError('Snapshot path escaped its root')
    return path


def new_private_directory(path):
    parent = path.parent.resolve(strict=True)
    # Refuse any web-public directory, including a resolved ancestor symlink.
    if 'public' in [p.name.lower() for p in [parent, *parent.parents]]:
        raise ValueError('Snapshot/restore destination must be outside public/')
    path = parent / path.name
    path.mkdir(mode=0o700)  # Deliberately fails for existing paths, including symlinks.
    return path


def configuration(path):
    values = {}
    for line in path.read_text(encoding='utf-8').splitlines():
        if '=' in line and not line.lstrip().startswith('#'):
            key, value = line.split('=', 1)
            values[key.strip()] = value.strip().strip('\"\'')
    if len(values.get('APP_AUTH_KEY', '')) < 32 or not values.get('APP_URL') or not values.get('CCA_STORAGE'):
        raise ValueError('Snapshot requires the complete private configuration')
    return values


def inventory(root):
    database = regular(root, 'applications.sqlite')
    with closing(sqlite3.connect(database.as_uri() + '?mode=ro&immutable=1', uri=True)) as db:
        if db.execute('PRAGMA integrity_check').fetchone()[0] != 'ok' or db.execute('PRAGMA foreign_key_check').fetchall():
            raise ValueError('Database integrity failed')
        documents = db.execute("SELECT final_pdf_path, final_pdf_sha256 FROM applications WHERE status = 'COMPLETED'").fetchall()
        count = db.execute('SELECT count(*) FROM applications').fetchone()[0]
        migrations = db.execute('SELECT version, checksum FROM schema_migrations ORDER BY version').fetchall()
    return count, documents, migrations


def verify(root):
    root = root.resolve(strict=True)
    if (root / '.incomplete').exists():
        raise ValueError('Incomplete snapshot')
    if (root / 'SNAPSHOT.json').is_symlink() or (root / 'SHA256SUMS').is_symlink():
        raise ValueError('Invalid manifest')
    manifest = json.loads(regular(root, 'SNAPSHOT.json').read_text(encoding='utf-8'))
    if manifest.get('format') != 1 or not isinstance(manifest.get('files'), dict):
        raise ValueError('Unsupported snapshot format')
    expected = set(manifest['files']) | {'SNAPSHOT.json', 'SHA256SUMS'}
    entries = list(root.rglob('*'))
    if any(p.is_symlink() for p in entries) or {p.relative_to(root).as_posix() for p in entries if p.is_file()} != expected:
        raise ValueError('Unexpected or missing snapshot files')
    for name, sha in manifest['files'].items():
        if digest(regular(root, name)) != sha:
            raise ValueError('Snapshot checksum mismatch')
    checksums = ''.join(f'{digest(regular(root, name))}  {name}\n' for name in sorted(set(manifest['files']) | {'SNAPSHOT.json'}))
    if (root / 'SHA256SUMS').read_text(encoding='ascii') != checksums:
        raise ValueError('Checksum manifest mismatch')
    configuration(regular(root, 'env'))
    count, documents, migrations = inventory(root)
    if count != manifest['cases'] or [list(row) for row in migrations] != manifest['migrations']:
        raise ValueError('Database inventory mismatch')
    if set(manifest['files']) != {'applications.sqlite', 'env'} | {p for p, _ in documents}:
        raise ValueError('Document inventory mismatch')
    for name, sha in documents:
        if digest(regular(root, name)) != sha:
            raise ValueError('Signed document integrity failed')
    return manifest


def create(app, storage, destination):
    app, storage = app.resolve(strict=True), storage.resolve(strict=True)
    config_path = app / '.env'
    if config_path.is_symlink():
        raise ValueError('Configuration cannot be a symbolic link')
    config = configuration(config_path)
    if Path(config['CCA_STORAGE']).resolve(strict=True) != storage:
        raise ValueError('CCA_STORAGE does not match the requested storage')
    resolved_destination = destination.parent.resolve(strict=True) / destination.name
    if resolved_destination.is_relative_to(app) or resolved_destination.is_relative_to(storage):
        raise ValueError('Snapshot must be outside application and live storage')
    dest = new_private_directory(destination)
    (dest / '.incomplete').write_text('Snapshot in progress\n', encoding='ascii')
    # Pin the actual source, independently of inherited operator environment.
    env = dict(os.environ, CCA_STORAGE=str(storage))
    result = subprocess.run(['php', str(app / 'bin/backup.php'), str(dest / 'applications.sqlite')],
                            env=env, capture_output=True, text=True)
    if result.returncode:
        raise ValueError('SQLite snapshot failed; destination is marked incomplete')
    count, documents, migrations = inventory(dest)
    (dest / 'signed').mkdir(mode=0o700)
    for name, sha in documents:
        source = regular(storage, name)
        shutil.copyfile(source, dest / name)
        if digest(dest / name) != sha:
            raise ValueError('Signed document integrity failed')
    shutil.copyfile(config_path, dest / 'env')
    names = sorted({'applications.sqlite', 'env'} | {p for p, _ in documents})
    manifest = {'format': 1, 'created_at': datetime.datetime.now(datetime.timezone.utc).isoformat(),
                'cases': count, 'migrations': migrations, 'files': {n: digest(dest / n) for n in names}}
    (dest / 'SNAPSHOT.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
    # SHA256SUMS is deliberately excluded from its own input.
    (dest / 'SHA256SUMS').write_text(''.join(f'{digest(dest / n)}  {n}\n' for n in sorted(names + ['SNAPSHOT.json'])), encoding='ascii', newline='\n')
    for p in dest.rglob('*'):
        p.chmod(0o700 if p.is_dir() else 0o600)
    (dest / '.incomplete').unlink()
    verify(dest)
    return dest


def restore_copy(source, destination):
    manifest = verify(source)
    if (destination.parent.resolve(strict=True) / destination.name).is_relative_to(source.resolve()):
        raise ValueError('Restore must be outside the snapshot')
    dest = new_private_directory(destination)
    storage = dest / 'storage'
    storage.mkdir(mode=0o700)
    for name in ['signed', 'sessions', 'pdf-cache']:
        (storage / name).mkdir(mode=0o700)
    for name in manifest['files']:
        target = dest / 'config.env' if name == 'env' else storage / name
        shutil.copyfile(regular(source, name), target)
        target.chmod(0o600)
        if digest(target) != manifest['files'][name]:
            raise ValueError('Restored file verification failed')
    inventory(storage)
    return dest


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest='command', required=True)
    c = sub.add_parser('create')
    for key in ('app', 'storage', 'destination'):
        c.add_argument('--' + key, required=True, type=Path)
    v = sub.add_parser('verify'); v.add_argument('snapshot', type=Path)
    r = sub.add_parser('restore-copy'); r.add_argument('snapshot', type=Path); r.add_argument('destination', type=Path)
    args = parser.parse_args()
    try:
        if args.command == 'create':
            create(args.app, args.storage, args.destination)
        elif args.command == 'verify':
            verify(args.snapshot)
        else:
            restore_copy(args.snapshot.resolve(strict=True), args.destination)
        print('OK: ' + args.command)
    except (ValueError, OSError, sqlite3.Error, KeyError, TypeError) as error:
        # Avoid echoing config, SQL rows, tokens or subprocess output.
        parser.exit(1, f'Snapshot operation failed ({type(error).__name__}). No live data was overwritten.\n')


if __name__ == '__main__':
    main()
