"""Real PHP HTTP integration in a private temporary SQLite workspace."""
import base64
import urllib.parse
from contextlib import closing
import http.client
from http.cookies import SimpleCookie
import json
import io
import os
from pathlib import Path
import secrets
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest
from pypdf import PdfReader

ROOT = Path(__file__).resolve().parents[1]
PREFIX = '/sandbox/m17/api'


class Client:
    def __init__(self, port):
        self.port, self.cookie, self.csrf = port, '', ''
        self.tab = secrets.token_hex(24)
        self.headers = {}

    def call(self, method, route, body=None, csrf=True, extra=None):
        headers = {'Content-Type': 'application/json', 'Cookie': self.cookie, 'X-Edit-Session': self.tab}
        if csrf: headers['X-CSRF-Token'] = self.csrf
        headers.update(extra or {})
        connection = http.client.HTTPConnection('127.0.0.1', self.port, timeout=60)
        # Production form (no .htaccess on the sandbox): api/index.php?r=<route>&<query>
        path, _, query = route.partition('?')
        url = PREFIX + '/index.php?r=' + urllib.parse.quote(path, safe='/') + ('&' + query if query else '')
        connection.request(method, url, json.dumps(body) if body is not None else None, headers)
        response = connection.getresponse()
        raw = response.read()
        self.headers = dict(response.getheaders())
        if response.getheader('Set-Cookie'):
            parsed = SimpleCookie(); parsed.load(response.getheader('Set-Cookie'))
            self.cookie = '; '.join(f'{k}={v.value}' for k,v in parsed.items())
        status = response.status
        connection.close()
        # Secure cookie is explicitly replayed by this loopback-only test transport.
        # Browser Secure enforcement is NOT claimed to have been tested over HTTP.
        result = raw if self.headers.get('Content-Type','').startswith('application/pdf') else json.loads(raw)
        if isinstance(result, dict) and 'csrf_token' in result: self.csrf = result['csrf_token']
        return status, result

    def begin(self): return self.call('GET','/session')


def sample(schema):
    kind = schema['type'] if isinstance(schema['type'],str) else next(x for x in schema['type'] if x!='null')
    if kind=='object': return {k:sample(v) for k,v in schema['properties'].items()}
    if kind=='array': return [sample(schema['items'])]
    if kind=='boolean': return True
    if kind=='number': return 20
    if 'enum' in schema: return next(x for x in schema['enum'] if x is not None)
    if schema.get('format')=='date': return '2000-02-29'
    if schema.get('x-ui')=='month': return '2024-03'
    if schema.get('x-ui')=='money': return '1200.50'
    return 'Test sample'


class ApiTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.TemporaryDirectory(prefix='m17-api-')
        cls.storage = Path(cls.tmp.name)
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0)); cls.port = sock.getsockname()[1]
        cls.env = dict(os.environ, CCA_STORAGE=str(cls.storage), APP_AUTH_KEY=secrets.token_hex(32),
                       APP_URL=f'https://localhost:{cls.port}/sandbox/m17', M17_TEST_SERVER='1')
        subprocess.run(['php','app/bin/migrate.php'],cwd=ROOT,env=cls.env,check=True,capture_output=True)
        cls.password = secrets.token_urlsafe(24)
        subprocess.run(['php','app/bin/admin.php'],input=json.dumps({'email':'officer@example.test','password':cls.password,'role':'ADMIN'}),
                       text=True,cwd=ROOT,env=cls.env,check=True,capture_output=True)
        cls.log = (cls.storage/'server.log').open('w+',encoding='utf-8')
        cls.server = subprocess.Popen(['php','-S',f'127.0.0.1:{cls.port}','tests/router.php'],cwd=ROOT,env=cls.env,
                                      stdout=cls.log,stderr=cls.log,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        for _ in range(100):
            try:
                cls.officer = Client(cls.port)
                if cls.officer.begin()[0]==200: break
            except (OSError,json.JSONDecodeError): pass
            time.sleep(.05)
        else: raise RuntimeError('Local PHP server did not become ready')
        cls.signature = subprocess.run(['php','tests/make_signature.php'],cwd=ROOT,capture_output=True,text=True,check=True).stdout

    @classmethod
    def tearDownClass(cls):
        cls.server.terminate(); cls.server.wait(timeout=10)
        cls.log.flush()
        # Keep sanitized diagnostic log, no raw token URLs or request bodies.
        destination = ROOT/'tmp/api-checks'; destination.mkdir(parents=True,exist_ok=True)
        cls.log.seek(0); (destination/'server.log').write_text(cls.log.read(),encoding='utf-8')
        cls.log.close()
        assert cls.storage.resolve().parent == Path(tempfile.gettempdir()).resolve() and cls.storage.name.startswith('m17-api-')
        cls.tmp.cleanup()

    def expect(self, client, method, route, body=None, status=200, **kwargs):
        actual,result = client.call(method,route,body,**kwargs)
        self.assertEqual(actual,status,(method,route,actual,result if not isinstance(result,bytes) else 'PDF'))
        return result

    def test_zz_structural_answers_persist(self):
        # Runs last (name): it adds an application to the shared database.
        # Regression: "No records to declare" ([]) and "Add record" ([{}]) carry no leaf value
        # but must be saved; otherwise the UI adopts the old server copy and the row vanishes.
        o = Client(self.port); o.begin()
        self.expect(o, 'POST', '/auth/login', {'email': 'officer@example.test', 'password': self.password})
        created = self.expect(o, 'POST', '/applications', {'applicant_name': 'Rows', 'applicant_email': 'rows@example.test'}, 201)
        route = f"/applications/{created['application']['id']}"
        version = self.expect(o, 'POST', route + '/lock')['version']
        for value, missing in (([], False), ([{}], True), ([{}, {}], True), ([], False)):
            saved = self.expect(o, 'PATCH', route, {'version': version, 'form_data': {'q2': value}})
            self.assertEqual(saved['version'], version + 1, value); version = saved['version']
            self.assertEqual(saved['form_data']['q2'], value)
            self.assertEqual('q2' in saved['completion']['missing_questions'], missing, value)
            self.assertEqual(self.expect(o, 'GET', route)['form_data']['q2'], value)
        audit = json.dumps(self.expect(o, 'GET', route + '/audit'))
        self.assertIn('"rows": 2', audit.replace('"rows":2', '"rows": 2'))
        unchanged = self.expect(o, 'PATCH', route, {'version': version, 'form_data': {'q2': []}})
        self.assertEqual(unchanged['version'], version)

    def test_workflow_and_security(self):
        o = self.officer
        self.assertIn('secure',o.headers.get('Set-Cookie','').lower())
        self.assertIn('HttpOnly',o.headers.get('Set-Cookie',''))
        self.assertIn('SameSite=Lax',o.headers.get('Set-Cookie',''))
        self.assertIn('path=/sandbox/m17',o.headers.get('Set-Cookie',''))
        self.expect(o,'GET','/applications',status=401)
        credentials = {'email':'officer@example.test','password':self.password}
        self.expect(o,'POST','/auth/login',credentials,status=403,csrf=False)
        self.expect(o,'POST','/auth/login',credentials,status=403,extra={'Origin':'https://evil.test'})
        self.expect(o,'POST','/auth/login',{'email':credentials['email'],'password':'incorrect'},status=401)
        old_cookie=o.cookie
        self.expect(o,'POST','/auth/login',credentials)
        self.assertNotEqual(o.cookie,old_cookie)
        created=self.expect(o,'POST','/applications',{'applicant_name':'Synthetic Applicant','applicant_email':'applicant@example.test'},201)
        app=created['application']; route='/applications/'+app['id']; raw=created['link']['url'].rsplit("/",1)[1]
        self.assertEqual(app['form_version']['id'], 'm17-v1')
        self.assertEqual(len(app['form_version']['sha256']), 64)
        self.assertEqual(len(raw),64)
        self.assertIn('/sandbox/m17/#/apply/',created['link']['url'])  # fragment: never sent to server logs
        self.assertEqual(self.expect(o,'POST',route+'/link',{})['url'],created['link']['url'])
        other=self.expect(o,'POST','/applications',{'applicant_name':'Other Applicant','applicant_email':'other@example.test'},201)
        listing=self.expect(o,'GET','/applications?q=Synthetic&status=IN_PROGRESS')
        self.assertEqual(listing['total'],1)
        self.assertEqual(listing['items'][0]['id'],app['id'])
        self.assertEqual(listing['counts'],{'IN_PROGRESS':2,'READY_TO_SIGN':0,'COMPLETED':0})
        self.assertEqual(self.expect(o,'GET','/applications?q=%25')['total'],0)
        self.assertEqual(self.expect(o,'GET','/applications?q=_')['total'],0)
        self.assertEqual(self.expect(o,'GET','/applications?status=COMPLETED')['total'],0)
        self.assertEqual(self.expect(o,'GET','/applications?offset=50')['items'],[])
        self.expect(o,'GET','/applications?status=UNKNOWN',status=422)
        a=Client(self.port); a.begin(); self.expect(a,'POST','/auth/exchange',{'token':raw})
        self.expect(a,'GET','/applications',status=403)
        self.expect(a,'GET','/applications/'+other['application']['id'],status=404)
        self.expect(a,'GET','/schema?application_id='+other['application']['id'],status=404)
        self.assertIn('q24', self.expect(a,'GET','/schema?application_id='+app['id'])['properties'])
        self.expect(a,'GET',route+'/audit',status=403)
        self.expect(a,'POST',route+'/link',{},status=403)
        self.expect(a,'PATCH',route,{'version':1,'form_data':{'q8':False}},status=409)
        locked=self.expect(o,'POST',route+'/lock')
        self.assertEqual(locked['lock']['actor'],'OFFICER')  # role only, no officer id
        self.assertTrue(100<=locked['lock']['ttl_seconds']<=120)
        self.assertEqual(self.expect(a,'GET',route)['lock']['actor'],'OFFICER')
        self.expect(a,'POST',route+'/lock',status=409)
        self.expect(o,'POST',route+'/lock',extra={'X-Edit-Session':secrets.token_hex(24)},status=409)
        self.expect(o,'POST',route+'/ready',{'version':1},status=422)
        self.expect(o,'PATCH',route,{'version':1,'form_data':{'q16':'2024-02-30'}},status=422)
        self.expect(o,'PATCH',route,{'version':1,'form_data':{'q24':{}}},status=403)
        saved=self.expect(o,'PATCH',route,{'version':1,'form_data':{'q8':False}})
        self.assertEqual(saved['form_data']['q8'],False)
        self.expect(o,'PATCH',route,{'version':1,'form_data':{'q8':True}},status=409)
        self.expect(a,'DELETE',route+'/lock',status=409)
        self.expect(o,'DELETE',route+'/lock')
        self.expect(a,'POST',route+'/lock')
        with closing(sqlite3.connect(self.storage/'applications.sqlite')) as db, db:
            db.execute("UPDATE applications SET locked_at='2000-01-01T00:00:00.000Z' WHERE id=?",(app['id'],))
        self.expect(o,'POST',route+'/lock')
        self.expect(a,'PATCH',route,{'version':saved['version'],'form_data':{'q8':True}},status=409)
        schema=json.loads((ROOT/'app/schema/m17.schema.json').read_text(encoding='utf-8'))
        data={key:sample(value) for key,value in schema['properties'].items() if key!='q24'}
        data['q1']['applicants'][0]['name']='Synthetic Applicant'
        data['q9']='ANNEX START. '+('Detailed study explanation with accents: Bogotá, educación. '*200)+' ANNEX END.'
        data['q2']=[data['q2'][0]]*5
        filled=self.expect(o,'PATCH',route,{'version':saved['version'],'form_data':data})
        self.assertEqual(filled['completion_pct'],100,filled['completion'])
        ready=self.expect(o,'POST',route+'/ready',{'version':filled['version']})
        self.expect(o,'PATCH',route,{'version':ready['version'],'form_data':{'q8':False}},status=403)
        self.expect(a,'PATCH',route,{'version':ready['version'],'form_data':{'q8':False}},status=403)
        self.expect(a,'POST',route+'/reopen',{'version':ready['version']},status=403)
        reopened=self.expect(o,'POST',route+'/reopen',{'version':ready['version']})
        self.expect(o,'POST',route+'/lock')
        ready=self.expect(o,'POST',route+'/ready',{'version':reopened['version']})
        sign={'version':ready['version'],'accepted':True,'signature_png_base64':self.signature}
        self.expect(o,'POST',route+'/sign',sign,status=403)
        self.expect(a,'POST',route+'/sign',dict(sign,accepted=False),status=422)
        self.expect(a,'POST',route+'/sign',dict(sign,signature_png_base64='not PNG'),status=422)
        # Force a filesystem failure and verify no completed record / orphan PDF.
        (self.storage/'pdf-cache').write_text('force-private-directory-failure',encoding='utf-8')
        self.expect(a,'POST',route+'/sign',sign,status=500)
        self.assertEqual(self.expect(a,'GET',route)['status'],'READY_TO_SIGN')
        self.assertEqual(list((self.storage/'signed').glob('*.pdf')),[])
        (self.storage/'pdf-cache').unlink()
        completed=self.expect(a,'POST',route+'/sign',sign)
        self.assertEqual(completed['status'],'COMPLETED')
        self.assertEqual(completed['form_data'],filled['form_data'])
        self.expect(a,'POST',route+'/sign',sign,status=403)
        self.expect(o,'POST',route+'/reopen',{'version':completed['version']},status=403)
        self.expect(o,'PATCH',route,{'version':completed['version'],'form_data':{'q8':False}},status=403)
        pdf=self.expect(o,'GET',route+'/pdf')
        self.assertTrue(pdf.startswith(b'%PDF-'))
        self.assertIn('attachment',o.headers['Content-Disposition'])
        self.assertEqual(pdf,self.expect(a,'GET',route+'/pdf'))
        reader=PdfReader(io.BytesIO(pdf))
        self.assertGreater(len(reader.pages),15)
        self.assertFalse(reader.get_fields())
        self.assertIn('Ver Anexo - Pregunta #2',reader.pages[2].extract_text())
        self.assertIn('Ver Anexo - Pregunta #9',reader.pages[4].extract_text())
        # Reconstruct the annex prose, removing headers and layout whitespace only.
        annex=[]
        for page in reader.pages[15:]:
            text=page.extract_text()
            if 'Pregunta #9' not in text: continue
            lines=text.splitlines()[2:]
            annex.append('\n'.join(x for x in lines if not x.startswith('Powered by TCPDF')))
        import re
        joined=''.join(annex)
        portion=joined[joined.index('ANNEX START.'):joined.index('ANNEX END.')+len('ANNEX END.')]
        self.assertEqual(re.sub(r'\s+','',portion),re.sub(r'\s+','',data['q9']))
        output=ROOT/'tmp/api-checks'; output.mkdir(parents=True,exist_ok=True)
        (output/'signed-synthetic.pdf').write_bytes(pdf)
        audit=self.expect(o,'GET',route+'/audit')['items']
        self.assertTrue(any(x['action']=='SIGNED' for x in audit))
        self.assertTrue(any('q8' in x['diff'] for x in audit if x['action']=='UPDATED'))
        self.assertNotIn(raw,json.dumps(audit))
        self.assertNotIn(self.signature,json.dumps(audit))
        self.assertNotIn('Synthetic Applicant', json.dumps(audit))
        self.assertNotIn('ANNEX START.', json.dumps(audit))
        with closing(sqlite3.connect(self.storage/'applications.sqlite')) as db:
            events = db.execute('SELECT * FROM security_events').fetchall()
            self.assertIn('LOGIN_SUCCEEDED', str(events))
            self.assertIn('LOGIN_FAILED', str(events))
            self.assertIn('LINK_EXCHANGED', str(events))
            for sensitive in [self.password, raw, 'officer@example.test']:
                self.assertNotIn(sensitive, str(events))
        private_pdf=next((self.storage/'signed').glob('*.pdf'))
        private_pdf.write_bytes(b'tampered')
        self.expect(o,'GET',route+'/pdf',status=409)
        private_pdf.write_bytes(pdf)
        with closing(sqlite3.connect(self.storage/'applications.sqlite')) as db, db:
            db.row_factory=sqlite3.Row
            token=db.execute('SELECT * FROM access_tokens WHERE application_id=?',(app['id'],)).fetchone()
            self.assertNotIn(raw,str(dict(token)))
            self.assertNotEqual(token['token_hash'],raw)
        rotated=self.expect(o,'POST',route+'/link',{'rotate':True})
        self.assertNotEqual(rotated['url'],created['link']['url'])
        self.expect(a,'GET',route,status=401)
        a.begin(); self.expect(a,'POST','/auth/exchange',{'token':raw},status=401)
        newraw=rotated['url'].rsplit("/",1)[1]
        self.expect(a,'POST','/auth/exchange',{'token':newraw})
        with closing(sqlite3.connect(self.storage/'applications.sqlite')) as db, db:
            db.execute("UPDATE access_tokens SET expires_at='2000-01-01T00:00:00.000Z' WHERE application_id=?",(app['id'],))
        self.expect(a,'GET',route,status=401)
        # Exercise every original table row and all six course status positions.
        full={key:sample(value) for key,value in schema['properties'].items() if key!='q24'}
        layout=json.loads((ROOT/'app/schema/m17.layout.json').read_text(encoding='utf-8'))
        for path,count in layout['tableRows'].items():
            target=full
            parts=path.split('.')
            for part in parts[:-1]: target=target[part]
            target[parts[-1]]=[json.loads(json.dumps(target[parts[-1]][0])) for _ in range(count)]
        for i,row in enumerate(full['q1']['applicants']): row['name']=f'Synthetic person {i+1}'
        for i,row in enumerate(full['q2']): row['completion']='Course complete' if i%2==0 else 'Did not complete'
        for i,row in enumerate(full['q10']): row['enrolment_status']=schema['properties']['q10']['items']['properties']['enrolment_status']['enum'][i+1]
        for i,row in enumerate(full['q13']):
            row['immigration_status']=schema['properties']['q13']['items']['properties']['immigration_status']['enum'][i%3+1]
            row['living_together']=i%2==0
        for i,row in enumerate(full['q17']): row['family_unit_member']=i%2==0
        full['q6']={'a':False}; full['q7']={'a':False}; full['q8']=False; full['q20']=False
        full['q18']={k:False for k in full['q18']}; full.pop('q19')
        route2='/applications/'+other['application']['id']
        self.expect(o,'POST',route2+'/lock')
        filled2=self.expect(o,'PATCH',route2,{'version':1,'form_data':full})
        self.assertEqual(filled2['completion_pct'],100)
        ready2=self.expect(o,'POST',route2+'/ready',{'version':filled2['version']})
        b=Client(self.port); b.begin()
        self.expect(b,'POST','/auth/exchange',{'token':other['link']['url'].rsplit("/",1)[1]})
        self.expect(b,'POST',route2+'/sign',dict(sign,version=ready2['version']))
        pdf2=self.expect(b,'GET',route2+'/pdf')
        self.assertEqual(len(PdfReader(io.BytesIO(pdf2)).pages),15)
        (output/'all-rows-synthetic.pdf').write_bytes(pdf2)
        with closing(sqlite3.connect(self.storage/'applications.sqlite')) as db, db:
            db.execute('UPDATE admins SET auth_version=auth_version+1')
        self.expect(o,'GET','/applications',status=401)
        # Brute-force buckets survive new sessions and fail closed.
        attacker=Client(self.port); attacker.begin()
        for _ in range(10):
            self.expect(attacker,'POST','/auth/login',{'email':'missing@example.test','password':'wrong'},status=401)
        self.expect(attacker,'POST','/auth/login',{'email':'missing@example.test','password':'wrong'},status=429)


if __name__=='__main__': unittest.main(verbosity=2)
