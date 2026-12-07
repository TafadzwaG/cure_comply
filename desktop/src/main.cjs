const { app, BrowserWindow, Menu, dialog, ipcMain, session } = require('electron');
const path = require('node:path');
const crypto = require('node:crypto');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
const { normalizeServerUrl, isSameOrigin, checkServer, readConfig, writeConfig, parseOfficeProfile, matchesOfficeCertificate, readOfficeProfile } = require('./policy.cjs');

const setupFile = path.join(__dirname, 'setup.html');
const setupUrl = pathToFileURL(setupFile).href;
const icon = path.join(__dirname, '../assets/icon.png');
const allowLoopbackHttp = !app.isPackaged && process.env.CURE_DESKTOP_ALLOW_LOOPBACK_HTTP === '1';
if (!app.isPackaged && process.env.CURE_DESKTOP_TEST_DATA) app.setPath('userData', process.env.CURE_DESKTOP_TEST_DATA);
let serverUrl;
let setupWindow;
let mainWindow;
let connecting = false;
let connectionMessage = '';
const configuredSessions = new Set();
const officeProfiles = new Map();

function localSender(event) {
  return setupWindow && !setupWindow.isDestroyed()
    && event.sender === setupWindow.webContents
    && event.senderFrame === setupWindow.webContents.mainFrame
    && event.senderFrame.url === setupUrl;
}

function showSetup(message = '') {
  connectionMessage = message;
  if (setupWindow && !setupWindow.isDestroyed()) { setupWindow.show(); setupWindow.focus(); return; }
  setupWindow = new BrowserWindow({
    width: 650, height: 690, minWidth: 590, minHeight: 640, title: 'Connect to Cure Compliance',
    icon, autoHideMenuBar: true, backgroundColor: '#f5f7fa',
    webPreferences: { preload: path.join(__dirname, 'preload.cjs'), nodeIntegration: false, contextIsolation: true, sandbox: true, webSecurity: true, devTools: !app.isPackaged },
  });
  setupWindow.setMenu(null);
  setupWindow.webContents.on('will-navigate', (event) => event.preventDefault());
  setupWindow.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
  setupWindow.on('closed', () => { setupWindow = null; });
  setupWindow.loadFile(setupFile).catch(() => app.quit());
}

function remoteSession(origin) {
  // Different servers never share cookies, cache, local storage, or service workers.
  const pin = officeProfiles.get(origin)?.certificate || '';
  const partition = `persist:office-${crypto.createHash('sha256').update(origin + pin).digest('hex')}`;
  const remote = session.fromPartition(partition);
  remote.setCertificateVerifyProc((request, callback) => {
    const profile = officeProfiles.get(origin);
    if (!profile || request.hostname !== new URL(origin).hostname) { callback(-3); return; }
    callback(matchesOfficeCertificate(request.certificate.data, profile, request.hostname) ? 0 : -2);
  });
  if (!configuredSessions.has(partition)) {
    configuredSessions.add(partition);
    remote.webRequest.onBeforeRequest({ urls: ['http://*/*', 'https://*/*'] }, (details, callback) => {
      callback({ cancel: !isSameOrigin(details.url, origin) });
    });
    remote.setPermissionRequestHandler((_contents, _permission, callback) => callback(false));
    remote.setPermissionCheckHandler(() => false);
    remote.on('will-download', (event, item) => {
      if (!item.getURLChain().every(url => isSameOrigin(url, origin))) { event.preventDefault(); return; }
      // Electron's native save dialog is retained; files are never opened automatically.
      item.setSaveDialogOptions({ title: 'Save Cure Compliance document' });
    });
  }
  return remote;
}

function protectRemote(contents, origin) {
  const preventOtherOrigin = (event, url) => { if (!isSameOrigin(url, origin)) event.preventDefault(); };
  contents.on('will-navigate', preventOtherOrigin);
  contents.on('will-redirect', preventOtherOrigin);
  contents.on('will-frame-navigate', (event) => {
    if (!isSameOrigin(event.url, origin)) event.preventDefault();
  });
  contents.on('will-attach-webview', (event) => event.preventDefault());
  contents.setWindowOpenHandler(({ url }) => {
    if (!isSameOrigin(url, origin)) return { action: 'deny' };
    return { action: 'allow', overrideBrowserWindowOptions: {
      icon, autoHideMenuBar: true,
      webPreferences: { session: remoteSession(origin), nodeIntegration: false, contextIsolation: true, sandbox: true, webSecurity: true, devTools: !app.isPackaged, navigateOnDragDrop: false },
    } };
  });
  contents.on('did-create-window', (child) => protectRemote(child.webContents, origin));
}

async function openServer(origin) {
  const win = new BrowserWindow({
    width: 1440, height: 940, minWidth: 1024, minHeight: 700, show: false,
    icon, title: 'Cure Compliance', backgroundColor: '#ffffff',
    webPreferences: { session: remoteSession(origin), nodeIntegration: false, contextIsolation: true, sandbox: true, webSecurity: true, devTools: !app.isPackaged, navigateOnDragDrop: false },
  });
  protectRemote(win.webContents, origin);
  win.webContents.on('render-process-gone', () => showSetup('The application window stopped. Reconnect to continue.'));
  win.webContents.on('did-fail-load', (_event, code, _description, _url, isMainFrame) => {
    if (isMainFrame && code !== -3) showSetup('The server could not be reached. Check your office network and reconnect.');
  });
  win.on('closed', () => { if (mainWindow === win) mainWindow = null; });
  try {
    await win.loadURL(`${origin}/login`);
    if (!isSameOrigin(win.webContents.getURL(), origin)) throw new Error('Unexpected navigation.');
    writeConfig(app.getPath('userData'), origin, officeProfiles.get(origin));
    const old = mainWindow;
    mainWindow = win;
    serverUrl = origin;
    // Connection changes are explicitly confirmed before reaching this point.
    for (const window of BrowserWindow.getAllWindows()) {
      if (window !== win && window !== setupWindow && window !== old) window.destroy();
    }
    if (old && !old.isDestroyed()) old.destroy();
    win.show();
    if (setupWindow && !setupWindow.isDestroyed()) setupWindow.close();
  } catch (error) { win.destroy(); throw error; }
}

ipcMain.handle('connection:read', (event) => {
  if (!localSender(event)) throw new Error('Unauthorized request.');
  return { serverUrl: serverUrl || '', version: app.getVersion(), message: connectionMessage, development: allowLoopbackHttp };
});
ipcMain.handle('connection:import', async (event) => {
  if (!localSender(event)) throw new Error('Unauthorized request.');
  if (connecting) return { ok: false, error: 'Wait for the current connection attempt.' };
  const selected = await dialog.showOpenDialog(setupWindow, { title: 'Choose the connection file from your office administrator', properties: ['openFile'], filters: [{ name: 'Cure office connection', extensions: ['cure-office'] }] });
  if (selected.canceled) return { ok: false, error: 'No connection file selected.' };
  try {
    if (fs.statSync(selected.filePaths[0]).size > 16384) throw new Error('Connection file is too large.');
    const profile = parseOfficeProfile(JSON.parse(fs.readFileSync(selected.filePaths[0], 'utf8').replace(/^\uFEFF/, '')));
    const fingerprint = new crypto.X509Certificate(profile.certificate).fingerprint256;
    const answer = await dialog.showMessageBox(setupWindow, { type: 'question', title: 'Trust your office server', buttons: ['Cancel', 'Use this office server'], defaultId: 0, cancelId: 0,
      message: profile.serverUrl, detail: `Use this file only if it came directly from your office administrator. It trusts this specific server certificate inside Cure Compliance only.\n\nCertificate fingerprint:\n${fingerprint}` });
    if (answer.response !== 1) return { ok: false, error: 'Connection unchanged.' };
    officeProfiles.set(profile.serverUrl, profile);
    await remoteSession(profile.serverUrl).closeAllConnections();
    return { ok: true, serverUrl: profile.serverUrl };
  } catch { return { ok: false, error: 'The connection file is invalid or its certificate has expired. Ask your administrator for a new file.' }; }
});
ipcMain.handle('connection:connect', async (event, value) => {
  if (!localSender(event)) throw new Error('Unauthorized request.');
  if (connecting) return { ok: false, error: 'A connection attempt is already running.' };
  connecting = true;
  try {
    const origin = normalizeServerUrl(value, allowLoopbackHttp);
    await checkServer(origin, remoteSession(origin).fetch.bind(remoteSession(origin)));
    if (mainWindow && !mainWindow.isDestroyed()) {
      const result = await dialog.showMessageBox(setupWindow, { type: 'question', buttons: ['Cancel', 'Reconnect'], defaultId: 0, cancelId: 0,
        message: 'Reconnect to the office server?', detail: 'Open application windows will close. Save any unfinished work first.' });
      if (result.response !== 1) return { ok: false, error: 'Connection unchanged.' };
    }
    await openServer(origin);
    return { ok: true };
  } catch (error) {
    const known = /^(Enter |An HTTPS|Use the |The server|This address|This server|Unexpected)/.test(error.message);
    return { ok: false, error: known ? error.message : 'Unable to connect. Check the server address, office network, and trusted HTTPS certificate.' };
  } finally { connecting = false; }
});

if (!app.requestSingleInstanceLock()) app.quit();
else {
  app.on('second-instance', () => { const win = setupWindow || mainWindow; if (win) { if (win.isMinimized()) win.restore(); win.show(); win.focus(); } });
  app.whenReady().then(async () => {
    app.setAppUserModelId('com.privacycure.compliance.desktop');
    session.defaultSession.setPermissionRequestHandler((_contents, _permission, callback) => callback(false));
    session.defaultSession.setPermissionCheckHandler(() => false);
    Menu.setApplicationMenu(Menu.buildFromTemplate([
      { label: 'Cure Compliance', submenu: [
        { label: 'Server connection…', click: () => showSetup() },
        { label: 'Print…', accelerator: 'CmdOrCtrl+P', click: () => {
          const win = BrowserWindow.getFocusedWindow();
          if (win && win !== setupWindow) win.webContents.print({ silent: false });
        } },
        { type: 'separator' }, { role: 'quit' },
      ] },
      { role: 'editMenu' },
      { label: 'View', submenu: [{ role: 'reload' }, { role: 'resetZoom' }, { role: 'zoomIn' }, { role: 'zoomOut' }, { role: 'togglefullscreen' }] },
      { label: 'Help', submenu: [{ label: 'About Cure Compliance', click: () => dialog.showMessageBox({ type: 'info', message: `Cure Compliance ${app.getVersion()}`, detail: 'Connects to your organization’s office server. Your administrator manages server access and updates.' }) }] },
    ]));
    serverUrl = readConfig(app.getPath('userData'), allowLoopbackHttp);
    const profile = readOfficeProfile(app.getPath('userData'));
    if (profile && profile.serverUrl === serverUrl) officeProfiles.set(serverUrl, profile);
    if (!serverUrl) { showSetup(); return; }
    try { await checkServer(serverUrl, remoteSession(serverUrl).fetch.bind(remoteSession(serverUrl))); await openServer(serverUrl); }
    catch { showSetup('Your saved server is unavailable. Check the office network, then reconnect.'); }
  });
}
app.on('window-all-closed', () => app.quit());
