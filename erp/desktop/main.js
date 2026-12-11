/**
 * H Dental POS — Windows desktop application.
 *
 * Starts the local services (database, PHP, web server: see services.js), then shows the POS in its own
 * window. Closing the window keeps the POS running in the notification area, so the other PCs of the shop
 * network and the online shop synchronisation keep working; "Quitter" stops everything.
 */
'use strict';

const { app, BrowserWindow, Menu, Tray, dialog, shell, clipboard, Notification, nativeImage } = require('electron');
const fs = require('fs');
const path = require('path');
const { Services, HTTP_PORT } = require('./services');

const POS_URL = `http://127.0.0.1:${HTTP_PORT}`;
const SMOKE_TEST = process.argv.includes('--smoke-test');
const START_HIDDEN = process.argv.includes('--hidden');
const RESOURCES = app.isPackaged ? path.join(process.resourcesPath, 'bundle') : path.join(__dirname, 'bundle');
const DATA = path.join(process.env.ProgramData || 'C:\\ProgramData', 'H Dental POS');

let splash = null;
let win = null;
let tray = null;
let quitting = false;
let services = null;

if (!SMOKE_TEST && !app.requestSingleInstanceLock()) {
  app.quit();
} else {
  app.on('second-instance', () => showWindow());
}

app.setAppUserModelId('dz.hdentalproducts.pos');

function icon(name) {
  return nativeImage.createFromPath(path.join(__dirname, 'assets', name));
}

function showSplash() {
  splash = new BrowserWindow({
    width: 460,
    height: 300,
    frame: false,
    resizable: false,
    show: false,
    center: true,
    backgroundColor: '#0d1442',
    icon: icon('icon.png'),
    webPreferences: { contextIsolation: true },
  });
  splash.loadFile(path.join(__dirname, 'splash.html'));
  splash.once('ready-to-show', () => splash && splash.show());
}

function setStatus(text) {
  if (splash && !splash.isDestroyed()) {
    splash.webContents.executeJavaScript(`window.setStatus && window.setStatus(${JSON.stringify(text)})`).catch(() => {});
  }
}

function createWindow() {
  win = new BrowserWindow({
    width: 1400,
    height: 900,
    minWidth: 1024,
    minHeight: 680,
    show: false,
    title: 'H Dental POS',
    icon: icon('icon.png'),
    backgroundColor: '#f4f7fd',
    autoHideMenuBar: true,
    webPreferences: { contextIsolation: true, spellcheck: false },
  });
  win.removeMenu();
  win.maximize();

  // Documents and receipts of the POS open in their own window (print / save as PDF);
  // the online shop and other sites open in the default browser.
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (url.startsWith(POS_URL) || url.startsWith(`http://localhost:${HTTP_PORT}`)) {
      return { action: 'allow', overrideBrowserWindowOptions: { autoHideMenuBar: true, icon: icon('icon.png'), width: 1000, height: 800 } };
    }
    shell.openExternal(url);
    return { action: 'deny' };
  });
  win.webContents.on('will-navigate', (event, url) => {
    if (!url.startsWith(POS_URL) && !url.startsWith(`http://localhost:${HTTP_PORT}`)) {
      event.preventDefault();
      shell.openExternal(url);
    }
  });

  win.on('close', (event) => {
    if (quitting) return;
    event.preventDefault();
    win.hide();
    notifyOnce();
  });

  win.loadURL(`${POS_URL}/dashboard`);
  win.once('ready-to-show', () => {
    if (splash && !splash.isDestroyed()) splash.close();
    splash = null;
    if (!START_HIDDEN) win.show();
  });
}

let notified = false;
function notifyOnce() {
  if (notified || !Notification.isSupported()) return;
  notified = true;
  new Notification({
    title: 'H Dental POS continue de fonctionner',
    body: "Le POS reste disponible pour les autres postes et la boutique en ligne. Clic droit sur l'icône H près de l'horloge › Quitter pour l'arrêter.",
    icon: path.join(__dirname, 'assets', 'icon.png'),
  }).show();
}

function showWindow() {
  if (!win) return;
  if (win.isMinimized()) win.restore();
  win.show();
  win.focus();
}

function createTray() {
  tray = new Tray(icon('tray.png'));
  tray.setToolTip('H Dental POS');
  tray.on('click', showWindow);
  const addresses = services.networkAddresses();
  tray.setContextMenu(
    Menu.buildFromTemplate([
      { label: 'Ouvrir H Dental POS', click: showWindow },
      {
        label: 'Adresse pour les autres postes',
        submenu: addresses.map((address) => ({
          label: `${address}   (copier)`,
          click: () => clipboard.writeText(address),
        })),
      },
      { label: 'Autoriser l\'accès réseau (pare-feu Windows)…', click: allowNetwork },
      { type: 'separator' },
      { label: 'Sauvegarder la base de données…', click: backup },
      { label: 'Ouvrir le dossier des journaux', click: () => shell.openPath(path.join(DATA, 'logs')) },
      {
        label: 'Démarrer avec Windows',
        type: 'checkbox',
        checked: app.getLoginItemSettings().openAtLogin,
        click: (item) => app.setLoginItemSettings({ openAtLogin: item.checked, args: ['--hidden'] }),
      },
      { type: 'separator' },
      { label: 'Quitter (arrête le POS sur ce PC)', click: quit },
    ]),
  );
}

/** Lets the other PCs and tablets of the shop network open the POS (administrator approval). */
async function allowNetwork() {
  try {
    const state = await services.openFirewall();
    await dialog.showMessageBox({
      type: state === 'ok' ? 'info' : 'warning',
      title: 'Accès réseau',
      message: state === 'ok' ? 'Les autres postes du réseau peuvent ouvrir le POS.' : "L'accès réseau n'a pas pu être autorisé.",
      detail: state === 'ok'
        ? `Adresses à ouvrir sur les autres postes :\n${services.networkAddresses().join('\n')}`
        : "Acceptez la demande d'autorisation de Windows (administrateur), puis réessayez.",
    });
  } catch (error) {
    dialog.showErrorBox('Accès réseau', error.message);
  }
}

/** Warns once when the firewall blocks the other PCs (rule removed by an antivirus or a Windows reset). */
function warnIfNetworkBlocked() {
  if (services.networkState?.firewall !== 'missing' || !Notification.isSupported()) return;
  new Notification({
    title: 'Les autres postes ne peuvent pas se connecter',
    body: "Le pare-feu Windows bloque l'accès au POS. Clic droit sur l'icône H près de l'horloge › Autoriser l'accès réseau.",
    icon: path.join(__dirname, 'assets', 'icon.png'),
  }).show();
}

async function backup() {
  try {
    const file = await services.backup(path.join(app.getPath('documents'), 'H Dental POS'));
    const answer = await dialog.showMessageBox({
      type: 'info',
      title: 'Sauvegarde terminée',
      message: 'La base de données est sauvegardée.',
      detail: file,
      buttons: ['Ouvrir le dossier', 'OK'],
    });
    if (answer.response === 0) shell.showItemInFolder(file);
  } catch (error) {
    dialog.showErrorBox('Sauvegarde impossible', error.message);
  }
}

async function quit() {
  quitting = true;
  if (tray) tray.destroy();
  if (win) win.destroy();
  await services.stop().catch(() => {});
  app.exit(0);
}

app.on('window-all-closed', (event) => {
  // The POS keeps running in the notification area until "Quitter".
  event.preventDefault?.();
});

app.on('before-quit', () => {
  quitting = true;
});

app.whenReady().then(async () => {
  services = new Services({ resources: RESOURCES, data: DATA, onStatus: setStatus });

  if (SMOKE_TEST) {
    const result = await services.smokeTest();
    await services.stop().catch(() => {});
    process.stdout.write(JSON.stringify(result, null, 2) + '\n');
    app.exit(result.ok ? 0 : 1);
    return;
  }

  if (!START_HIDDEN) showSplash();
  try {
    await services.start();
  } catch (error) {
    if (splash && !splash.isDestroyed()) splash.close();
    dialog.showErrorBox(
      'H Dental POS ne peut pas démarrer',
      `${error.message}\n\nJournaux : ${path.join(DATA, 'logs')}\nSi le problème continue, envoyez ce dossier à votre prestataire.`,
    );
    await services.stop().catch(() => {});
    app.exit(1);
    return;
  }

  warnIfNetworkBlocked();

  // First launch: start with Windows, so the POS is ready for the shop network after a restart.
  const marker = path.join(DATA, '.autostart-set');
  if (!fs.existsSync(marker)) {
    app.setLoginItemSettings({ openAtLogin: true, args: ['--hidden'] });
    try {
      fs.writeFileSync(marker, new Date().toISOString());
    } catch {
      // not critical
    }
  }

  createTray();
  createWindow();
});
