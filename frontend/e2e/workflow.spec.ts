import { test, expect, type Page, type BrowserContext } from '@playwright/test';
import { readFileSync, mkdirSync } from 'node:fs';
import { randomBytes } from 'node:crypto';

const base = process.env.M17_BASE_PATH ?? '/sandbox/m17'; // Front-controller API form (the sandbox ignores .htaccess) and hash routes.
const api = (route: string) => { const [path, query] = route.split('?', 2); return `${base}/api/index.php?r=${path}${query ? '&' + query : ''}`; };
const apiRoute = (route: string) => (url: URL) => url.pathname === `${base}/api/index.php` && url.searchParams.get('r') === route; const output = '../tmp/browser-checks';
async function login(page: Page) {
  await page.goto(base + '/#/login'); await page.getByLabel('Email address').fill('browser@example.test');
  await page.getByLabel('Password').fill(process.env.M17_BROWSER_PASSWORD!); await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('heading', { name: 'Applications', exact: true })).toBeVisible();
}
async function client(context: BrowserContext) {
  const session = await (await context.request.get(api('/session'))).json();
  const headers = { 'X-CSRF-Token': session.csrf_token, 'X-Edit-Session': randomBytes(24).toString('hex') };
  return async (method: string, path: string, data?: unknown) => {
    const response = await context.request.fetch(api(path), { method, data, headers });
    expect(response.ok(), `${method} ${path}: ${await response.text()}`).toBeTruthy(); return response.json();
  };
}
function sample(s: any): any {
  const type = Array.isArray(s.type) ? s.type.find((t: string) => t !== 'null') : s.type;
  if (type === 'object') return Object.fromEntries(Object.entries(s.properties).map(([key, value]) => [key, sample(value)]));
  if (type === 'array') return [sample(s.items)]; if (type === 'boolean') return true; if (type === 'number') return 20;
  if (s.enum) return s.enum.find((v: unknown) => v !== null); if (s.format === 'date') return '2000-02-29';
  if (s['x-ui'] === 'month') return '2024-03'; if (s['x-ui'] === 'money') return '1200.50'; return 'Synthetic browser answer';
}
async function noOverflow(page: Page) { expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy(); }

test('Officer y Applicant: crear, autoguardar, bloqueo, revisión, firma y PDF', async ({ page, browser }) => {
  mkdirSync(output, { recursive: true }); const errors: string[] = []; page.on('pageerror', e => errors.push(e.message)); page.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); });
  await page.goto(base + '/#/login'); await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible(); await page.screenshot({ path: output + '/login-desktop.png' }); await login(page);
  await page.getByRole('button', { name: 'New application' }).click();
  await page.getByLabel('Applicant name').fill('Alex Morgan'); await page.getByLabel('Applicant email').fill('alex@example.test');
  await page.getByRole('dialog').getByRole('button', { name: 'Create application', exact: true }).click();
  const url = await page.getByLabel('Private link', { exact: true }).inputValue();
  await page.getByRole('button', { name: 'Close dialog' }).click(); await page.getByRole('link', { name: 'Alex Morgan' }).click();
  await expect(page.locator('#field-q1-applicants-0-name')).toBeEnabled(); const route = page.url(); const id = new URL(route).hash.split('/').at(-1)!;
  await page.locator('#field-q1-art_file_number').fill('ART-12345'); await page.locator('#field-q1-applicants-0-date_of_birth').fill('1995-03-15');
  await expect(page.getByText('All changes saved')).toBeVisible();
  await page.reload(); await expect(page.locator('#field-q1-art_file_number')).toHaveValue('ART-12345');
  const applicant = await browser.newContext({ ignoreHTTPSErrors: true, reducedMotion: 'reduce', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const ap = await applicant.newPage(); ap.on('pageerror', e => errors.push(e.message)); await ap.goto(url);
  await expect(ap.getByText('Read-only mode', { exact: true })).toBeVisible(); await expect(ap.locator('#field-q1-applicants-0-name')).toBeDisabled();
  await noOverflow(ap); await ap.screenshot({ path: output + '/applicant-mobile.png', fullPage: true });
  const tab = await page.context().newPage(); await tab.goto(route); await expect(tab.getByText('Read-only mode', { exact: true })).toBeVisible(); await tab.close();
  await page.getByRole('button', { name: 'Home country' }).click();

  await page.locator('input[name="field-q6-a"]').first().check(); await expect(page.locator('input[name="field-q6-b"]').first()).toBeVisible();
  await page.locator('input[name="field-q6-b"]').first().check(); await page.locator('input[name="field-q6-a"]').last().check(); await expect(page.locator('input[name="field-q6-b"]')).toHaveCount(0);
  await page.getByRole('button', { name: 'No records to declare' }).first().click();
  await expect(page.getByText('All changes saved')).toBeVisible();
  // Regression: structural answers ([] and a blank record) must survive the save round-trip.
  const homeCountry = async () => { await page.reload(); await page.getByRole('navigation', { name: 'Form sections' }).getByRole('button', { name: 'Home country' }).click(); };
  await page.waitForTimeout(2000); await expect(page.getByText('No records declared for this question.').first()).toBeVisible();
  const blankRows = await page.locator('fieldset').count(); await page.getByRole('button', { name: 'Add record' }).last().click();
  await expect(page.locator('fieldset')).toHaveCount(blankRows + 1); await page.waitForTimeout(2000); await expect(page.locator('fieldset')).toHaveCount(blankRows + 1);
  await expect(page.getByText('All changes saved')).toBeVisible(); await homeCountry();
  await expect(page.getByText('No records declared for this question.').first()).toBeVisible(); await expect(page.locator('fieldset')).toHaveCount(blankRows + 1);
  await page.getByRole('link', { name: 'All applications' }).click();
  // Populate the long fixture via the real API; the UI above exercised editing/autosave.
  const call = await client(page.context()); const locked = await call('POST', `/applications/${id}/lock`);
  const schema = JSON.parse(readFileSync('../app/schema/m17.schema.json', 'utf8'));
  const answers = Object.fromEntries(Object.entries(schema.properties).filter(([k]) => k !== 'q24').map(([k, s]) => [k, sample(s)]));
  answers.q1.applicants[0].name = 'Alex Morgan';
  const saved = await call('PATCH', `/applications/${id}`, { version: locked.version, form_data: answers }); expect(saved.completion_pct).toBe(100);
  await call('DELETE', `/applications/${id}/lock`); await page.goto(route); await expect(page.locator('#field-q1-art_file_number')).toBeEnabled();
  await page.screenshot({ path: output + '/editor-desktop.png', fullPage: true });
  await page.getByRole('button', { name: 'Mark ready to sign' }).click(); await page.getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByText('Review complete · Ready to sign')).toBeVisible();
  await page.getByRole('button', { name: 'Reopen application', exact: true }).click(); await page.getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.locator('#field-q1-art_file_number')).toBeEnabled();
  await page.getByRole('button', { name: 'Mark ready to sign' }).click(); await page.getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByText('Review complete · Ready to sign')).toBeVisible();
  await ap.reload(); await ap.getByRole('button', { name: 'View declaration' }).click();
  await expect(ap.getByRole('button', { name: 'Sign and complete', exact: true })).toBeDisabled();
  await ap.getByRole('checkbox').check(); const canvas = ap.locator('canvas'); await canvas.scrollIntoViewIfNeeded(); const box = (await canvas.boundingBox())!;
  const touch = await applicant.newCDPSession(ap);
  await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: box.x + 30, y: box.y + 90 }] });
  for (let i = 1; i < 32; i++) { await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: box.x + 30 + i * 5, y: box.y + 90 + Math.sin(i / 2) * 32 }] }); }
  await touch.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }); await touch.detach();
  await expect(ap.getByRole('button', { name: 'Sign and complete', exact: true })).toBeEnabled();
  await ap.setViewportSize({ width: 430, height: 900 }); await noOverflow(ap);
  await ap.screenshot({ path: output + '/signature-mobile.png', fullPage: true });
  await ap.getByRole('button', { name: 'Sign and complete', exact: true }).click(); await ap.getByRole('button', { name: 'Confirm and sign' }).click();
  await expect(ap.getByText('Application signed and completed')).toBeVisible();
  const downloadEvent = ap.waitForEvent('download'); await ap.getByRole('button', { name: 'Download PDF' }).click();
  const download = await downloadEvent; await download.saveAs(output + '/signed-browser.pdf');
  expect(readFileSync(output + '/signed-browser.pdf').subarray(0, 4).toString()).toBe('%PDF');
  await page.reload(); await page.getByRole('button', { name: 'History', exact: true }).click();
  await expect(page.getByRole('dialog')).toContainText('Application created'); await page.getByRole('button', { name: 'Close dialog' }).click();
  await page.getByRole('link', { name: 'All applications' }).click(); await expect(page.locator('.applications-table')).toContainText('Completed');
  await page.getByLabel('Search applications').fill('no-such-record'); await expect(page.getByText('No records found')).toBeVisible();
  await page.getByLabel('Search applications').fill('Alex'); await expect(page.getByRole('link', { name: 'Alex Morgan' })).toBeVisible();
  await page.screenshot({ path: output + '/dashboard-desktop.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 }); await noOverflow(page); await page.screenshot({ path: output + '/dashboard-mobile.png', fullPage: true });
  expect(await ap.evaluate(() => Object.keys(localStorage).length + Object.keys(sessionStorage).length)).toBe(0);
  const cookies = await applicant.cookies(); expect(cookies.find(c => c.name === 'M17SESSION')).toMatchObject({ secure: true, httpOnly: true, sameSite: 'Lax', path: base });
  expect(errors).toEqual([]); await applicant.close();
});

test('Conserva ediciones durante un guardado y protege cambios ante desconexión', async ({ page }) => {
  await login(page); const call = await client(page.context()); const created = await call('POST', '/applications', { applicant_name: 'Autosave Test', applicant_email: 'autosave@example.test' });
  await page.goto(`${base}/#/applications/${created.application.id}`); const name = page.locator('#field-q1-applicants-0-name'); await expect(name).toBeEnabled();
  let release!: () => void; let started!: () => void;
  const requestStarted = new Promise<void>(resolve => { started = resolve; }); const gate = new Promise<void>(resolve => { release = resolve; });
  await page.route(apiRoute(`/applications/${created.application.id}`), async route => {
    if (route.request().method() !== 'PATCH') return route.continue();
    started(); await gate; await route.continue();
  });
  await name.fill('First edit'); await requestStarted; await name.fill('Latest edit'); release();
  await expect(page.getByText('All changes saved')).toBeVisible(); await expect(name).toHaveValue('Latest edit');
  await page.unrouteAll({ behavior: 'wait' }); await page.reload(); await expect(name).toHaveValue('Latest edit'); await expect(name).toBeEnabled();
  await page.context().setOffline(true); await name.fill('Offline edit'); await expect(page.getByText('Your unsaved changes are still in this tab.', { exact: true })).toBeVisible();
  await expect(name).toHaveValue('Offline edit'); await expect(name).toBeDisabled();
  await page.getByRole('link', { name: 'All applications' }).click(); await expect(page.getByRole('dialog', { name: 'Unsaved changes' })).toBeVisible();
  await page.getByRole('button', { name: 'Keep editing' }).click();
  const downloadEvent = page.waitForEvent('download'); await page.getByRole('button', { name: 'Download unsaved changes' }).click();
  expect((await downloadEvent).suggestedFilename()).toContain('unsaved.json'); await page.context().setOffline(false);
  page.once('dialog', d => d.accept()); await page.getByRole('button', { name: 'Discard and reload', exact: true }).click();
  await expect(name).toHaveValue('Latest edit'); await expect(name).toBeEnabled();
  let concurrent = false;
  await page.route(apiRoute(`/applications/${created.application.id}`), async route => {
    if (route.request().method() !== 'PATCH' || concurrent) return route.continue();
    concurrent = true;
    const original = route.request(); const headers = original.headers();
    const changed = await page.context().request.patch(original.url(), { headers: { 'X-CSRF-Token': headers['x-csrf-token'], 'X-Edit-Session': headers['x-edit-session'] }, data: { version: original.postDataJSON().version, form_data: { q23: 'Concurrent server version' } } });
    expect(changed.ok()).toBeTruthy(); await route.continue();
  });
  await name.fill('Stale version edit');
  await expect(page.getByText('The application changed. Reload before saving.', { exact: true })).toBeVisible();
  await expect(name).toHaveValue('Stale version edit'); await expect(name).toBeDisabled();
  await page.unrouteAll({ behavior: 'wait' }); page.once('dialog', d => d.accept());
  await page.getByRole('button', { name: 'Discard and reload', exact: true }).click(); await expect(name).toHaveValue('Latest edit');
  const server = await call('GET', `/applications/${created.application.id}`); expect(server.form_data.q23).toBe('Concurrent server version');
  await page.getByRole('button', { name: 'Save and exit', exact: true }).click(); await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
});

test('Enterprise states: English errors, selection, CSV, keyboard navigation and field validation', async ({ page }) => {
  await page.goto(base + '/#/login');
  await page.getByLabel('Email address').fill('browser@example.test'); await page.getByLabel('Password').fill('incorrect-password');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByRole('alert')).toHaveText('The email address or password is incorrect.');
  await page.goto(base + '/#/apply/' + '0'.repeat(64));
  await expect(page.getByRole('alert')).toContainText('This link is invalid or has expired.');
  await login(page); const call = await client(page.context());
  await call('POST', '/applications', { applicant_name: '=QA+1', applicant_email: 'formula@example.test' });
  const created = await call('POST', '/applications', { applicant_name: 'QA Taylor', applicant_email: 'taylor@example.test' });
  await page.getByRole('button', { name: 'Refresh applications' }).click();
  await page.getByLabel('Search applications').fill('QA');
  await expect(page.locator('.applications-table tbody tr')).toHaveCount(2);
  await page.getByRole('checkbox', { name: 'Select all applications on this page' }).check();
  await expect(page.getByRole('region', { name: 'Selected applications' })).toContainText('2 selected on this page');
  await page.getByRole('checkbox', { name: 'Select QA Taylor', exact: true }).uncheck();
  await expect(page.getByRole('checkbox', { name: 'Select all applications on this page' })).toHaveJSProperty('indeterminate', true);
  await page.getByRole('checkbox', { name: 'Select QA Taylor', exact: true }).check();
  const downloadEvent = page.waitForEvent('download'); await page.getByRole('button', { name: 'Export selected CSV' }).click();
  const download = await downloadEvent; await download.saveAs(output + '/selected.csv');
  const csv = readFileSync(output + '/selected.csv', 'utf8');
  expect(csv).toContain('"Reference","Applicant","Email","Status","Completion (%)","Updated (UTC)"');
  expect(csv).toContain('"\'=QA+1"'); expect(csv).toContain('QA Taylor'); expect(csv.split('\r\n')).toHaveLength(3);
  await page.getByRole('button', { name: 'Clear selection', exact: true }).click();
  await expect(page.getByRole('region', { name: 'Selected applications' })).toHaveCount(0);
  await page.getByLabel('Filter by status').selectOption('READY_TO_SIGN'); await expect(page.getByText('No records found')).toBeVisible();
  await page.getByRole('button', { name: 'Clear filters' }).click();
  await expect(page.getByRole('link', { name: 'QA Taylor' })).toBeVisible();
  await page.getByRole('button', { name: 'Collapse navigation', exact: true }).click();
  await expect(page.locator('.workspace')).toHaveClass(/sidebar-collapsed/); await noOverflow(page);
  await page.getByRole('button', { name: 'Expand navigation', exact: true }).click();
  let release!: () => void; const gate = new Promise<void>(resolve => { release = resolve; });
  await page.route(apiRoute('/applications'), async route => { await gate; await route.continue(); });
  await page.getByRole('button', { name: 'Refresh applications' }).click();
  await expect(page.getByRole('status')).toHaveText('Loading applications…');
  await expect(page.locator('.skeleton-row')).toHaveCount(5);
  await page.screenshot({ path: output + '/dashboard-loading.png', fullPage: true }); release();
  await expect(page.getByRole('link', { name: 'QA Taylor' })).toBeVisible(); await page.unrouteAll({ behavior: 'wait' });
  const palette = await page.evaluate(() => { const style = getComputedStyle(document.documentElement); return [style.getPropertyValue('--accent').trim(), style.getPropertyValue('--navy').trim(), style.getPropertyValue('--border').trim()]; });
  expect(palette).toEqual(['#b84a24', '#202b3a', '#e2e5e5']);
  expect(await page.locator('h1').evaluate(el => getComputedStyle(el).fontSize)).toBe('20px');
  expect(await page.locator('.applications-table th').first().evaluate(el => getComputedStyle(el).position)).toBe('sticky');
  await page.screenshot({ path: output + '/enterprise-dashboard.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 }); await noOverflow(page);
  await page.getByRole('button', { name: 'Open navigation' }).click();
  await expect(page.getByRole('button', { name: 'Close navigation', exact: true }).first()).toBeFocused();
  await page.keyboard.press('Shift+Tab'); await expect(page.getByRole('link', { name: 'Sign out' })).toBeFocused();
  await page.keyboard.press('Escape'); await expect(page.getByRole('button', { name: 'Open navigation' })).toBeFocused();
  expect(await page.getByRole('button', { name: 'Open navigation' }).evaluate(el => getComputedStyle(el).outlineWidth)).toBe('2px');
  await page.screenshot({ path: output + '/enterprise-mobile.png', fullPage: true });
  await page.goto(`${base}/#/applications/${created.application.id}`); await expect(page.locator('#field-q1-applicants-0-name')).toBeEnabled();
  for (const name of ['Applicants', 'Home country', 'Life in Australia', 'Value of study', 'Immigration history', 'Other matters', 'Additional information', 'Declaration and signature']) {
    await page.getByRole('navigation', { name: 'Form sections' }).getByRole('button', { name, exact: false }).click(); await noOverflow(page);
    expect(await page.locator('main').innerText()).not.toMatch(/\b(Solicitante|Oficial|Guardar|Cargando|solicitud|formulario)\b/);
  }
  await page.getByRole('navigation', { name: 'Form sections' }).getByRole('button', { name: 'Other matters' }).click(); await page.getByRole('button', { name: 'Add record' }).click();
  const value = page.locator('#field-q22-0-value'); await value.fill('1,000');
  await expect(value).toHaveAttribute('aria-invalid', 'true');
  await expect(page.locator('#field-q22-0-value-error')).toHaveText('Enter a value in the required format.');
  await page.screenshot({ path: output + '/field-validation-mobile.png', fullPage: true });
  await value.fill('1000.00'); await expect(page.getByText('All changes saved')).toBeVisible();
  await expect(value).not.toHaveAttribute('aria-invalid', 'true');
  await page.getByRole('button', { name: 'Save and exit', exact: true }).click(); await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
});


test('Accounts: create offerer, own applications, assignment, password and suspension', async ({ page, browser }) => {
  const email = `offerer-${randomBytes(5).toString('hex')}@example.test`;
  const password = randomBytes(18).toString('hex'); const changed = randomBytes(18).toString('hex');
  await login(page); await page.getByRole('link', { name: 'Users', exact: true }).click();
  await page.getByRole('button', { name: 'New user' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Full name').fill('Portal Offerer'); await dialog.getByLabel('Email address').fill(email);
  await dialog.getByLabel('Initial password').fill(password); await dialog.getByRole('button', { name: 'Save user' }).click();
  await expect(dialog).toHaveCount(0); await expect(page.getByText(email, { exact: true })).toBeVisible();
  await page.screenshot({ path: output + '/users-desktop.png', fullPage: true });
  const context = await browser.newContext({ ignoreHTTPSErrors: true }); const offerer = await context.newPage();
  await offerer.goto(base + '/#/login'); await offerer.getByLabel('Email address').fill(email); await offerer.getByLabel('Password', { exact: true }).fill(password);
  await offerer.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(offerer.getByRole('heading', { name: 'No applications yet' })).toBeVisible();
  await expect(offerer.getByRole('link', { name: 'Users', exact: true })).toHaveCount(0);
  await offerer.getByRole('button', { name: 'New application' }).click();
  await offerer.getByLabel('Applicant name').fill('My portal case'); await expect(offerer.getByLabel('Applicant email')).toHaveValue(email);
  await offerer.getByRole('dialog').getByRole('button', { name: 'Create application', exact: true }).click();
  await offerer.getByRole('link', { name: 'My portal case', exact: true }).click();
  await expect(offerer.getByRole('button', { name: 'Private link', exact: true })).toHaveCount(0);
  await offerer.getByRole('button', { name: 'History', exact: true }).click(); await expect(offerer.getByRole('dialog')).toContainText('Application created');
  await offerer.getByRole('dialog').getByRole('button', { name: 'Close dialog', exact: true }).click();
  const adminApi = await client(page.context());
  const legacy = await adminApi('POST', '/applications', { applicant_name: 'Assigned portal case', applicant_email: email });
  await page.goto(base + '/#/applications/' + legacy.application.id);
  await page.getByRole('button', { name: 'Assign owner', exact: true }).click();
  await page.getByRole('dialog').getByLabel('Offerer account').selectOption({ label: `Portal Offerer — ${email}` });
  await page.getByRole('dialog').getByRole('button', { name: 'Assign owner', exact: true }).click(); await expect(page.getByRole('dialog')).toHaveCount(0);
  await page.getByRole('link', { name: 'Users', exact: true }).click();
  await offerer.getByRole('link', { name: 'My account', exact: true }).click();
  await offerer.getByLabel('Current password', { exact: true }).fill(password); await offerer.getByLabel('New password', { exact: true }).fill(changed); await offerer.getByLabel('Confirm new password').fill(changed);
  await offerer.getByRole('button', { name: 'Change password', exact: true }).click(); await expect(offerer.getByRole('heading', { name: 'Sign in', exact: true })).toBeVisible();
  await offerer.getByLabel('Email address').fill(email); await offerer.getByLabel('Password', { exact: true }).fill(changed); await offerer.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(offerer.getByRole('link', { name: 'My portal case', exact: true })).toBeVisible();
  await expect(offerer.getByRole('link', { name: 'Assigned portal case', exact: true })).toBeVisible();
  // Password change increments the account revision; refresh the administrator's stale listing.
  await page.reload();
  await page.getByRole('row').filter({ hasText: email }).getByRole('button', { name: 'Manage access' }).click();
  await dialog.getByLabel('Status').selectOption('SUSPENDED'); await dialog.getByRole('button', { name: 'Save user' }).click(); await expect(dialog).toHaveCount(0);
  await offerer.reload(); await expect(offerer.getByRole('heading', { name: 'Sign in', exact: true })).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 }); await noOverflow(page);
  await page.screenshot({ path: output + '/users-mobile.png', fullPage: true });
  await context.close();
});

test('Installation configuration: branding, canonical path and private configuration', async ({ page }) => {
  await page.goto(base + '/#/login');
  const name = process.env.APP_NAME || 'M17 Forms';
  const provider = process.env.APP_PROVIDER || 'Orange Digital';
  await expect(page).toHaveTitle(`${name} · ${provider}`);
  await expect(page.locator('.login-brand strong')).toHaveText(name);
  await expect(page.locator('.brand-symbol')).toHaveText(process.env.APP_BRAND_MARK || 'M');
  const session = await (await page.request.get(api('/session'))).json();
  expect(session.installation.base_path).toBe(base);
  expect(session.installation.timezone).toBe(process.env.APP_TIMEZONE || 'UTC');
  expect(session.installation.capabilities.smtp).toBe(false);
  expect(JSON.stringify(session.installation)).not.toMatch(/APP_AUTH_KEY|CCA_STORAGE|password/i);
  await login(page);
  await expect(page.locator('.sidebar .brand-copy strong')).toHaveText(name);
  const cookies = await page.context().cookies();
  expect(cookies.find(cookie => cookie.name === 'M17SESSION')?.path).toBe(base || '/');
});
