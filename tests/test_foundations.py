"""Migration preservation, contract tamper rejection and private recovery drills."""
import hashlib
from contextlib import closing
import importlib.util
import json
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('snapshot', ROOT / 'deploy/snapshot.py')
snapshot = importlib.util.module_from_spec(spec); spec.loader.exec_module(snapshot)


class FoundationTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='m17-foundation-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.storage = self.root / 'storage'; self.storage.mkdir()
        self.env = dict(os.environ, CCA_STORAGE=str(self.storage))

    def php(self, *args, success=True):
        result = subprocess.run(['php', *map(str, args)], cwd=ROOT, env=self.env, capture_output=True, text=True)
        if success: self.assertEqual(result.returncode, 0, result.stderr)
        return result

    def populate_legacy(self):
        (self.storage / 'signed').mkdir()
        pdf = b'%PDF-1.4\nSynthetic recovery fixture\n%%EOF'
        (self.storage / 'signed/final.pdf').write_bytes(pdf)
        db = sqlite3.connect(self.storage / 'applications.sqlite')
        db.execute('PRAGMA foreign_keys=ON')
        db.execute('CREATE TABLE schema_migrations(version TEXT PRIMARY KEY, checksum TEXT NOT NULL, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP) STRICT')
        for version in ['001_init.sql', '002_auth.sql']:
            sql = (ROOT / 'app/schema' / version).read_text(encoding='utf-8')
            db.executescript(sql)
            db.execute('INSERT INTO schema_migrations(version,checksum) VALUES (?,?)', (version, hashlib.sha256(sql.encode()).hexdigest()))
        case_id = '11111111-1111-4111-8111-111111111111'
        db.execute('INSERT INTO applications(id,reference_code,form_data,completion_pct) VALUES (?,?,?,100)', (case_id, 'M17-LEGACY', '{"q8":false}'))
        db.execute("UPDATE applications SET status='READY_TO_SIGN'")
        db.execute("UPDATE applications SET status='COMPLETED',signature_meta=?,final_pdf_path='signed/final.pdf',final_pdf_sha256=?", ('{"accepted":true}', hashlib.sha256(pdf).hexdigest()))
        db.execute("INSERT INTO audit_logs(application_id,actor_type,actor_id,action,diff_json) VALUES (?,'APPLICANT','1','SIGNED',?)", (case_id, '{"legacy":"preserve exactly"}'))
        db.commit()
        before = (db.execute('SELECT * FROM applications').fetchall(), db.execute('SELECT * FROM audit_logs').fetchall())
        db.close()
        return before, pdf

    def test_upgrade_preserves_completed_data_and_binds_contract(self):
        before, pdf = self.populate_legacy()
        with closing(sqlite3.connect(self.storage / 'applications.sqlite')) as db, db:
            db.execute("INSERT INTO admins(email,password_hash) VALUES ('legacy@example.test','synthetic-legacy-hash-for-preservation')")
        self.php('app/bin/migrate.php'); self.php('app/bin/migrate.php')
        with closing(sqlite3.connect(self.storage / 'applications.sqlite')) as db, db:
            after = (db.execute('SELECT * FROM applications').fetchall(), db.execute('SELECT * FROM audit_logs').fetchall())
            self.assertEqual(before, after)
            self.assertEqual(db.execute('SELECT role,status FROM memberships').fetchall(), [('ADMIN','ACTIVE')])
            self.assertEqual(db.execute('SELECT owner_user_id FROM case_ownership').fetchall(), [(None,)])
            self.assertEqual(db.execute('SELECT password_hash FROM admins').fetchone()[0], 'synthetic-legacy-hash-for-preservation')
            self.assertEqual(db.execute('SELECT form_version_id FROM application_forms').fetchone()[0], 'm17-v1')
            manifest = (ROOT / 'app/forms/m17/v1/manifest.json').read_bytes().replace(b'\r\n', b'\n')
            self.assertEqual(db.execute('SELECT contract_sha256 FROM form_versions').fetchone()[0], hashlib.sha256(manifest).hexdigest())
            for sql in ["UPDATE form_versions SET version=2", "DELETE FROM form_versions", "DELETE FROM application_forms", "UPDATE application_forms SET form_version_id='other'"]:
                with self.assertRaises(sqlite3.IntegrityError): db.execute(sql)
            db.execute("INSERT INTO security_events(event,actor_type) VALUES ('LOGIN_FAILED','SYSTEM')")
            for sql in ["UPDATE security_events SET event='LOGOUT'", 'DELETE FROM security_events']:
                with self.assertRaises(sqlite3.IntegrityError): db.execute(sql)
        self.assertEqual((self.storage / 'signed/final.pdf').read_bytes(), pdf)

    def snapshot_fixture(self):
        before, pdf = self.populate_legacy()
        self.php('app/bin/migrate.php')
        app = self.root / 'app'; (app / 'bin').mkdir(parents=True); (app / 'vendor').mkdir(); (app / 'public').mkdir()
        shutil.copyfile(ROOT / 'app/bin/backup.php', app / 'bin/backup.php')
        autoload = str(ROOT / 'app/vendor/autoload.php').replace('\\', '\\\\').replace("'", "\\'")
        (app / 'vendor/autoload.php').write_text("<?php require '" + autoload + "';", encoding='utf-8')
        key = 'a' * 64
        (app / '.env').write_text(f'APP_URL=https://example.test/portal/client\nCCA_STORAGE={self.storage}\nAPP_AUTH_KEY={key}\nAPP_NAME=Client Forms\n', encoding='utf-8')
        return app, before, pdf

    def test_snapshot_restore_checks_every_file_without_self_checksum(self):
        app, before, pdf = self.snapshot_fixture()
        dest = snapshot.create(app, self.storage, self.root / 'backup')
        manifest = snapshot.verify(dest)
        self.assertEqual(manifest['cases'], 1)
        self.assertNotIn('  SHA256SUMS', (dest / 'SHA256SUMS').read_text())
        restored = snapshot.restore_copy(dest, self.root / 'restored')
        self.assertEqual((restored / 'storage/signed/final.pdf').read_bytes(), pdf)
        self.assertEqual((restored / 'config.env').read_bytes(), (app / '.env').read_bytes())
        with closing(sqlite3.connect(restored / 'storage/applications.sqlite')) as db:
            self.assertEqual(db.execute('SELECT * FROM applications').fetchall(), before[0])
            self.assertEqual(db.execute('SELECT * FROM audit_logs').fetchall(), before[1])
        with self.assertRaises(FileExistsError): snapshot.restore_copy(dest, restored)
        self.assertEqual((self.storage / 'signed/final.pdf').read_bytes(), pdf)

    def test_corrupt_or_extra_files_prevent_restore(self):
        app, _, _ = self.snapshot_fixture()
        dest = snapshot.create(app, self.storage, self.root / 'backup')
        (dest / 'signed/final.pdf').write_bytes(b'tampered')
        with self.assertRaises(ValueError): snapshot.restore_copy(dest, self.root / 'restored')
        self.assertFalse((self.root / 'restored').exists())
        extra = self.root / 'backup2'; snapshot.create(app, self.storage, extra)
        (extra / 'unexpected.txt').write_text('extra')
        with self.assertRaises(ValueError): snapshot.verify(extra)

    def test_snapshot_refuses_public_destination_and_wrong_storage(self):
        app, _, _ = self.snapshot_fixture()
        public = self.root / 'public'; public.mkdir()
        with self.assertRaises(ValueError): snapshot.create(app, self.storage, public / 'backup')
        with self.assertRaises(ValueError): snapshot.create(app, self.storage, self.storage / 'backup')
        other = self.root / 'other'; other.mkdir()
        with self.assertRaises(ValueError): snapshot.create(app, other, self.root / 'bad')

    def test_contract_ignores_legacy_file_and_rejects_changed_published_artifact(self):
        app = self.root / 'app'
        for directory in ['forms', 'src/Form', 'src/Pdf']:
            shutil.copytree(ROOT / 'app' / directory, app / directory)
        (app / 'schema').mkdir()
        (app / 'schema/m17.schema.json').write_text('{"changed":true}')
        runner = app / 'probe.php'
        runner.write_text("<?php require __DIR__ . '/src/Form/Contract.php'; $c = new \\M17\\Form\\Contract(); echo count($c->schema()['properties']);", encoding='utf-8')
        self.assertEqual(self.php(runner).stdout, '24')
        schema = app / 'forms/m17/v1/schema.json'
        schema.write_text('{}')
        self.assertNotEqual(self.php(runner, success=False).returncode, 0)


if __name__ == '__main__':
    unittest.main()
