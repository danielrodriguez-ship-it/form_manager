"""Real HTTP authorization checks against isolated synthetic accounts and cases."""
from contextlib import closing
import json
import secrets
import sqlite3
import subprocess
import unittest
import test_api as harness


class IdentityTests(unittest.TestCase):
    setUpClass = classmethod(harness.ApiTests.setUpClass.__func__)
    tearDownClass = classmethod(harness.ApiTests.tearDownClass.__func__)
    expect = harness.ApiTests.expect

    def login(self, email, password):
        client = harness.Client(self.port); client.begin()
        self.expect(client, 'POST', '/auth/login', {'email': email, 'password': password})
        return client

    def account(self, admin, role='OFFERER'):
        email = secrets.token_hex(6) + '@example.test'; password = secrets.token_urlsafe(24)
        result = self.expect(admin, 'POST', '/users', {'name': 'Synthetic User', 'email': email, 'password': password, 'role': role}, 201)
        return int(result['id']), self.login(email, password), email, password

    def test_ownership_roles_and_links(self):
        admin = self.login('officer@example.test', self.password)
        uid, owner, email, _ = self.account(admin)
        other_id, other, _, _ = self.account(admin)
        created = self.expect(owner, 'POST', '/applications', {'applicant_name': 'Own case', 'applicant_email': 'ignored@example.test'}, 201)
        app = created['application']; route = '/applications/' + app['id']
        self.assertIsNone(created['link']); self.assertEqual(app['applicant_email'], email)
        self.assertEqual(self.expect(owner, 'GET', '/applications')['total'], 1)
        self.assertEqual(self.expect(other, 'GET', '/applications')['total'], 0)
        self.assertEqual(sum(self.expect(other, 'GET', '/applications')['counts'].values()), 0)
        for method, suffix, body in [('GET', '', None), ('GET', '/audit', None), ('GET', '/pdf', None), ('POST', '/lock', {}), ('PATCH', '', {'version': 1, 'form_data': {}}), ('POST', '/sign', {})]:
            self.expect(other, method, route + suffix, body, 404)
        self.expect(other, 'GET', '/schema?application_id=' + app['id'], status=404)
        self.expect(owner, 'GET', '/users', status=403)
        self.expect(owner, 'POST', route + '/ready', {'version': 1}, 403)
        self.expect(owner, 'POST', route + '/link', {}, 403)
        self.expect(owner, 'POST', route + '/owner', {'user_id': other_id, 'version': 1}, 403)
        history = self.expect(owner, 'GET', route + '/audit')['items']
        self.assertTrue(history); self.assertTrue(all(x['diff'] == {} and x['actor_id'] == '' for x in history))
        self.expect(owner, 'POST', route + '/lock')
        self.expect(owner, 'PATCH', route, {'version': 1, 'form_data': {'q2': []}})
        # Old links remain supported until an explicit, versioned owner assignment.
        legacy = self.expect(admin, 'POST', '/applications', {'applicant_name': 'Legacy', 'applicant_email': email}, 201)
        legacy_route = '/applications/' + legacy['application']['id']
        self.expect(owner, 'GET', legacy_route, status=404)  # never match by email
        guest = harness.Client(self.port); guest.begin()
        self.expect(guest, 'POST', '/auth/exchange', {'token': legacy['link']['url'].split('/')[-1]})
        self.expect(guest, 'GET', legacy_route)
        assigned = self.expect(admin, 'POST', legacy_route + '/owner', {'user_id': uid, 'version': 1})
        self.assertEqual(assigned['ownership']['user_id'], uid)
        self.expect(guest, 'GET', legacy_route, status=401)
        self.expect(owner, 'GET', legacy_route)
        self.expect(admin, 'POST', legacy_route + '/owner', {'user_id': other_id, 'version': 1}, 409)
        self.expect(admin, 'POST', legacy_route + '/owner', {'user_id': other_id, 'version': 2})
        self.expect(owner, 'GET', legacy_route, status=404)
        self.expect(other, 'GET', legacy_route)
        # No provider account creation through the web API.
        self.expect(admin, 'POST', '/users', {'name': 'Forbidden', 'email': 'provider-api@example.test', 'password': self.password, 'role': 'PROVIDER'}, 422)

    def test_sessions_memberships_and_password(self):
        admin = self.login('officer@example.test', self.password)
        uid, client, email, password = self.account(admin)
        self.expect(admin, 'PATCH', '/users/' + str(uid), {'role': 'OFFERER', 'status': 'SUSPENDED', 'version': 1})
        self.expect(client, 'GET', '/applications', status=401)
        client.begin()
        self.expect(client, 'POST', '/auth/login', {'email': email, 'password': password}, 401)
        self.expect(admin, 'PATCH', '/users/' + str(uid), {'role': 'OFFERER', 'status': 'ACTIVE', 'version': 1}, 409)
        self.expect(admin, 'PATCH', '/users/' + str(uid), {'role': 'OFFERER', 'status': 'ACTIVE', 'version': 2})
        client = self.login(email, password); second = self.login(email, password)
        new = secrets.token_urlsafe(24)
        self.expect(client, 'POST', '/profile/password', {'current_password': 'incorrect', 'password': new}, 403)
        self.expect(client, 'POST', '/profile/password', {'current_password': password, 'password': new})
        self.expect(second, 'GET', '/applications', status=401)
        self.expect(client, 'GET', '/applications', status=401)
        self.login(email, new)
        self.expect(admin, 'PATCH', '/users/1', {'role': 'OFFERER', 'status': 'ACTIVE', 'version': 1}, 409)
        self.expect(admin, 'POST', '/users', {'name': 'Duplicate', 'email': email.upper(), 'password': new, 'role': 'ADMIN'}, 409)

    def test_provider_has_no_implicit_case_access(self):
        email = 'provider@example.test'; password = secrets.token_urlsafe(24)
        subprocess.run(['php', 'app/bin/admin.php'], input=json.dumps({'email': email, 'password': password, 'role': 'PROVIDER'}), text=True, cwd=harness.ROOT, env=self.env, check=True, capture_output=True)
        provider = self.login(email, password)
        self.expect(provider, 'GET', '/users')
        self.expect(provider, 'GET', '/applications', status=403)
        self.expect(provider, 'GET', '/schema', status=403)
        self.expect(provider, 'POST', '/applications', {}, 403)
        self.expect(provider, 'PATCH', '/users/1', {'role': 'OFFERER', 'status': 'ACTIVE', 'version': 1}, 409)
        admin = self.login('officer@example.test', self.password)
        app = self.expect(admin, 'POST', '/applications', {'applicant_name': 'Private', 'applicant_email': 'private@example.test'}, 201)['application']
        self.expect(provider, 'GET', '/applications/' + app['id'], status=403)
        # The new migration and append-only identity audit preserve referential integrity.
        with closing(sqlite3.connect(self.storage / 'applications.sqlite')) as db, db:
            self.assertEqual(db.execute('PRAGMA foreign_key_check').fetchall(), [])
            self.assertGreater(db.execute('SELECT count(*) FROM identity_events').fetchone()[0], 0)
            with self.assertRaises(sqlite3.IntegrityError):
                db.execute('DELETE FROM identity_events')
            with self.assertRaises(sqlite3.IntegrityError):
                db.execute('DELETE FROM case_ownership')
            with self.assertRaises(sqlite3.IntegrityError):
                db.execute("UPDATE memberships SET role='UNKNOWN'")

    # --- Post-audit hardening (docs/AUDITORIA-FASES-0-1-2026-12-10.md) ---

    def ready_case(self, admin, route):
        """Complete a synthetic draft as administrator and enable signature."""
        schema = json.loads((harness.ROOT / 'app/schema/m17.schema.json').read_text(encoding='utf-8'))
        data = {k: harness.sample(v) for k, v in schema['properties'].items() if k != 'q24'}
        data['q1']['applicants'][0]['name'] = 'Synthetic Applicant'; data['q2'] = [data['q2'][0]]
        version = self.expect(admin, 'GET', route)['version']
        self.expect(admin, 'POST', route + '/lock')
        filled = self.expect(admin, 'PATCH', route, {'version': version, 'form_data': data})
        self.assertEqual(filled['completion_pct'], 100, filled['completion'])
        return self.expect(admin, 'POST', route + '/ready', {'version': filled['version']})

    def error(self, client, method, route, body, status):
        result = self.expect(client, method, route, body, status)
        return result['error']

    def test_owner_signs_and_owner_is_frozen_outside_drafts(self):
        admin = self.login('officer@example.test', self.password)
        uid, owner, _, _ = self.account(admin); other_id, _, _, _ = self.account(admin)
        app = self.expect(owner, 'POST', '/applications', {'applicant_name': 'Signer case', 'applicant_email': 'x@example.test'}, 201)['application']
        route = '/applications/' + app['id']
        link = self.expect(admin, 'POST', route + '/link', {})  # deliberate collaboration link
        ready = self.ready_case(admin, route)
        sign = {'version': ready['version'], 'accepted': True, 'signature_png_base64': self.signature}
        # A link holder can view an owned case but never sign in place of the owner account.
        guest = harness.Client(self.port); guest.begin()
        self.expect(guest, 'POST', '/auth/exchange', {'token': link['url'].rsplit('/', 1)[1]})
        self.expect(guest, 'GET', route)
        self.assertIn('owner account', self.error(guest, 'POST', route + '/sign', sign, 403))
        self.expect(admin, 'POST', route + '/sign', sign, 403)
        # Ready cases cannot change signer by transfer: reopen first.
        own = ready['ownership']
        self.assertIn('Only draft', self.error(admin, 'POST', route + '/owner', {'user_id': other_id, 'version': own['version']}, 409))
        signed = self.expect(owner, 'POST', route + '/sign', sign)
        self.assertEqual(signed['status'], 'COMPLETED')
        self.assertIn('Only draft', self.error(admin, 'POST', route + '/owner', {'user_id': other_id, 'version': own['version']}, 409))
        status, pdf = owner.call('GET', route + '/pdf'); self.assertEqual(status, 200); self.assertTrue(pdf.startswith(b'%PDF'))
        with closing(sqlite3.connect(self.storage / 'applications.sqlite')) as db:
            meta = json.loads(db.execute('SELECT signature_meta FROM applications WHERE id=?', (app['id'],)).fetchone()[0])
            self.assertEqual(meta['actor_id'], f'user:{uid}')
            with self.assertRaisesRegex(sqlite3.IntegrityError, 'case_owner_frozen'):
                db.execute('UPDATE case_ownership SET owner_user_id=? WHERE application_id=?', (other_id, app['id']))

    def test_reassignment_is_recorded_in_case_history(self):
        admin = self.login('officer@example.test', self.password)
        uid, owner, _, _ = self.account(admin)
        created = self.expect(admin, 'POST', '/applications', {'applicant_name': 'History case', 'applicant_email': 'h@example.test'}, 201)
        route = '/applications/' + created['application']['id']
        guest = harness.Client(self.port); guest.begin()
        self.expect(guest, 'POST', '/auth/exchange', {'token': created['link']['url'].rsplit('/', 1)[1]})
        self.expect(guest, 'POST', route + '/lock')
        assigned = self.expect(admin, 'POST', route + '/owner', {'user_id': uid, 'version': 1})
        self.assertIsNone(assigned['lock']['actor'])
        history = self.expect(admin, 'GET', route + '/audit')
        revoked = [x for x in history['items'] if x['action'] in ('TOKEN_REVOKED', 'LOCK_RELEASED')]
        self.assertEqual(sorted(x['action'] for x in revoked), ['LOCK_RELEASED', 'TOKEN_REVOKED'])
        self.assertTrue(all(x['diff'] == {'reason': 'OWNER_ASSIGNED'} for x in revoked))
        self.assertEqual([x['owner_user_id'] for x in history['ownership']], [uid])
        reduced = self.expect(owner, 'GET', route + '/audit')
        self.assertNotIn('ownership', reduced)
        self.assertTrue(all(x['actor_id'] == '' and x['diff'] == {} for x in reduced['items']))

    def test_role_changes_need_open_cases_reassigned_and_end_sessions(self):
        admin = self.login('officer@example.test', self.password)
        uid, owner, _, _ = self.account(admin)
        self.expect(owner, 'POST', '/applications', {'applicant_name': 'Open case', 'applicant_email': 'o@example.test'}, 201)
        users = {u['id']: u for u in self.expect(admin, 'GET', '/users')['items']}
        message = self.error(admin, 'PATCH', f'/users/{uid}', {'role': 'ADMIN', 'status': 'ACTIVE', 'version': users[uid]['version']}, 409)
        self.assertIn('Reassign', message)
        # Suspension remains possible so access can be cut immediately.
        self.expect(admin, 'PATCH', f'/users/{uid}', {'role': 'OFFERER', 'status': 'SUSPENDED', 'version': users[uid]['version']})
        self.expect(owner, 'GET', '/applications', status=401)
        # A pure role change (no suspension) also ends existing sessions and scope.
        manager_id, manager, _, _ = self.account(admin, 'ADMIN')
        self.assertGreater(self.expect(manager, 'GET', '/applications')['total'], 0)
        self.expect(admin, 'PATCH', f'/users/{manager_id}', {'role': 'OFFERER', 'status': 'ACTIVE', 'version': 1})
        self.expect(manager, 'GET', '/applications', status=401)

    def test_last_active_administrator_is_protected(self):
        email = 'provider-' + secrets.token_hex(4) + '@example.test'; password = secrets.token_urlsafe(24)
        subprocess.run(['php', 'app/bin/admin.php'], input=json.dumps({'email': email, 'password': password, 'role': 'PROVIDER'}),
                       text=True, cwd=harness.ROOT, env=self.env, check=True, capture_output=True)
        provider = self.login(email, password)
        admins = [u for u in self.expect(provider, 'GET', '/users')['items'] if u['role'] == 'ADMIN' and u['status'] == 'ACTIVE']
        others = [u for u in admins if u['email'] != 'officer@example.test']
        admin = self.login('officer@example.test', self.password)
        for user in others:  # leave the original officer as the only active administrator
            self.expect(admin, 'PATCH', f"/users/{user['id']}", {'role': 'ADMIN', 'status': 'SUSPENDED', 'version': user['version']})
        officer = next(u for u in admins if u['email'] == 'officer@example.test')
        message = self.error(provider, 'PATCH', f"/users/{officer['id']}", {'role': 'ADMIN', 'status': 'SUSPENDED', 'version': officer['version']}, 409)
        self.assertIn('At least one active administrator', message)

    def test_new_credentials_have_no_privilege_by_default(self):
        email = 'implicit-' + secrets.token_hex(4) + '@example.test'; password = secrets.token_urlsafe(24)
        result = subprocess.run(['php', 'app/bin/admin.php'], input=json.dumps({'email': email, 'password': password}),
                                text=True, cwd=harness.ROOT, env=self.env, capture_output=True)
        self.assertNotEqual(result.returncode, 0)  # creation requires an explicit role
        hashed = subprocess.run(['php', '-r', 'require "app/vendor/autoload.php"; echo M17\\Security\\Password::hash($argv[1]);', password],
                                text=True, cwd=harness.ROOT, capture_output=True, check=True).stdout
        with closing(sqlite3.connect(self.storage / 'applications.sqlite')) as db, db:
            db.execute('PRAGMA foreign_keys=ON')
            cursor = db.execute('INSERT INTO admins(email,password_hash) VALUES (?,?)', (email, hashed))
            row = db.execute('SELECT role,status FROM memberships WHERE user_id=?', (cursor.lastrowid,)).fetchone()
        self.assertEqual(row, ('OFFERER', 'SUSPENDED'))
        client = harness.Client(self.port); client.begin()
        self.expect(client, 'POST', '/auth/login', {'email': email, 'password': password}, 401)

    def test_maintenance_flag_blocks_writes_only(self):
        flag = self.storage / 'MAINTENANCE'; flag.write_text('', encoding='ascii')
        try:
            client = harness.Client(self.port); client.begin()
            self.expect(client, 'GET', '/session')
            status, result = client.call('POST', '/auth/login', {'email': 'officer@example.test', 'password': self.password})
            self.assertEqual(status, 503); self.assertEqual(client.headers.get('Retry-After'), '60')
        finally:
            flag.unlink()
        self.login('officer@example.test', self.password)
