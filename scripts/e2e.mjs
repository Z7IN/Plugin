#!/usr/bin/env node
import { chromium } from 'playwright-core';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { mkdir, writeFile } from 'node:fs/promises';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const baseURL = process.env.E2E_BASE_URL || 'http://127.0.0.1:9400';
const chromePath = process.env.CHROME_PATH;
const artifacts = path.join(root, 'artifacts');
await mkdir(artifacts, { recursive: true });
process.env.TMP = artifacts;
process.env.TEMP = artifacts;

const browser = await chromium.launch({
  ...(chromePath ? { executablePath: chromePath } : {}),
  headless: true,
  args: ['--disable-gpu', '--disable-background-networking', '--disable-component-update', '--no-first-run'],
});
const context = await browser.newContext({
  viewport: { width: 1280, height: 900 },
  acceptDownloads: true,
  downloadsPath: path.join(artifacts, 'downloads'),
});
const page = await context.newPage();
const errors = [];
page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));

let checks = 0;
function check(condition, label) {
  checks++;
  if (!condition) throw new Error(`E2E assertion failed: ${label}`);
  console.log(`PASS: ${label}`);
}

async function loginAs(context, username, password) {
  const loginPage = await context.newPage();
  await loginPage.goto(`${baseURL}/wp-login.php`, { waitUntil: 'domcontentloaded' });
  await loginPage.fill('#user_login', username);
  await loginPage.fill('#user_pass', password);
  await Promise.all([
    loginPage.waitForLoadState('domcontentloaded'),
    loginPage.click('#wp-submit'),
  ]);
  const identity = await (await context.request.get(`${baseURL}/?vcd_e2e=whoami`)).json();
  check(identity.login === username, `authenticated HTTP session is ${username}`);
  await loginPage.close();
  return identity;
}

function assertLoginRedirect(response, label) {
  const location = response.headers().location || '';
  let target = null;
  try { target = new URL(location, baseURL); } catch { /* invalid location fails below */ }
  check([301, 302].includes(response.status()) && target?.pathname.endsWith('/wp-login.php') && target.searchParams.has('redirect_to'), label);
}

try {
  let fixture;
  for (let attempt = 1; attempt <= 12; attempt++) {
    try {
      const response = await page.request.get(`${baseURL}/?vcd_e2e=fixture`, { timeout: 30000 });
      const contentType = response.headers()['content-type'] || '';
      if (response.ok() && contentType.includes('application/json')) {
        const candidate = await response.json();
        if (Number.isInteger(candidate.vendorId) && candidate.portal) {
          fixture = candidate;
          break;
        }
      }
    } catch {
      // Playground workers can return connection/parsing errors while warming up.
    }
    console.log(`Waiting for WordPress and E2E fixture readiness (${attempt}/12)...`);
    await page.waitForTimeout(5000);
  }
  check(fixture, 'E2E fixture endpoint returns valid JSON');

  const anonymousContext = await browser.newContext();
  const anonymous = await anonymousContext.request.get(`${baseURL}/wp-admin/admin.php?page=vcd-dashboard`, { maxRedirects: 0 });
  assertLoginRedirect(anonymous, 'anonymous admin page redirects to WordPress login');
  await anonymousContext.close();

  const rolePages = ['vcd-dashboard', 'vcd-vendors', 'vcd-exceptions', 'vcd-messages', 'vcd-requirements', 'vcd-data', 'vcd-settings'];
  const subscriberContext = await browser.newContext();
  await loginAs(subscriberContext, fixture.subscriber.username, fixture.subscriber.password);
  for (const slug of rolePages) {
    const response = await subscriberContext.request.get(`${baseURL}/wp-admin/admin.php?page=${slug}`, { maxRedirects: 0 });
    check(response.status() === 403, `subscriber receives 403 for ${slug}`);
  }
  const subscriberIdentity = await (await subscriberContext.request.get(`${baseURL}/?vcd_e2e=whoami`)).json();
  const subscriberAction = await subscriberContext.request.post(`${baseURL}/wp-admin/admin.php`, {
    maxRedirects: 0,
    form: {
      vcd_action: 'save_vendor',
      vcd_nonce: subscriberIdentity.nonces.save_vendor,
      name: 'Must Not Be Saved',
      email: 'must-not-be-saved@example.com',
    },
  });
  check(subscriberAction.status() === 403, 'subscriber write with a valid nonce is denied by capability');
  await subscriberContext.close();

  const managerContext = await browser.newContext();
  const managerIdentity = await loginAs(managerContext, fixture.manager.username, fixture.manager.password);
  for (const slug of rolePages) {
    const response = await managerContext.request.get(`${baseURL}/wp-admin/admin.php?page=${slug}`, { maxRedirects: 0 });
    const expected = slug === 'vcd-settings' ? 403 : 200;
    check(response.status() === expected, `manager ${slug} returns ${expected}`);
  }
  const managerSettings = await managerContext.request.post(`${baseURL}/wp-admin/admin.php`, {
    maxRedirects: 0,
    form: { vcd_action: 'save_settings', vcd_nonce: managerIdentity.nonces.save_settings },
  });
  check(managerSettings.status() === 403, 'manager settings write with a valid nonce is denied');
  const managerCsrf = await managerContext.request.post(`${baseURL}/wp-admin/admin.php`, {
    maxRedirects: 0,
    form: { vcd_action: 'save_vendor', vcd_nonce: 'invalid-nonce' },
  });
  check(managerCsrf.status() === 403, 'invalid admin CSRF nonce is rejected');
  await managerContext.close();

  await loginAs(context, 'admin', 'password');
  await page.goto(`${baseURL}/wp-admin/admin.php?page=vcd-vendors&action=edit&vendor=${fixture.vendorId}`, { waitUntil: 'domcontentloaded' });
  check((await page.content()).includes('E2E Fictitious Vendor'), 'manager opens vendor detail');
  const detailContent = await page.content();
  check(detailContent.includes('Requirements &amp; current versions'), 'manager sees requirements');

  // Send all-open request. Confirmation is checked server-side only for a recent
  // previous message; the first request needs no confirmation.
  const requestForm = page.locator('form').filter({ has: page.locator('input[name="vcd_action"][value="send_request"]') }).filter({ has: page.locator('button:has-text("Request all open items")') }).first();
  const confirmResend = requestForm.locator('input[name="confirm_short_interval"]');
  if (await confirmResend.count()) await confirmResend.check();
  await Promise.all([
    page.waitForURL(/vcd_notice=request_/, { timeout: 30000 }),
    requestForm.locator('button:has-text("Request all open items")').click(),
  ]);
  check(/vcd_notice=request_(sent|deferred)/.test(page.url()), 'manual request action succeeds');

  // Portal is isolated and renders without WordPress admin.
  const portal = await context.newPage();
  await portal.setViewportSize({ width: 390, height: 844 });
  await portal.goto(fixture.portal, { waitUntil: 'domcontentloaded' });
  check((await portal.content()).includes('Your document checklist'), 'vendor portal loads on mobile');
  check(!(await portal.content()).includes('Northgate Events'), 'portal does not expose another vendor');
  check(await portal.locator('input[type="file"]').count() > 0, 'portal has upload control');

  const portalToken = await firstFormToken();
  async function firstFormToken() {
    return portal.locator('input[name="vcd_portal_token"]').first().inputValue();
  }
  const csrfResponse = await context.request.post(`${baseURL}/`, {
    maxRedirects: 0,
    multipart: {
      vcd_portal_action: 'upload',
      vcd_portal_token: portalToken,
      vcd_portal_nonce: 'invalid-nonce',
      type_id: await portal.locator('input[name="type_id"]').first().inputValue(),
      credential_file: {
        name: 'csrf-must-not-save.pdf',
        mimeType: 'application/pdf',
        buffer: Buffer.from('%PDF-1.4 invalid csrf\n%%EOF\n'),
      },
    },
  });
  check(csrfResponse.status() === 403, 'portal upload with invalid CSRF nonce is denied');
  await portal.reload({ waitUntil: 'domcontentloaded' });
  const afterCsrfContent = await portal.content();
  check(!afterCsrfContent.includes('csrf-must-not-save.pdf') && !afterCsrfContent.includes('Your latest document is waiting for the site team to review'), 'CSRF-rejected upload created no pending version');

  const pdf = {
    name: 'e2e-certificate.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'),
  };
  const firstForm = portal.locator('form.vcd-portal-upload').first();
  await firstForm.locator('input[type="file"]').setInputFiles(pdf);
  await Promise.all([
    portal.waitForURL(/uploaded=1/, { timeout: 30000 }),
    firstForm.locator('button[type="submit"]').click(),
  ]);
  check(portal.url().includes('uploaded=1'), 'vendor upload posts successfully');
  check((await portal.content()).includes('submitted for review'), 'upload confirmation is shown');

  // Manager rejects the pending version with a required correction reason.
  await page.goto(`${baseURL}/wp-admin/admin.php?page=vcd-vendors&action=edit&vendor=${fixture.vendorId}`, { waitUntil: 'domcontentloaded' });
  const reviewForm = page.locator('form.vcd-review-form').first();
  await reviewForm.locator('textarea[name="reason"]').fill('E2E correction: expiry date is missing.');
  await Promise.all([
    page.waitForURL(/vcd_notice=review_saved/, { timeout: 30000 }),
    reviewForm.locator('button[value="rejected"]').click(),
  ]);
  check(page.url().includes('vcd_notice=review_saved'), 'manager rejection is saved');

  // Vendor sees the exact correction and uploads replacement.
  await portal.goto(fixture.portal, { waitUntil: 'domcontentloaded' });
  check((await portal.content()).includes('E2E correction: expiry date is missing.'), 'vendor sees rejection reason');
  const replacementForm = portal.locator('form.vcd-portal-upload').first();
  await replacementForm.locator('input[type="file"]').setInputFiles({ ...pdf, name: 'e2e-replacement.pdf' });
  await Promise.all([
    portal.waitForURL(/uploaded=1/, { timeout: 30000 }),
    replacementForm.locator('button[type="submit"]').click(),
  ]);
  check(portal.url().includes('uploaded=1'), 'replacement upload succeeds');

  // Manager approves replacement.
  await page.goto(`${baseURL}/wp-admin/admin.php?page=vcd-vendors&action=edit&vendor=${fixture.vendorId}`, { waitUntil: 'domcontentloaded' });
  const approveForm = page.locator('form.vcd-review-form').first();
  await Promise.all([
    page.waitForURL(/vcd_notice=review_saved/, { timeout: 30000 }),
    approveForm.locator('button[value="approved"]').click(),
  ]);
  check(page.url().includes('vcd_notice=review_saved'), 'manager approval is saved');
  check((await page.content()).includes('Approved'), 'approved state appears in history');

  // Exception queue and CSV export are reachable and filtered.
  await page.goto(`${baseURL}/wp-admin/admin.php?page=vcd-exceptions&s=E2E+Fictitious+Vendor`, { waitUntil: 'domcontentloaded' });
  check((await page.content()).includes('E2E Fictitious Vendor'), 'exception queue shows vendor rows');
  const exportPromise = page.waitForEvent('download');
  await page.click('button:has-text("Export filtered CSV")');
  const download = await exportPromise;
  const downloadPath = path.join(artifacts, 'e2e-current.csv');
  await download.saveAs(downloadPath);
  const { readFile } = await import('node:fs/promises');
  const csv = await readFile(downloadPath, 'utf8');
  check(csv.includes('E2E Fictitious Vendor') && csv.includes('General liability insurance'), 'CSV export contains filtered vendor requirement');

  // Admin download nonce works (do not require PDF rendering).
  const downloadHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a')].find((a) => a.textContent.includes('Download current file'));
    return link ? link.href : null;
  });
  await page.goto(`${baseURL}/wp-admin/admin.php?page=vcd-vendors&action=edit&vendor=${fixture.vendorId}`, { waitUntil: 'domcontentloaded' });
  const fileLink = page.locator('a:has-text("Download current file")').first();
  check(await fileLink.count() === 1, 'approved current file download link is present');
  const response = await context.request.get(await fileLink.getAttribute('href'));
  check(response.ok() && response.headers()['content-type'] === 'application/octet-stream', 'authorized admin file download streams bytes');

  check(errors.length === 0, `no uncaught browser JavaScript errors: ${errors.join('; ')}`);
  await page.screenshot({ path: path.join(artifacts, 'e2e-vendor-detail.png'), fullPage: true });
  console.log(`E2E PASS: ${checks} checks`);
} catch (error) {
  await page.screenshot({ path: path.join(artifacts, 'e2e-failure.png'), fullPage: true }).catch(() => {});
  console.error(error.stack || error);
  process.exitCode = 1;
} finally {
  await browser.close();
}
