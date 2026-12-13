'use strict';

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('hdVirtuel', {
  scan: () => ipcRenderer.invoke('virtuel:scan'),
  connect: (address) => ipcRenderer.invoke('virtuel:connect', address),
  onMessage: (callback) => ipcRenderer.on('message', (_event, message) => callback(message)),
});
