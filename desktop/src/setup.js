const form = document.querySelector('#connection-form');
const input = document.querySelector('#server-url');
const button = document.querySelector('#connect');
const status = document.querySelector('#status');
const importButton = document.querySelector('#import-office');
importButton.addEventListener('click', async () => {
  importButton.disabled = true;
  try {
    const result = await window.connection.import();
    if (result.ok) { input.value = result.serverUrl; status.textContent = 'Office connection imported. Select Connect to workspace.'; }
    else status.textContent = result.error;
  } catch { status.textContent = 'Unable to import the connection file.'; }
  finally { importButton.disabled = false; }
});

window.connection.read().then((config) => {
  input.value = config.serverUrl;
  document.querySelector('#version').textContent = `Version ${config.version}`;
  status.textContent = config.message;
  if (config.development) document.querySelector('#address-help').textContent = 'Development mode: HTTP is permitted only on this computer (loopback).';
  input.focus();
}).catch(() => { status.textContent = 'Unable to read connection settings. Restart the application.'; });

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  button.disabled = true;
  importButton.disabled = true;
  input.disabled = true;
  status.textContent = 'Checking the server and opening your workspace…';
  try {
    const result = await window.connection.connect(input.value);
    if (!result.ok) status.textContent = result.error;
  } catch { status.textContent = 'Unable to connect. Restart the application and try again.'; }
  finally { button.disabled = false; input.disabled = false; importButton.disabled = false; }
});
