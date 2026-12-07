const { contextBridge, ipcRenderer } = require('electron');

// This preload is attached ONLY to the packaged local connection window.
contextBridge.exposeInMainWorld('connection', Object.freeze({
  read: () => ipcRenderer.invoke('connection:read'),
  import: () => ipcRenderer.invoke('connection:import'),
  connect: (url) => ipcRenderer.invoke('connection:connect', url),
}));
