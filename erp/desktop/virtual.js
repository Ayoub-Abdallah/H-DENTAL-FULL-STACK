/**
 * H Dental Virtuel — the red application of the staff.
 *
 * No database, PHP or server here: the app opens the POS of the main PC (http://<main PC>:8900) on its
 * « Édition virtuelle » pages. Every request carries « X-HDental-Edition: virtuel », so the POS shows the
 * virtual menu (factures and BL virtuels, products, stock, customers) and the staff land on their
 * documents. Virtual documents have their own numbering and never touch stock, sales or payments.
 *
 * The address of the main PC is asked once (with an automatic search on the local network) and kept in
 * %APPDATA%\H Dental Virtuel\serveur.json.
 */
'use strict';

const { app, BrowserWindow, Menu, Tray, dialog, ipcMain, nativeImage, session, shell } = require('electron');
const fs = require('fs');
const http = require('http');
const os = require('os');
const path = require('path');

const PORT = 8900;
const VERSION = require('./package.json').version;
const RED = '#d91c1c';

let win = null;
let setup = null;
let tray = null;

app.setName('H Dental Virtuel');
app.setAppUserModelId('dz.hdentalproducts.pos.virtuel');

if (!app.requestSingleInstanceLock()) {
  app.quit();
} else {
  app.on('second-instance', () => {
    const target = win || setup;
    if (target) {
      if (target.isMinimized()) target.restore();
      target.show();
      target.focus();
    }
  });
}

const icon = (name) => nativeImage.createFromPath(path.join(__dirname, 'assets', name));
const configFile = () => path.join(app.getPath('userData'), 'serveur.json');

function readServer() {
  try {
    return JSON.parse(fs.readFileSync(configFile(), 'utf8')).url || null;
  } catch {
    return null;
  }
}

function saveServer(url) {
  fs.mkdirSync(path.dirname(configFile()), { recursive: true });
  fs.writeFileSync(configFile(), JSON.stringify({ url, saved_at: new Date().toISOString() }, null, 2));
}

/** "192.168.1.20", "PC-CAISSE" or "http://192.168.1.20:8900/" → "http://192.168.1.20:8900". */
function normalize(input) {
  let value = String(input || '').trim();
  if (!value) return null;
  if (!/^https?:\/\//i.test(value)) value = `http://${value}`;
  try {
    const url = new URL(value);
    if (!url.port) url.port = String(PORT);
    return `${url.protocol}//${url.hostname}:${url.port}`;
  } catch {
    return null;
  }
}

/** The address answers with the sign-in page of H Dental POS. */
function probe(base, timeoutMs = 2500) {
  return new Promise((resolve) => {
    const req = http.get(`${base}/sign-in`, { timeout: timeoutMs }, (res) => {
      let body = '';
      res.on('data', (chunk) => {
        if (body.length < 200_000) body += chunk;
      });
      res.on('end', () => resolve(res.statusCode === 200 && /ns-login|sign-in-box|H Dental/i.test(body)));
    });
    req.on('timeout', () => req.destroy());
    req.on('error', () => resolve(false));
  });
}

/** Looks for the main PC on the local networks of this PC (port 8900), 40 addresses at a time. */
async function scan() {
  const candidates = [];
  for (const list of Object.values(os.networkInterfaces())) {
    for (const item of list || []) {
      if ((item.family !== 'IPv4' && item.family !== 4) || item.internal || item.address.startsWith('169.254.')) continue;
      const prefix = item.address.split('.').slice(0, 3).join('.');
      for (let i = 1; i < 255; i++) {
        const ip = `${prefix}.${i}`;
        if (ip !== item.address) candidates.push(`http://${ip}:${PORT}`);
      }
    }
  }
  const unique = [...new Set(candidates)];
  const found = [];
  for (let i = 0; i < unique.length; i += 40) {
    const batch = unique.slice(i, i + 40);
    const results = await Promise.all(batch.map((base) => probe(base, 900).then((ok) => (ok ? base : null))));
    found.push(...results.filter(Boolean));
  }
  return found;
}

function showSetup(message = '') {
  if (win) {
    const previous = win;
    win = null;
    previous.removeAllListeners('closed');
    previous.destroy();
  }
  if (setup && !setup.isDestroyed()) {
    setup.webContents.send('message', message);
    setup.show();
    return;
  }
  setup = new BrowserWindow({
    width: 560,
    height: 560,
    resizable: false,
    title: 'H Dental Virtuel — connexion au POS principal',
    icon: icon('icon-virtuel.png'),
    backgroundColor: '#3b0a0a',
    autoHideMenuBar: true,
    webPreferences: { contextIsolation: true, preload: path.join(__dirname, 'virtual-preload.js') },
  });
  setup.removeMenu();
  setup.loadFile(path.join(__dirname, 'virtual-setup.html'), { query: { current: readServer() || '', message } });
  setup.on('closed', () => {
    setup = null;
    if (!win) app.quit();
  });
}

const CSS = `
  body::after {
    content: 'ÉDITION VIRTUELLE · sans effet sur le stock';
    position: fixed; top: 0; left: 50%; transform: translateX(-50%); z-index: 2147483000;
    background: ${RED}; color: #fff; font: 700 11px/1 "Segoe UI", system-ui, sans-serif; letter-spacing: .06em;
    padding: 5px 14px 6px; border-radius: 0 0 10px 10px; box-shadow: 0 4px 14px rgba(217, 28, 28, .35); pointer-events: none;
  }
  html { border-top: 4px solid ${RED}; }
  .hd-aside { box-shadow: inset 4px 0 0 ${RED}; }
  .hd-aside .hd-brand-text, .hd-aside .hd-brand-text * { color: ${RED} !important; }
  #aside-menu .is-active > a.ns-aside-menu, #aside-menu a.toggled.ns-aside-menu { background: ${RED} !important; color: #fff !important; box-shadow: 0 8px 18px rgba(217, 28, 28, .28) !important; }
  #aside-menu a.ns-aside-submenu.active { color: ${RED} !important; background: #fdecec !important; }
  .hd-btn.primary { background: ${RED} !important; border-color: ${RED} !important; }
`;

function openPos(base) {
  if (setup && !setup.isDestroyed()) {
    setup.removeAllListeners('closed');
    setup.close();
    setup = null;
  }

  const ses = session.defaultSession;
  if (!/HDentalVirtuel\//.test(ses.getUserAgent())) ses.setUserAgent(`${ses.getUserAgent()} HDentalVirtuel/${VERSION}`);
  // Every request to the main POS says it comes from the virtual edition (menu, landing page).
  ses.webRequest.onBeforeSendHeaders({ urls: ['http://*/*', 'https://*/*'] }, (details, callback) => {
    if (details.url.startsWith(base)) details.requestHeaders['X-HDental-Edition'] = 'virtuel';
    callback({ requestHeaders: details.requestHeaders });
  });

  win = new BrowserWindow({
    width: 1400,
    height: 900,
    minWidth: 1024,
    minHeight: 680,
    show: false,
    title: `H Dental Virtuel — ${base}`,
    icon: icon('icon-virtuel.png'),
    backgroundColor: '#fff6f6',
    autoHideMenuBar: true,
    webPreferences: { contextIsolation: true, spellcheck: false },
  });
  win.removeMenu();
  win.maximize();

  win.webContents.on('did-finish-load', () => {
    win.webContents.insertCSS(CSS).catch(() => {});
    win.setTitle(`H Dental Virtuel — ${win.webContents.getTitle() || base}`);
  });
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (url.startsWith(base)) {
      return { action: 'allow', overrideBrowserWindowOptions: { autoHideMenuBar: true, icon: icon('icon-virtuel.png'), width: 1000, height: 800 } };
    }
    shell.openExternal(url);
    return { action: 'deny' };
  });
  win.webContents.on('will-navigate', (event, url) => {
    if (!url.startsWith(base)) {
      event.preventDefault();
      shell.openExternal(url);
    }
  });
  win.webContents.on('did-fail-load', (_event, code, description, url, isMainFrame) => {
    if (isMainFrame && code !== -3) showUnreachable(base, description);
  });
  win.on('closed', () => {
    win = null;
    if (!setup) app.quit();
  });

  win.loadURL(`${base}/dashboard/virtuel`);
  win.once('ready-to-show', () => win && win.show());
  createTray(base);
}

async function showUnreachable(base, detail = '') {
  const answer = await dialog.showMessageBox(win || undefined, {
    type: 'warning',
    title: 'POS principal injoignable',
    message: `Le POS principal ne répond pas (${base}).`,
    detail: `Vérifiez que le PC principal est allumé, que H Dental POS y fonctionne (icône H près de l'horloge) et que ce PC est sur le même réseau.${detail ? `\n\n${detail}` : ''}`,
    buttons: ['Réessayer', 'Changer l\'adresse du POS', 'Quitter'],
    defaultId: 0,
    cancelId: 2,
    noLink: true,
  });
  if (answer.response === 0) {
    if (win) win.loadURL(`${base}/dashboard/virtuel`);
    else start();
  } else if (answer.response === 1) {
    showSetup();
  } else {
    app.quit();
  }
}

function createTray(base) {
  if (tray && !tray.isDestroyed()) tray.destroy();
  tray = new Tray(icon('tray-virtuel.png'));
  tray.setToolTip(`H Dental Virtuel — ${base}`);
  tray.on('click', () => win && win.show());
  tray.setContextMenu(
    Menu.buildFromTemplate([
      { label: 'Ouvrir H Dental Virtuel', click: () => win && win.show() },
      { label: 'Recharger', click: () => win && win.loadURL(`${base}/dashboard/virtuel`) },
      { label: `POS principal : ${base}`, enabled: false },
      { label: 'Changer l\'adresse du POS principal…', click: () => showSetup() },
      { type: 'separator' },
      { label: 'Quitter', click: () => app.quit() },
    ]),
  );
}

async function start() {
  const base = readServer();
  if (!base) return showSetup();
  if (await probe(base, 5000)) return openPos(base);
  showUnreachable(base);
}

ipcMain.handle('virtuel:scan', () => scan());
ipcMain.handle('virtuel:connect', async (_event, input) => {
  const base = normalize(input);
  if (!base) return { ok: false, message: 'Adresse invalide. Exemple : 192.168.1.20' };
  if (!(await probe(base, 5000))) {
    return { ok: false, message: `Aucun H Dental POS ne répond sur ${base}. Vérifiez l'adresse (icône H près de l'horloge du PC principal › Adresse pour les autres postes).` };
  }
  saveServer(base);
  setTimeout(() => openPos(base), 50);
  return { ok: true, url: base };
});

app.on('window-all-closed', () => app.quit());
app.whenReady().then(start);
