const fs = require('node:fs');
const path = require('node:path');
const { X509Certificate } = require('node:crypto');
const { isIP } = require('node:net');

function parseOfficeProfile(data) {
  if (!data || data.format !== 'cure-office-v1' || typeof data.certificate !== 'string' || data.certificate.length > 8192 || data.certificate.includes('PRIVATE KEY')) {
    throw new Error('This is not a valid office connection file.');
  }
  const serverUrl = normalizeServerUrl(data.serverUrl);
  const profile = { format: 'cure-office-v1', serverUrl, certificate: data.certificate };
  if (!matchesOfficeCertificate(profile.certificate, profile, new URL(serverUrl).hostname)) {
    throw new Error('The office certificate is expired or does not match the server address.');
  }
  return profile;
}

function matchesOfficeCertificate(pem, profile, hostname, now = Date.now()) {
  try {
    const expected = new X509Certificate(profile.certificate);
    const actual = new X509Certificate(pem);
    const host = new URL(profile.serverUrl).hostname.replace(/^\[|\]$/g, '');
    if (hostname.replace(/^\[|\]$/g, '') !== host || actual.fingerprint256 !== expected.fingerprint256) return false;
    if (now < Date.parse(actual.validFrom) || now > Date.parse(actual.validTo)) return false;
    return Boolean(isIP(host) ? actual.checkIP(host) : actual.checkHost(host, { subject: 'never' }));
  } catch { return false; }
}

function readOfficeProfile(directory) {
  try {
    const file = path.join(directory, 'connection.json');
    if (fs.statSync(file).size > 16384) return null;
    const data = JSON.parse(fs.readFileSync(file, 'utf8'));
    return data.officeProfile ? parseOfficeProfile(data.officeProfile) : null;
  } catch { return null; }
}

function normalizeServerUrl(value, allowLoopbackHttp = false) {
  if (typeof value !== 'string' || value.length > 2048 || /[\s\\]/.test(value.trim())) {
    throw new Error('Enter the HTTPS server address supplied by your administrator.');
  }
  let url;
  try { url = new URL(value.trim()); } catch { throw new Error('Enter a full address, such as https://compliance.company.internal'); }
  const loopback = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
  if (url.protocol !== 'https:' && !(allowLoopbackHttp && loopback && url.protocol === 'http:')) {
    throw new Error('An HTTPS address is required. Ask your administrator to configure a trusted certificate.');
  }
  if (url.username || url.password || url.search || url.hash || url.pathname !== '/') {
    throw new Error('Use the server address only, without a login path, credentials, query, or fragment.');
  }
  return url.origin;
}

function isSameOrigin(value, serverUrl) {
  try {
    const url = new URL(value);
    return !url.username && !url.password && ['http:', 'https:'].includes(url.protocol) && url.origin === serverUrl;
  } catch { return false; }
}

async function checkServer(serverUrl, fetcher, timeoutMs = 8000) {
  const response = await fetcher(`${serverUrl}/desktop/health`, {
    method: 'GET', redirect: 'error', signal: AbortSignal.timeout(timeoutMs),
    headers: { Accept: 'application/json' }, credentials: 'omit', cache: 'no-store',
  });
  if (!response.ok) throw new Error('The server is not ready. Ask your administrator to check the application and database.');
  if (!(response.headers.get('content-type') || '').includes('application/json')) {
    throw new Error('This address did not return a Cure Compliance server response.');
  }
  // Bound the response so an accidentally configured unrelated server cannot exhaust memory.
  const reader = response.body.getReader();
  let length = 0;
  const chunks = [];
  try {
    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      length += value.length;
      if (length > 4096) throw new Error('Unexpected server response.');
      chunks.push(Buffer.from(value));
    }
  } finally { await reader.cancel(); }
  const data = JSON.parse(Buffer.concat(chunks).toString('utf8'));
  if (data.application !== 'cure-compliance' || data.protocol !== 1 || data.status !== 'ready') {
    throw new Error('This server is unavailable or is not compatible with this desktop version.');
  }
  return data;
}

function readConfig(directory, allowLoopbackHttp = false) {
  try {
    const file = path.join(directory, 'connection.json');
    if (fs.statSync(file).size > 16384) return null;
    const data = JSON.parse(fs.readFileSync(file, 'utf8'));
    const origin = normalizeServerUrl(data.serverUrl, allowLoopbackHttp);
    if (data.officeProfile && parseOfficeProfile(data.officeProfile).serverUrl !== origin) return null;
    return origin;
  } catch { return null; }
}

function writeConfig(directory, serverUrl, officeProfile = null) {
  fs.mkdirSync(directory, { recursive: true });
  const file = path.join(directory, 'connection.json');
  const data = officeProfile ? { serverUrl, officeProfile: parseOfficeProfile(officeProfile) } : { serverUrl };
  if (data.officeProfile && data.officeProfile.serverUrl !== serverUrl) throw new Error('Connection profile does not match this server.');
  fs.writeFileSync(`${file}.tmp`, JSON.stringify(data, null, 2), { mode: 0o600 });
  fs.renameSync(`${file}.tmp`, file);
}

module.exports = { normalizeServerUrl, isSameOrigin, checkServer, readConfig, writeConfig, parseOfficeProfile, matchesOfficeCertificate, readOfficeProfile };
