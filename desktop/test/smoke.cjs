const { _electron: electron, expect } = require('@playwright/test');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');

(async () => {
  const data = fs.mkdtempSync(path.join(os.tmpdir(), 'cure-desktop-smoke-'));
  const out = path.resolve(__dirname, '../test-results');
  fs.mkdirSync(out, { recursive: true });
  const server = http.createServer((req, res) => {
    if (req.url === '/desktop/health') {
      res.setHeader('Content-Type', 'application/json');
      res.end(JSON.stringify({ application: 'cure-compliance', protocol: 1, status: 'ready' }));
    } else {
      res.setHeader('Content-Type', 'text/html');
      res.end('<!doctype html><h1>Office login fixture</h1><a id="outside" href="https://example.com">Outside link</a>');
    }
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const origin = `http://127.0.0.1:${server.address().port}`;
  const env = { ...process.env, CURE_DESKTOP_TEST_DATA: data, CURE_DESKTOP_ALLOW_LOOPBACK_HTTP: '1' };
  delete env.ELECTRON_RUN_AS_NODE;
  let app;
  try {
    app = await electron.launch({ args: [path.resolve(__dirname, '..')], env });
    let page = await app.firstWindow();
    await expect(page.getByRole('heading', { name: 'Connect to your team.' })).toBeVisible();
    await page.screenshot({ path: path.join(out, 'connection-window.png') });
    await page.locator('#server-url').fill('http://192.168.1.10');
    await page.getByRole('button', { name: /Connect to workspace/ }).click();
    await expect(page.getByRole('status')).toContainText('HTTPS address is required');
    await page.locator('#server-url').fill(origin);
    const opened = app.waitForEvent('window');
    await page.getByRole('button', { name: /Connect to workspace/ }).click();
    page = await opened;
    await expect(page.getByRole('heading', { name: 'Office login fixture' })).toBeVisible();
    assert.deepEqual(await page.evaluate(() => ({ require: typeof window.require, process: typeof window.process, bridge: typeof window.connection })), { require: 'undefined', process: 'undefined', bridge: 'undefined' });
    await page.locator('#outside').click({ noWaitAfter: true });
    await expect.poll(() => app.evaluate(({ BrowserWindow }) => BrowserWindow.getAllWindows().map(win => win.webContents.getURL())))
      .toEqual([`${origin}/login`]);
    await expect.poll(() => fs.existsSync(path.join(data, 'connection.json'))).toBe(true);
    assert.equal(JSON.parse(fs.readFileSync(path.join(data, 'connection.json'))).serverUrl, origin);
    await app.close(); app = null;
    await new Promise(resolve => server.close(resolve));
    app = await electron.launch({ args: [path.resolve(__dirname, '..')], env });
    page = await app.firstWindow();
    await expect(page.getByRole('status')).toContainText('saved server is unavailable');
    await expect(page.locator('#server-url')).toHaveValue(origin);
    console.log('PASS: setup, insecure LAN rejection, successful connection, renderer isolation, external-navigation rejection, settings persistence, offline recovery.');
  } finally {
    if (app) await app.close();
    server.close();
    fs.rmSync(data, { recursive: true, force: true });
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
