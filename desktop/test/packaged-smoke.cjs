const { _electron: electron, expect } = require('@playwright/test');
const path = require('node:path');
const fs = require('node:fs');
const assert = require('node:assert/strict');
(async () => {
  const env = { ...process.env, CURE_DESKTOP_ALLOW_LOOPBACK_HTTP: '1' };
  delete env.ELECTRON_RUN_AS_NODE;
  const executablePath = path.resolve(__dirname, '../dist/win-unpacked/Cure Compliance.exe');
  const app = await electron.launch({ executablePath, env });
  try {
    assert.equal(await app.evaluate(({ app }) => app.isPackaged), true);
    const page = await app.firstWindow();
    await expect(page.getByRole('heading', { name: 'Connect to your team.' })).toBeVisible();
    await page.locator('#server-url').fill('http://127.0.0.1:8000');
    await page.getByRole('button', { name: /Connect to workspace/ }).click();
    await expect(page.getByRole('status')).toContainText('HTTPS address is required');
    await expect(page.locator('#address-help')).not.toContainText('Development mode');
    await page.locator('#server-url').fill('');
    await page.locator('#server-url').blur();
    fs.mkdirSync(path.resolve(__dirname, '../test-results'), { recursive: true });
    await page.screenshot({ path: path.resolve(__dirname, '../test-results/packaged-desktop.png') });
    console.log('PASS: packaged Windows executable launches; production ignores HTTP development override.');
  } finally { await app.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
