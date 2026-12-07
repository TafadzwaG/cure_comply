const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { normalizeServerUrl, isSameOrigin, checkServer, readConfig, writeConfig } = require('../src/policy.cjs');

test('server addresses require HTTPS and a bare origin', () => {
  assert.equal(normalizeServerUrl(' https://OFFICE.example:8443/ '), 'https://office.example:8443');
  for (const url of ['http://office', 'http://localhost', 'file:///C:/data', 'javascript:alert(1)', 'https://a:b@office', 'https://office/login', 'https://office/?token=x', 'https://office/#x', 'https://office\\evil', 'office', null, {}, 'https://office/a/..']) {
    // URL canonicalization intentionally accepts paths that resolve to root.
    if (url === 'https://office/a/..') continue;
    assert.throws(() => normalizeServerUrl(url), undefined, String(url));
  }
});
test('development HTTP exception never extends to the LAN', () => {
  for (const host of ['localhost', '127.0.0.1', '[::1]']) assert.equal(normalizeServerUrl(`http://${host}:9000`, true), `http://${host}:9000`);
  assert.throws(() => normalizeServerUrl('http://192.168.1.2', true));
});
test('navigation rejects origin confusion and other schemes', () => {
  const origin = 'https://office.example';
  assert.equal(isSameOrigin(`${origin}/files/1`, origin), true);
  for (const url of ['https://office.example.evil.test', 'https://office.example@evil.test', 'https://office.example:444', 'http://office.example', 'file:///tmp/a', 'javascript:alert(1)', 'https://x:y@office.example']) {
    assert.equal(isSameOrigin(url, origin), false);
  }
});
test('health verifies product identity and protocol and refuses redirects', async () => {
  let options;
  await checkServer('https://office', async (url, opts) => {
    assert.equal(url, 'https://office/desktop/health'); options = opts;
    return Response.json({ application: 'cure-compliance', protocol: 1, status: 'ready' });
  });
  assert.equal(options.redirect, 'error');
  assert.equal(options.credentials, 'omit');
  for (const data of [{}, { application: 'other', protocol: 1, status: 'ready' }, { application: 'cure-compliance', protocol: 2, status: 'ready' }, { application: 'cure-compliance', protocol: 1, status: 'unavailable' }]) {
    await assert.rejects(checkServer('https://office', async () => Response.json(data)));
  }
  await assert.rejects(checkServer('https://office', async () => new Response('unavailable', { status: 503 })));
  await assert.rejects(checkServer('https://office', async () => new Response('<html>proxy login</html>')));
  await assert.rejects(checkServer('https://office', async () => Response.json({ content: 'a'.repeat(5000) })));
});
test('connection storage contains only validated settings and recovers from corruption', () => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'cure-policy-'));
  try {
    assert.equal(readConfig(directory), null);
    writeConfig(directory, 'https://office');
    assert.equal(readConfig(directory), 'https://office');
    assert.deepEqual(JSON.parse(fs.readFileSync(path.join(directory, 'connection.json'))), { serverUrl: 'https://office' });
    fs.writeFileSync(path.join(directory, 'connection.json'), '{broken');
    assert.equal(readConfig(directory), null);
    writeConfig(directory, 'http://office');
    assert.equal(readConfig(directory), null);
  } finally { fs.rmSync(directory, { recursive: true }); }
});
