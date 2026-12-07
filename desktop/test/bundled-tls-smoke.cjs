const { _electron: electron, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { X509Certificate } = require('node:crypto');
const { parseOfficeProfile, matchesOfficeCertificate, readConfig, writeConfig } = require('../src/policy.cjs');

(async () => {
  const root = process.argv[2];
  const profileFile = path.join(root, 'certs/Office-Connection.cure-office');
  const wrongFile = path.join(root, 'wrong-cert/Office-Connection.cure-office');
  const profile = parseOfficeProfile(JSON.parse(fs.readFileSync(profileFile)));
  const wrong = parseOfficeProfile(JSON.parse(fs.readFileSync(wrongFile)));
  assert.equal(matchesOfficeCertificate(wrong.certificate, profile, '127.0.0.1'), false);
  assert.equal(matchesOfficeCertificate(profile.certificate, profile, 'other-office.test'), false);
  assert.equal(matchesOfficeCertificate(profile.certificate, profile, '127.0.0.1', Date.parse(new X509Certificate(profile.certificate).validTo) + 1000), false);
  assert.throws(() => parseOfficeProfile({ ...profile, serverUrl: 'https://other-office.test:8444' }));
  const configTest = path.join(root, 'config-policy-test');
  writeConfig(configTest, profile.serverUrl, profile);
  assert.equal(readConfig(configTest), profile.serverUrl);
  fs.writeFileSync(path.join(configTest, 'connection.json'), JSON.stringify({ serverUrl: profile.serverUrl, officeProfile: { ...profile, certificate: 'invalid' } }));
  assert.equal(readConfig(configTest), null, 'Invalid saved pins must never silently fall back to public certificate trust.');
  const data = path.join(root, 'electron-data');
  const env = { ...process.env, CURE_DESKTOP_TEST_DATA: data };
  delete env.ELECTRON_RUN_AS_NODE;
  let app;
  try {
    app = await electron.launch({ args: [path.resolve(__dirname, '..')], env });
    let page = await app.firstWindow();
    await page.screenshot({ path: path.resolve(__dirname, '../test-results/connection-0.2.0.png') });
    await app.evaluate(({ dialog }, file) => {
      dialog.showOpenDialog = async () => ({ canceled: false, filePaths: [file] });
      dialog.showMessageBox = async () => ({ response: 1 });
    }, wrongFile);
    await page.locator('#import-office').click();
    await expect(page.locator('#server-url')).toHaveValue(profile.serverUrl);
    await page.locator('#connect').click();
    await expect(page.getByRole('status')).toContainText('Unable to connect', { timeout: 15000 });
    await app.evaluate(({ dialog }, file) => {
      dialog.showOpenDialog = async () => ({ canceled: false, filePaths: [file] });
    }, profileFile);
    await page.locator('#import-office').click();
    await expect(page.getByRole('status')).not.toContainText('Unable to connect');
    const opened = app.waitForEvent('window');
    await page.locator('#connect').click();
    page = await opened;
    await page.getByLabel('Email address').fill('bundle-test@example.test');
    await page.getByLabel('Password', { exact: true }).fill('Bundled-test-password-2026!');
    await page.locator('button[type="submit"]').click();
    await expect.poll(() => page.url()).toContain('/apps');
    await page.screenshot({ path: path.resolve(__dirname, '../test-results/apps-0.2.0.png') });
    assert.equal(await page.locator('body').evaluate(el => getComputedStyle(el).fontSize), '15px');
    await page.goto(`${profile.serverUrl}/dashboard`);
    await expect(page.locator('body')).toContainText('Bundle Test Administrator');
    assert.equal(await page.evaluate(() => typeof window.require), 'undefined');
    const saved = JSON.parse(fs.readFileSync(path.join(data, 'connection.json')));
    assert.equal(saved.officeProfile.certificate, profile.certificate);
    await app.close(); app = null;
    app = await electron.launch({ args: [path.resolve(__dirname, '..')], env });
    page = await app.firstWindow();
    await expect.poll(() => page.url()).toContain('/apps');
    console.log('PASS: wrong certificate rejected; correct profile imported; HTTPS login and dashboard; 15px body font; certificate persistence and automatic reconnect; hostname and expiry validation.');
  } finally { if (app) await app.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
