import { defineConfig } from '@playwright/test';
import { randomBytes } from 'node:crypto';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';
process.env.M17_BROWSER_PASSWORD ||= randomBytes(24).toString('base64url');
const candidate = resolve('..', '.venv', process.platform === 'win32' ? 'Scripts/python.exe' : 'bin/python');
const python = process.env.M17_PYTHON || (existsSync(candidate) ? candidate : 'python3');
const baseURL = `https://127.0.0.1:5173${process.env.M17_BASE_PATH ?? '/sandbox/m17'}/`;
export default defineConfig({
  testDir: './e2e', timeout: 120000, expect: { timeout: 12000 }, workers: 1, retries: 0,
  outputDir: '../tmp/browser-checks/results', reporter: [['list']],
  use: { baseURL, ignoreHTTPSErrors: true, reducedMotion: 'reduce', viewport: { width: 1440, height: 1000 }, screenshot: 'only-on-failure', trace: 'off' },
  webServer: { command: `"${python}" ../tests/browser_server.py`, url: baseURL, ignoreHTTPSErrors: true, timeout: 60000, reuseExistingServer: false },
});
