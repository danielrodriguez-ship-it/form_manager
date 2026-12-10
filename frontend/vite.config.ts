import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import basicSsl from '@vitejs/plugin-basic-ssl';
import type { Plugin } from 'vite';

// The sandbox ignores .htaccess, so the built page carries its own CSP. Build only:
// the dev server needs inline scripts/styles for HMR. frame-ancestors/HSTS cannot be set by meta.
const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'";
const cspMeta = (): Plugin => ({
  name: 'm17-csp-meta', apply: 'build',
  transformIndexHtml: () => [{ tag: 'meta', attrs: { 'http-equiv': 'Content-Security-Policy', content: CSP }, injectTo: 'head-prepend' }],
});
const basePath = process.env.M17_BASE_PATH ?? '/sandbox/m17';
if (!/^(\/[A-Za-z0-9_-]+)*$/.test(basePath)) throw new Error('M17_BASE_PATH must be empty or a path without a trailing slash.');

export default defineConfig({
  plugins: [react(), tailwindcss(), basicSsl(), cspMeta()],
  base: `${basePath}/`,
  publicDir: false,
  server: {
    host: '127.0.0.1',
    port: 5173,
    strictPort: true,
    proxy: { [`${basePath}/api`]: { target: process.env.M17_BACKEND_URL || 'http://127.0.0.1:8123' } },
  },
  preview: { host: '127.0.0.1', port: 5173, strictPort: true },
  build: {
    outDir: process.env.M17_BUILD_DIR || '../app/public/',
    // This directory also contains the PHP router and .htaccess. Never erase it.
    emptyOutDir: false,
    assetsDir: 'assets',
    sourcemap: false,
  },
});

