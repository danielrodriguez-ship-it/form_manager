"""Run the platform baseline against private synthetic data; never deploy or send mail."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]


def run(command, cwd=ROOT, env=None):
    print('$ ' + ' '.join(str(p) for p in command), flush=True)
    subprocess.run(command, cwd=cwd, env=env, check=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--alternate-path', action='store_true', help='Also verify branding and a second installation path')
    args = parser.parse_args()
    npm = shutil.which('npm') or sys.exit('npm is required')
    run(['php', 'tests/database.php'])
    run(['php', 'tests/foundations.php'])
    run([sys.executable, '-m', 'unittest', 'discover', '-s', 'tests', '-p', 'test_*.py', '-v'])
    run([npm, 'run', 'build'], ROOT / 'frontend')
    env = dict(os.environ, M17_E2E_PREVIEW='1', M17_PYTHON=sys.executable)
    run([npm, 'run', 'test:e2e'], ROOT / 'frontend', env)
    if args.alternate_path:
        alternate = dict(env, M17_BASE_PATH='/portal/client', M17_BUILD_DIR='../tmp/alternate-build',
                         APP_NAME='Client Forms', APP_PROVIDER='Orange Digital', APP_BRAND_MARK='C',
                         APP_TIMEZONE='America/Bogota', APP_LOCALE='en-US')
        run([npm, 'run', 'build'], ROOT / 'frontend', alternate)
        run([npm, 'run', 'test:e2e'], ROOT / 'frontend', alternate)
    print('All local verification passed. No deployment performed.')


if __name__ == '__main__':
    main()
