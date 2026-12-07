const { _electron: electron, expect } = require('@playwright/test');
const path = require('node:path');
const fs = require('node:fs');
const os = require('node:os');
const { spawn } = require('node:child_process');

(async () => {
  const root = path.resolve(__dirname, '../..');
  const settings = JSON.parse(fs.readFileSync(path.join(__dirname, '../test-results/mysql-test-env.json')));
  const data = fs.mkdtempSync(path.join(os.tmpdir(), 'cure-laravel-smoke-'));
  const env = { ...process.env, ...settings, CURE_DESKTOP_TEST_DATA: data, CURE_DESKTOP_ALLOW_LOOPBACK_HTTP: '1' };
  delete env.ELECTRON_RUN_AS_NODE;
  const router = path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
  const server = spawn('php', ['-d', 'memory_limit=512M', '-S', '127.0.0.1:33368', router], {
    cwd: path.join(root, 'public'), env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'],
  });
  let stderr = '';
  server.stderr.on('data', chunk => { stderr += chunk.toString(); });
  let app;
  try {
    await expect.poll(async () => {
      try { return (await fetch(`${settings.APP_URL}/desktop/health`)).status; } catch { return 0; }
    }, { timeout: 20000 }).toBe(200);
    app = await electron.launch({ args: [path.resolve(__dirname, '..')], env });
    let page = await app.firstWindow();
    await page.locator('#server-url').fill(settings.APP_URL);
    const opened = app.waitForEvent('window');
    await page.getByRole('button', { name: /Connect to workspace/ }).click();
    page = await opened;
    await page.getByLabel('Email address').fill('desktop-test@example.test');
    await page.getByLabel('Password', { exact: true }).fill('Test-only-password-2026!');
    await page.locator('button[type="submit"]').click();
    await expect.poll(() => page.url()).toContain('/apps');
    await page.screenshot({ path: path.join(__dirname, '../test-results/desktop-connected.png') });
    // Exercise a protected page and real session cookies through Electron's navigation.
    await page.goto(`${settings.APP_URL}/dashboard`);
    await expect(page.locator('body')).toContainText('Desktop Test Administrator');
    await expect(page.locator('body')).not.toContainText('Server Error');
    console.log('PASS: desktop health handshake, real Laravel/MySQL login, module launcher, authenticated dashboard.');
  } finally {
    if (app) await app.close();
    server.kill();
    fs.writeFileSync(path.join(__dirname, '../test-results/laravel-server.log'), stderr);
    fs.rmSync(data, { recursive: true, force: true });
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
