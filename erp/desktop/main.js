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

/**
 * Virtual edition (red app of the staff, built from this folder with electron-builder-virtuel.json): it
 * runs no database or server and opens the POS of the main PC. See virtual.js.
 */
if (require('./package.json').hdentalEdition === 'virtuel' || process.argv.includes('--virtuel')) {
  require('./virtual');
  return;
}

const { Services, HTTP_PORT } = require('./services');

const EDITION = { virtual: false, title: 'H Dental POS', icon: 'icon.png', splash: '#0d1442' };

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
  tray.setToolTip(EDITION.title);
  tray.on('click', showWindow);
  refreshTrayMenu();
  // Addresses change when the PC changes network (box, Wi-Fi): the menu follows.
  setInterval(refreshTrayMenu, 60_000);
}

let trayAddresses = '';
function refreshTrayMenu() {
  if (!tray || tray.isDestroyed()) return;
  const addresses = services.networkAddresses();
  const lan = services.lanAddress();
  // Rebuilt only when the addresses change (an open menu is not closed every minute).
  const key = JSON.stringify([addresses, lan]);
  if (key === trayAddresses) return;
  trayAddresses = key;
  tray.setContextMenu(
    Menu.buildFromTemplate([
      { label: 'Ouvrir H Dental POS', click: showWindow },
      {
        label: 'Adresse pour les autres postes',
        submenu: addresses.map((address) => ({
          label: `${address}${address === lan ? '   ← réseau local' : ''}   (copier)`,
          click: () => clipboard.writeText(address),
        })),
      },
      { label: 'Autoriser l\'accès réseau (pare-feu Windows)…', click: allowNetwork },
      { type: 'separator' },
      { label: 'Sauvegarder la base de données…', click: backup },
      {
        label: 'Changer de PC (transfert des données)',
        submenu: [
          { label: '1. Sur l\'ancien PC : exporter toutes les données…', click: exportTransfer },
          { label: '2. Sur le nouveau PC : importer les données…', click: importTransfer },
        ],
      },
      { label: 'Date et heure du PC…', click: () => checkClockNow(true) },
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

const stamp = () => new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '').replace(/^(\d{8})(\d{4})$/, '$1-$2');

/** Old PC: one file with the whole database, the photos and the configuration. */
async function exportTransfer() {
  const { canceled, filePath } = await dialog.showSaveDialog({
    title: 'Exporter toutes les données vers un nouveau PC',
    defaultPath: path.join(app.getPath('desktop'), `H-Dental-POS-transfert-${stamp()}.zip`),
    filters: [{ name: 'Transfert H Dental POS', extensions: ['zip'] }],
  });
  if (canceled || !filePath) return;
  const progress = showProgress('Export des données…');
  try {
    const result = await services.exportTransfer(filePath, (text) => progress.set(text));
    progress.close();
    const answer = await dialog.showMessageBox({
      type: 'info',
      title: 'Transfert prêt',
      message: 'Toutes les données sont dans ce fichier.',
      detail: `${result.file}\n${Math.max(1, Math.round(result.size / 1024 / 1024))} Mo\n\nCopiez-le sur une clé USB. Sur le nouveau PC : installez H Dental POS, puis clic droit sur l'icône H près de l'horloge › Changer de PC › 2. Importer les données.\n\nNe faites plus de ventes sur l'ancien PC après l'export : elles ne seraient pas dans le fichier.`,
      buttons: ['Ouvrir le dossier', 'OK'],
    });
    if (answer.response === 0) shell.showItemInFolder(result.file);
  } catch (error) {
    progress.close();
    dialog.showErrorBox('Export impossible', error.message);
  }
}

/** New PC: replaces the data of this PC with the transfer file of the old PC. */
async function importTransfer() {
  const { canceled, filePaths } = await dialog.showOpenDialog({
    title: 'Importer les données de l\'ancien PC',
    properties: ['openFile'],
    filters: [{ name: 'Transfert H Dental POS', extensions: ['zip'] }],
  });
  if (canceled || !filePaths || !filePaths[0]) return;
  const confirm = await dialog.showMessageBox({
    type: 'warning',
    title: 'Remplacer les données de ce PC',
    message: 'Les données de ce PC vont être remplacées par celles du fichier.',
    detail: `Fichier : ${filePaths[0]}\n\nVentes, factures, stock, clients, utilisateurs, réglages et photos viendront de l'ancien PC. Les données actuelles de ce PC sont d'abord sauvegardées dans C:\\ProgramData\\H Dental POS\\backups.\n\nLes autres postes perdent la connexion pendant quelques minutes.`,
    buttons: ['Remplacer les données', 'Annuler'],
    defaultId: 1,
    cancelId: 1,
  });
  if (confirm.response !== 0) return;
  const progress = showProgress('Import des données…');
  try {
    const result = await services.importTransfer(filePaths[0], (text) => progress.set(text));
    progress.close();
    if (win) {
      win.loadURL(`${POS_URL}/dashboard`);
      showWindow();
    }
    await dialog.showMessageBox({
      type: 'info',
      title: 'Transfert terminé',
      message: 'Les données de l\'ancien PC sont maintenant sur ce PC.',
      detail: `Ancien PC : ${result.from}\nExport du ${new Date(result.created_at).toLocaleString('fr-FR')}\n\nConnectez-vous avec les mêmes comptes que sur l'ancien PC. Pensez à désinstaller ou à éteindre l'ancien PC : un seul POS doit synchroniser la boutique en ligne.`,
    });
  } catch (error) {
    progress.close();
    dialog.showErrorBox('Import impossible', `${error.message}\n\nJournaux : ${path.join(DATA, 'logs')}`);
  }
}

/** Small window showing the step in progress (export / import / clock). */
function showProgress(text) {
  const box = new BrowserWindow({
    width: 460,
    height: 300,
    frame: false,
    resizable: false,
    alwaysOnTop: true,
    center: true,
    backgroundColor: EDITION.splash,
    icon: icon(EDITION.icon),
    webPreferences: { contextIsolation: true },
  });
  box.loadFile(path.join(__dirname, 'splash.html'));
  const set = (value) => {
    if (!box.isDestroyed()) box.webContents.executeJavaScript(`window.setStatus && window.setStatus(${JSON.stringify(value)})`).catch(() => {});
  };
  box.webContents.once('did-finish-load', () => set(text));
  return { set, close: () => !box.isDestroyed() && box.close() };
}

/**
 * Wrong date after a power cut (worn BIOS battery): documents would get wrong dates and numbers, and the
 * online shop refuses the connection. Checked before the POS starts and from the tray.
 */
async function checkClockNow(fromMenu = false) {
  const state = await services.checkClock();
  const format = (value) => (value ? new Date(value).toLocaleString('fr-FR', { dateStyle: 'full', timeStyle: 'short' }) : '—');
  if (state.ok) {
    if (fromMenu) {
      await dialog.showMessageBox({
        type: 'info',
        title: 'Date et heure',
        message: 'La date et l\'heure de ce PC sont correctes.',
        detail: `Horloge du PC : ${format(state.now)}${state.internet ? `\nHeure Internet : ${format(state.internet)}` : '\n(pas d\'Internet pour comparer)'}`,
      });
    }
    return true;
  }
  const reasons = {
    internet: 'L\'horloge de ce PC ne correspond pas à l\'heure Internet.',
    behind: 'L\'horloge de ce PC est revenue en arrière (coupure de courant ?).',
    year: 'L\'année de ce PC est fausse.',
  };
  for (;;) {
    const current = await services.checkClock();
    if (current.ok) return true;
    const buttons = current.internet
      ? ['Mettre à l\'heure automatiquement', 'Ouvrir Date et heure de Windows', 'Réessayer', 'Continuer quand même']
      : ['Ouvrir Date et heure de Windows', 'Réessayer', 'Continuer quand même'];
    const answer = await dialog.showMessageBox({
      type: 'warning',
      title: 'Date et heure du PC à corriger',
      message: reasons[current.reason] || reasons.behind,
      detail: [
        `Horloge du PC : ${format(current.now)}`,
        current.internet ? `Heure Internet : ${format(current.internet)}` : null,
        current.last ? `Dernière utilisation du POS : ${format(current.last)}` : null,
        '',
        'Avec une date fausse, les factures, BL et ventes seraient datés et numérotés faux. Corrigez la date et l\'heure de Windows (activez « Régler l\'heure automatiquement »), puis réessayez.',
      ].filter((line) => line !== null).join('\n'),
      buttons,
      defaultId: 0,
      cancelId: buttons.length - 1,
      noLink: true,
    });
    const choice = buttons[answer.response];
    if (choice.startsWith('Mettre à l')) {
      await services.setClock(current.internet).catch((error) => dialog.showErrorBox('Mise à l\'heure impossible', `${error.message}\n\nAcceptez la demande d'autorisation de Windows, ou réglez l'heure dans Date et heure.`));
    } else if (choice.startsWith('Ouvrir')) {
      shell.openExternal('ms-settings:dateandtime');
      await new Promise((r) => setTimeout(r, 1500));
    } else if (choice === 'Continuer quand même') {
      services.log(`Horloge : démarrage malgré une date douteuse (${current.reason}, PC ${new Date(current.now).toISOString()}, dernière ${current.last ? new Date(current.last).toISOString() : '—'}, internet ${current.internet ? new Date(current.internet).toISOString() : '—'})`);
      return false;
    }
  }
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

  // The date is checked before the POS starts (wrong date after a power cut).
  if (!EDITION.virtual) await checkClockNow(false).catch((error) => services.log(`Horloge : ${error.message}`));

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
