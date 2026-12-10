"""Isolated HTTPS browser harness. No credentials/data enter the release tree."""
import json
import os
from pathlib import Path
import secrets
import signal
import socket
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]
for port in (8123, 5173):
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', port))
storage = tempfile.TemporaryDirectory(prefix='m17-browser-')
env = dict(os.environ, CCA_STORAGE=storage.name, APP_AUTH_KEY=secrets.token_hex(32),
           APP_URL='https://127.0.0.1:5173' + os.environ.get('M17_BASE_PATH', '/sandbox/m17'), M17_TEST_SERVER='1')
children = []
flags = getattr(subprocess, 'CREATE_NO_WINDOW', 0)
try:
    subprocess.run(['php', 'app/bin/migrate.php'], cwd=ROOT, env=env, check=True, capture_output=True)
    subprocess.run(['php', 'app/bin/admin.php'], cwd=ROOT, env=env, check=True, capture_output=True,
                   text=True, input=json.dumps({'email': 'browser@example.test', 'password': env['M17_BROWSER_PASSWORD'], 'role': 'ADMIN'}))
    with (Path(storage.name) / 'php.log').open('w') as log:
        children.append(subprocess.Popen(['php', '-S', '127.0.0.1:8123', 'tests/router.php'], cwd=ROOT, env=env,
                                         stdout=log, stderr=log, creationflags=flags))
        # M17_E2E_PREVIEW=1 serves the production build (CSP meta, hashed assets) instead of the dev server.
        mode = ['preview'] if os.environ.get('M17_E2E_PREVIEW') == '1' else []
        children.append(subprocess.Popen(['node', 'node_modules/vite/bin/vite.js', *mode, '--host', '127.0.0.1'],
                                         cwd=ROOT / 'frontend', env=env, creationflags=flags))
        def stop(*_): raise KeyboardInterrupt
        signal.signal(signal.SIGTERM, stop)
        signal.signal(signal.SIGINT, stop)
        while all(child.poll() is None for child in children): time.sleep(.25)
except KeyboardInterrupt:
    pass
finally:
    for child in reversed(children):
        if child.poll() is None: child.terminate()
        child.wait(timeout=10)
    storage.cleanup()
