/**
 * H Dental POS — local services of the Windows application.
 *
 * Everything runs on the PC where the POS is installed:
 *   MariaDB  127.0.0.1:3307            database (data in ProgramData, kept on updates and uninstall)
 *   php-cgi  127.0.0.1:9101…9104       PHP workers (restarted automatically)
 *   nginx    0.0.0.0:8900              the POS, for this PC and the other PCs of the shop network
 *   schedule every minute              online shop / assistant synchronisation (php artisan schedule:run)
 *
 * First launch: the database is created and filled with the data shipped in the installer
 * (bundle/seed), the uploaded files are copied and the configuration (.env) is written.
 */
'use strict';

const { spawn, spawnSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const http = require('http');
const net = require('net');
const os = require('os');
const path = require('path');

const HTTP_PORT = 8900;
const DB_PORT = 3307;
const PHP_PORTS = [9101, 9102, 9103, 9104];

class Services {
  /**
   * @param {{ resources: string, data: string, onStatus?: (text: string) => void }} options
   */
  constructor({ resources, data, onStatus }) {
    this.res = resources;
    this.data = data;
    this.onStatus = onStatus || (() => {});
    this.children = new Map();
    this.stopping = false;
    this.scheduleTimer = null;
    this.scheduleRunning = false;

    this.php = path.join(this.res, 'php');
    this.phpExe = path.join(this.php, 'php.exe');
    this.phpCgi = path.join(this.php, 'php-cgi.exe');
    this.phpIni = path.join(this.data, 'php', 'php.ini');
    this.maria = path.join(this.res, 'mariadb', 'bin');
    this.nginxDir = path.join(this.res, 'nginx');
    this.pos = path.join(this.res, 'pos');
    this.seed = path.join(this.res, 'seed');
    this.vcRedist = path.join(this.res, 'vcredist', 'vc_redist.x64.exe');

    this.dbData = path.join(this.data, 'mysql');
    this.storage = path.join(this.data, 'storage');
    this.envFile = path.join(this.data, 'pos.env');
    this.secretsFile = path.join(this.data, 'secrets.json');
    this.logDir = path.join(this.data, 'logs');
    this.nginxPrefix = path.join(this.data, 'nginx');
  }

  // ---------- helpers ----------

  log(message) {
    const line = `[${new Date().toISOString()}] ${message}\n`;
    try {
      fs.mkdirSync(this.logDir, { recursive: true });
      fs.appendFileSync(path.join(this.logDir, 'desktop.log'), line);
    } catch {
      // logging must never stop the POS
    }
  }

  status(text) {
    this.log(text);
    this.onStatus(text);
  }

  env(extra = {}) {
    return {
      ...process.env,
      PATH: `${this.php};${this.maria};${process.env.PATH || ''}`,
      PHPRC: path.dirname(this.phpIni),
      LARAVEL_STORAGE_PATH: this.storage,
      ...extra,
    };
  }

  secrets() {
    return JSON.parse(fs.readFileSync(this.secretsFile, 'utf8'));
  }

  waitForPort(port, host = '127.0.0.1', timeoutMs = 60_000) {
    const started = Date.now();
    return new Promise((resolve, reject) => {
      const attempt = () => {
        const socket = net.connect(port, host);
        socket.once('connect', () => {
          socket.destroy();
          resolve();
        });
        socket.once('error', () => {
          socket.destroy();
          if (Date.now() - started > timeoutMs) reject(new Error(`Le service du port ${port} ne démarre pas.`));
          else setTimeout(attempt, 400);
        });
      };
      attempt();
    });
  }

  portInUse(port) {
    return new Promise((resolve) => {
      const server = net.createServer();
      server.once('error', () => resolve(true));
      server.once('listening', () => server.close(() => resolve(false)));
      server.listen(port, '0.0.0.0');
    });
  }

  httpGet(url, timeoutMs = 15_000) {
    return new Promise((resolve, reject) => {
      const req = http.get(url, { timeout: timeoutMs }, (res) => {
        let body = '';
        res.on('data', (chunk) => (body += chunk));
        res.on('end', () => resolve({ status: res.statusCode, body }));
      });
      req.on('timeout', () => req.destroy(new Error('timeout')));
      req.on('error', reject);
    });
  }

  /** Runs a command to completion (used for setup steps, migrations, backups). */
  run(command, args, { input, cwd, timeoutMs = 10 * 60_000, env } = {}) {
    return new Promise((resolve, reject) => {
      const child = spawn(command, args, { cwd: cwd || this.pos, env: env || this.env(), windowsHide: true });
      let out = '';
      let err = '';
      const timer = setTimeout(() => child.kill(), timeoutMs);
      child.stdout.on('data', (d) => (out += d));
      child.stderr.on('data', (d) => (err += d));
      child.on('error', (e) => {
        clearTimeout(timer);
        reject(e);
      });
      child.on('close', (code) => {
        clearTimeout(timer);
        if (code === 0) resolve(out);
        else reject(new Error(`${path.basename(command)} ${args.slice(0, 2).join(' ')} → code ${code}: ${(err || out).slice(-800)}`));
      });
      if (input) {
        if (typeof input === 'string' && fs.existsSync(input)) fs.createReadStream(input).pipe(child.stdin);
        else child.stdin.end(input);
      } else {
        child.stdin.end();
      }
    });
  }

  artisan(args, options = {}) {
    return this.run(this.phpExe, ['artisan', ...args], options);
  }

  /**
   * Long-running process, restarted when it stops unexpectedly. A process that keeps stopping right
   * after its start (missing runtime, antivirus, port taken) is restarted less and less often
   * (up to every 30 s) instead of every second, and logged with the end of its output.
   */
  keep(name, command, args, options = {}, failures = 0) {
    if (this.stopping) return;
    const logStream = fs.createWriteStream(path.join(this.logDir, `${name}.log`), { flags: 'a' });
    const child = spawn(command, args, { cwd: options.cwd || this.pos, env: options.env || this.env(), windowsHide: true });
    const startedAt = Date.now();
    let tail = '';
    const collect = (d) => {
      tail = (tail + d).slice(-400);
    };
    child.stdout.on('data', collect);
    child.stderr.on('data', collect);
    child.stdout.pipe(logStream);
    child.stderr.pipe(logStream);
    this.children.set(name, child);
    child.on('error', (error) => this.log(`${name} : ${error.message}`));
    // "close" (not "exit"): the output is read to the end, so the log shows why it stopped.
    child.on('close', (code) => {
      if (this.children.get(name) === child) this.children.delete(name);
      if (this.stopping || (this.paused && name.startsWith('php-'))) return;
      // php-cgi stops normally after PHP_FCGI_MAX_REQUESTS requests: only quick stops count as failures.
      const failed = Date.now() - startedAt < 10_000 ? failures + 1 : 0;
      const delay = failed ? Math.min(30_000, 1000 * 2 ** (failed - 1)) : 1000;
      if (failed <= 3 || failed % 20 === 0) {
        const detail = failed && tail.trim() ? ` — ${tail.trim().replace(/\s+/g, ' ')}` : '';
        this.log(`${name} s'est arrêté (code ${code}), redémarrage dans ${Math.round(delay / 1000)} s…${detail}`);
      }
      setTimeout(() => this.keep(name, command, args, options, failed), delay);
    });
    return child;
  }

  /** Resolves when the process has exited, or after timeoutMs. */
  waitExit(child, timeoutMs) {
    if (!child || child.exitCode !== null || child.signalCode !== null) return Promise.resolve(true);
    return new Promise((resolve) => {
      const timer = setTimeout(() => resolve(false), timeoutMs);
      child.once('exit', () => {
        clearTimeout(timer);
        resolve(true);
      });
    });
  }

  // ---------- first launch ----------

  isInstalled() {
    return fs.existsSync(path.join(this.dbData, 'nexopos')) && fs.existsSync(this.envFile) && fs.existsSync(this.secretsFile);
  }

  copyDir(from, to) {
    if (!fs.existsSync(from)) return;
    fs.mkdirSync(to, { recursive: true });
    for (const entry of fs.readdirSync(from, { withFileTypes: true })) {
      const source = path.join(from, entry.name);
      const target = path.join(to, entry.name);
      if (entry.isDirectory()) this.copyDir(source, target);
      else if (!fs.existsSync(target)) fs.copyFileSync(source, target);
    }
  }

  prepareFolders() {
    for (const dir of [
      this.data,
      this.logDir,
      path.join(this.data, 'cache'),
      path.join(this.data, 'php'),
      path.join(this.data, 'tmp'),
      path.join(this.data, 'backups'),
      path.join(this.nginxPrefix, 'logs'),
      path.join(this.nginxPrefix, 'temp'),
      path.join(this.storage, 'app', 'public'),
      path.join(this.storage, 'framework', 'cache', 'data'),
      path.join(this.storage, 'framework', 'sessions'),
      path.join(this.storage, 'framework', 'views'),
      path.join(this.storage, 'logs'),
      path.join(this.storage, 'fonts'),
    ]) {
      fs.mkdirSync(dir, { recursive: true });
    }
    this.writeTemplate('php.ini', this.phpIni);
  }

  writeTemplate(name, target) {
    const template = fs.readFileSync(path.join(__dirname, 'templates', name), 'utf8');
    const slash = (p) => p.replace(/\\/g, '/');
    const content = template
      .replace(/%RES%/g, slash(this.res))
      .replace(/%DATA%/g, slash(this.data))
      .replace(/%HTTP_PORT%/g, String(HTTP_PORT))
      .replace(/%PHP_UPSTREAMS%/g, PHP_PORTS.map((p) => `server 127.0.0.1:${p};`).join(' '));
    fs.writeFileSync(target, content);
  }

  async firstLaunch() {
    this.status('Première installation : création de la base de données…');
    const rootPassword = crypto.randomBytes(18).toString('base64url');
    const dbPassword = crypto.randomBytes(18).toString('base64url');

    if (fs.existsSync(this.dbData)) fs.rmSync(this.dbData, { recursive: true, force: true });
    await this.run(path.join(this.maria, 'mariadb-install-db.exe'), [
      `--datadir=${this.dbData}`,
      `--password=${rootPassword}`,
      `--port=${DB_PORT}`,
    ]);
    fs.writeFileSync(this.secretsFile, JSON.stringify({ rootPassword, dbPassword }, null, 2));
    await this.startDatabase();

    const sql = [
      'CREATE DATABASE IF NOT EXISTS nexopos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;',
      `CREATE USER IF NOT EXISTS 'nexopos'@'localhost' IDENTIFIED BY '${dbPassword}';`,
      `CREATE USER IF NOT EXISTS 'nexopos'@'127.0.0.1' IDENTIFIED BY '${dbPassword}';`,
      "GRANT ALL PRIVILEGES ON nexopos.* TO 'nexopos'@'localhost';",
      "GRANT ALL PRIVILEGES ON nexopos.* TO 'nexopos'@'127.0.0.1';",
      'FLUSH PRIVILEGES;',
    ].join('\n');
    await this.run(path.join(this.maria, 'mariadb.exe'), ['-uroot', `-p${rootPassword}`, `-P${DB_PORT}`, '-h127.0.0.1'], { input: sql });

    this.status('Première installation : import des données H Dental…');
    const dump = path.join(this.seed, 'nexopos.sql');
    if (fs.existsSync(dump)) {
      await this.run(path.join(this.maria, 'mariadb.exe'), ['-uroot', `-p${rootPassword}`, `-P${DB_PORT}`, '-h127.0.0.1', '--default-character-set=utf8mb4', 'nexopos'], {
        input: dump,
      });
    }

    this.status('Première installation : photos et documents…');
    this.copyDir(path.join(this.seed, 'storage'), this.storage);

    this.writeEnv(dbPassword);
  }

  /** Configuration of the POS (kept in ProgramData, copied next to the code at every start). */
  writeEnv(dbPassword) {
    const shipped = fs.existsSync(path.join(this.seed, 'pos.env')) ? fs.readFileSync(path.join(this.seed, 'pos.env'), 'utf8') : '';
    const values = {};
    for (const line of shipped.split(/\r?\n/)) {
      const match = line.match(/^([A-Z0-9_]+)=(.*)$/);
      if (match) values[match[1]] = match[2];
    }
    Object.assign(values, {
      APP_NAME: values.APP_NAME || '"H Dental POS"',
      APP_ENV: 'production',
      APP_DEBUG: 'false',
      APP_URL: `http://localhost:${HTTP_PORT}`,
      LOG_CHANNEL: 'daily',
      DB_CONNECTION: 'mysql',
      DB_HOST: '127.0.0.1',
      DB_PORT: String(DB_PORT),
      DB_DATABASE: 'nexopos',
      DB_USERNAME: 'nexopos',
      DB_PASSWORD: dbPassword,
      BROADCAST_DRIVER: 'log',
      CACHE_DRIVER: 'file',
      CACHE_STORE: 'file',
      QUEUE_CONNECTION: 'sync',
      SESSION_DRIVER: 'file',
      SESSION_DOMAIN: '',
      // Any PC of the shop network opening http://<this-pc>:8900 stays signed in.
      SANCTUM_STATEFUL_DOMAINS: `localhost,localhost:${HTTP_PORT},127.0.0.1,127.0.0.1:${HTTP_PORT},*:${HTTP_PORT}`,
      TELESCOPE_ENABLED: 'false',
      // Paramètres › Connexion & réseau shows the addresses of this PC and the firewall state.
      HDENTAL_DESKTOP: 'true',
      HDENTAL_HTTP_PORT: String(HTTP_PORT),
    });
    delete values.HDENTAL_ADMIN_PASSWORD;
    if (!values.APP_KEY) values.APP_KEY = `base64:${crypto.randomBytes(32).toString('base64')}`;
    fs.writeFileSync(this.envFile, Object.entries(values).map(([k, v]) => `${k}=${v}`).join('\n') + '\n');
  }

  // ---------- services ----------

  isListening(port) {
    return this.waitForPort(port, '127.0.0.1', 300).then(
      () => true,
      () => false,
    );
  }

  async startDatabase() {
    if (this.children.has('mariadb')) return;
    // A database left running by a previous session (crash, forced stop) is reused as is.
    if (await this.isListening(DB_PORT)) return;
    this.keep('mariadb', path.join(this.maria, 'mariadbd.exe'), [
      `--datadir=${this.dbData}`,
      `--port=${DB_PORT}`,
      '--bind-address=127.0.0.1',
      '--character-set-server=utf8mb4',
      '--collation-server=utf8mb4_unicode_ci',
      '--max-connections=200',
      '--innodb-buffer-pool-size=256M',
      '--console',
    ]);
    await this.waitForPort(DB_PORT, '127.0.0.1', 90_000);
  }

  startPhp() {
    for (const port of PHP_PORTS) {
      // php-cgi exits after PHP_FCGI_MAX_REQUESTS requests: keep() starts a fresh one.
      this.keep(`php-${port}`, this.phpCgi, ['-b', `127.0.0.1:${port}`, '-c', this.phpIni], { env: this.env({ PHP_FCGI_MAX_REQUESTS: '2000' }) });
    }
  }

  async startWeb() {
    this.writeTemplate('nginx.conf', path.join(this.nginxPrefix, 'nginx.conf'));
    spawnSync(path.join(this.nginxDir, 'nginx.exe'), ['-p', `${this.nginxPrefix}/`, '-s', 'quit'], { windowsHide: true });
    this.keep('nginx', path.join(this.nginxDir, 'nginx.exe'), ['-p', `${this.nginxPrefix}/`, '-c', 'nginx.conf'], { cwd: this.nginxPrefix });
    await this.waitForPort(HTTP_PORT, '127.0.0.1', 30_000);
  }

  async start() {
    this.stopping = false;
    this.prepareFolders();

    if (await this.portInUse(HTTP_PORT)) {
      // Another copy of the POS may already be serving: the window simply connects to it.
      const page = await this.httpGet(`http://127.0.0.1:${HTTP_PORT}/sign-in`).catch(() => null);
      if (page && page.status === 200) {
        this.status('Le POS fonctionne déjà sur ce PC.');
        this.external = true;
        return;
      }
      throw new Error(`Le port ${HTTP_PORT} est déjà utilisé par un autre programme. Fermez-le puis relancez H Dental POS.`);
    }

    await this.checkPhp();

    if (!this.isInstalled()) await this.firstLaunch();

    this.status('Démarrage de la base de données…');
    await this.startDatabase();

    // Installations made before these settings existed get them too.
    this.ensureEnvValues({ HDENTAL_DESKTOP: 'true', HDENTAL_HTTP_PORT: String(HTTP_PORT) });
    fs.copyFileSync(this.envFile, path.join(this.pos, '.env'));

    this.status('Mise à jour du POS…');
    try {
      await this.artisan(['migrate', '--force']);
      await this.artisan(['migrate', '--force', '--path=database/migrations/update']);
    } catch (error) {
      this.log(`Migrations : ${error.message}`);
    }

    this.status('Démarrage du serveur…');
    this.startPhp();
    await this.startWeb();
    await this.waitForPage();

    this.startSchedule();
    await this.writeNetworkState();
    this.rememberClock();
    this.status('Prêt.');
  }

  /**
   * PHP must start before anything else. The usual failure on client PCs: an old Microsoft Visual C++
   * runtime in System32 ("VCRUNTIME140.dll 14.0 is not compatible with this PHP build linked with 14.44"),
   * which makes every PHP worker stop at once and nginx answer 502. The runtime DLLs are shipped next to
   * php.exe; if PHP still complains, the shipped redistributable is installed (administrator approval).
   */
  async checkPhp() {
    const probe = () =>
      this.run(this.phpExe, ['-c', this.phpIni, '-v'], { timeoutMs: 60_000 }).then(
        (out) => (/not compatible with this PHP build/i.test(out) ? out : null),
        (error) => error.message,
      );
    let problem = await probe();
    if (!problem) return;
    this.log(`PHP ne démarre pas : ${problem}`);

    const runtime = /VCRUNTIME|not compatible with this PHP build|code 3221225781|code -1073741515/i.test(problem);
    if (runtime && process.platform === 'win32' && fs.existsSync(this.vcRedist)) {
      this.status('Installation de Microsoft Visual C++ (nécessaire au POS)…');
      const command = `Start-Process -FilePath '${this.vcRedist.replace(/'/g, "''")}' -ArgumentList '/install','/quiet','/norestart' -Verb RunAs -Wait`;
      await this.run('powershell', ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', command], { timeoutMs: 10 * 60_000 }).catch((error) =>
        this.log(`Visual C++ : ${error.message}`),
      );
      problem = await probe();
      if (!problem) {
        this.log('Visual C++ installé, PHP démarre.');
        return;
      }
    }

    throw new Error(
      runtime
        ? 'PHP ne peut pas démarrer : Microsoft Visual C++ 2015-2022 (x64) est trop ancien sur ce PC.\n' +
            'Installez la dernière version depuis https://aka.ms/vs/17/release/vc_redist.x64.exe puis relancez H Dental POS.'
        : `PHP ne peut pas démarrer (antivirus ?). Autorisez le dossier C:\\Program Files\\H Dental POS.\n${problem.slice(0, 300)}`,
    );
  }

  /** Adds or replaces values in the POS configuration kept in ProgramData. */
  ensureEnvValues(values) {
    if (!fs.existsSync(this.envFile)) return;
    const lines = fs.readFileSync(this.envFile, 'utf8').split(/\r?\n/).filter((line) => line !== '');
    for (const [key, value] of Object.entries(values)) {
      const index = lines.findIndex((line) => line.startsWith(`${key}=`));
      if (index >= 0) lines[index] = `${key}=${value}`;
      else lines.push(`${key}=${value}`);
    }
    fs.writeFileSync(this.envFile, lines.join('\n') + '\n');
  }

  /** "ok" when the Windows firewall lets the other PCs of the network reach the POS, "missing" otherwise. */
  async firewallState() {
    if (process.platform !== 'win32') return 'unknown';
    try {
      await this.run('netsh', ['advfirewall', 'firewall', 'show', 'rule', 'name=H Dental POS'], { timeoutMs: 15_000 });
      return 'ok';
    } catch {
      return 'missing';
    }
  }

  /**
   * Re-creates the firewall rule (TCP ${HTTP_PORT}, local network only). Windows asks the user for the
   * administrator approval.
   */
  async openFirewall() {
    if (process.platform !== 'win32') return 'unknown';
    const script = [
      'netsh advfirewall firewall delete rule name="H Dental POS" | Out-Null',
      `netsh advfirewall firewall add rule name="H Dental POS" dir=in action=allow protocol=TCP localport=${HTTP_PORT} remoteip=localsubnet profile=any | Out-Null`,
    ].join('; ');
    const encoded = Buffer.from(script, 'utf16le').toString('base64');
    await this.run('powershell', [
      '-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command',
      `Start-Process powershell -Verb RunAs -WindowStyle Hidden -Wait -ArgumentList '-NoProfile','-EncodedCommand','${encoded}'`,
    ], { timeoutMs: 120_000 });
    const state = await this.firewallState();
    await this.writeNetworkState(state);
    return state;
  }

  /**
   * Addresses of this PC and firewall state, read by Paramètres › Connexion & réseau
   * (written at start and every minute: addresses change when the network changes).
   */
  async writeNetworkState(firewall = null) {
    try {
      const state = {
        hostname: os.hostname(),
        port: HTTP_PORT,
        addresses: this.networkAddresses(),
        lan: this.lanAddress(),
        firewall: firewall || (await this.firewallState()),
        checked_at: new Date().toISOString(),
      };
      fs.writeFileSync(path.join(this.data, 'network.json'), JSON.stringify(state, null, 2));
      this.networkState = state;
      return state;
    } catch (error) {
      this.log(`État réseau : ${error.message}`);
      return null;
    }
  }

  async waitForPage(timeoutMs = 90_000) {
    const started = Date.now();
    for (;;) {
      const page = await this.httpGet(`http://127.0.0.1:${HTTP_PORT}/sign-in`).catch(() => null);
      // 200 = sign-in page; 302 = NexoPOS setup wizard (installation without shipped data).
      if (page && (page.status === 200 || page.status === 302)) return page;
      if (Date.now() - started > timeoutMs) {
        this.log(`Dernière réponse de /sign-in : ${page ? `${page.status} ${page.body.slice(0, 1500)}` : 'aucune'}`);
        if (page && page.status === 502) {
          throw new Error('PHP ne répond pas (erreur 502). Consultez logs\\php-9101.log et logs\\desktop.log dans C:\\ProgramData\\H Dental POS.');
        }
        throw new Error('Le POS ne répond pas. Consultez les journaux dans C:\\ProgramData\\H Dental POS\\logs.');
      }
      await new Promise((r) => setTimeout(r, 700));
    }
  }

  /** Online shop and assistant synchronisation, every minute. */
  startSchedule() {
    clearInterval(this.scheduleTimer);
    const tick = async () => {
      if (this.scheduleRunning || this.stopping) return;
      this.scheduleRunning = true;
      try {
        await this.artisan(['schedule:run'], { timeoutMs: 5 * 60_000 });
      } catch (error) {
        this.log(`Synchronisation : ${error.message}`);
      }
      try {
        await this.writeNetworkState();
        this.rememberClock();
      } finally {
        this.scheduleRunning = false;
      }
    };
    setTimeout(tick, 5_000);
    this.scheduleTimer = setInterval(tick, 60_000);
  }

  async stop() {
    this.stopping = true;
    clearInterval(this.scheduleTimer);
    if (this.external) return;
    spawnSync(path.join(this.nginxDir, 'nginx.exe'), ['-p', `${this.nginxPrefix}/`, '-s', 'quit'], { windowsHide: true });
    for (const [name, child] of this.children) {
      if (name.startsWith('php-') || name === 'nginx') child.kill();
    }
    const mariadb = this.children.get('mariadb');
    if (mariadb && fs.existsSync(this.secretsFile)) {
      spawnSync(path.join(this.maria, 'mariadb-admin.exe'), ['-uroot', `-p${this.secrets().rootPassword}`, `-P${DB_PORT}`, '-h127.0.0.1', 'shutdown'], {
        windowsHide: true,
        timeout: 30_000,
      });
      // Let MariaDB finish writing its files: killing it during the shutdown makes it run a crash
      // recovery at the next start ("Starting crash recovery from checkpoint" in mariadb.log).
      if (!(await this.waitExit(mariadb, 60_000))) this.log('MariaDB ne s\'est pas arrêté en 60 s : arrêt forcé.');
    }
    for (const child of this.children.values()) child.kill();
    this.children.clear();
  }

  // ---------- tools ----------

  /** Full database backup (SQL) into the user's Documents. */
  async backup(targetDir) {
    fs.mkdirSync(targetDir, { recursive: true });
    const stamp = new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '').replace(/^(\d{8})(\d{4})$/, '$1-$2');
    const file = path.join(targetDir, `H-Dental-POS-sauvegarde-${stamp}.sql`);
    const out = await this.run(path.join(this.maria, 'mariadb-dump.exe'), [
      '-uroot',
      `-p${this.secrets().rootPassword}`,
      `-P${DB_PORT}`,
      '-h127.0.0.1',
      '--single-transaction',
      '--routines',
      '--default-character-set=utf8mb4',
      'nexopos',
    ]);
    fs.writeFileSync(file, out);
    return file;
  }

  // ---------- moving to another PC ----------

  /** Windows 10/11 ship bsdtar, which writes and reads .zip archives. */
  tarExe() {
    const system = path.join(process.env.SystemRoot || 'C:\\Windows', 'System32', 'tar.exe');
    return fs.existsSync(system) ? system : 'tar';
  }

  appVersion() {
    try {
      return require('./package.json').version;
    } catch {
      return '0.0.0';
    }
  }

  /**
   * One file holding everything the POS needs on another PC: the whole database (sales, invoices, stock,
   * customers, users, settings, saved keys), the photos and documents, and the configuration with the
   * APP_KEY that decrypts the saved keys (shop link, Gemini, WhatsApp).
   */
  async exportTransfer(targetFile, onStatus = () => {}) {
    const work = path.join(this.data, 'tmp', `transfert-${Date.now()}`);
    fs.mkdirSync(work, { recursive: true });
    try {
      onStatus('Export de la base de données…');
      await this.run(path.join(this.maria, 'mariadb-dump.exe'), [
        '-uroot',
        `-p${this.secrets().rootPassword}`,
        `-P${DB_PORT}`,
        '-h127.0.0.1',
        '--single-transaction',
        '--routines',
        '--triggers',
        '--hex-blob',
        '--default-character-set=utf8mb4',
        `--result-file=${path.join(work, 'nexopos.sql')}`,
        'nexopos',
      ], { timeoutMs: 30 * 60_000 });

      onStatus('Copie des photos et documents…');
      this.copyDir(path.join(this.storage, 'app'), path.join(work, 'storage', 'app'));

      const env = fs.readFileSync(this.envFile, 'utf8')
        .split(/\r?\n/)
        .filter((line) => line && !/^(DB_[A-Z_]+|APP_URL|SESSION_DOMAIN)=/.test(line))
        .join('\n');
      fs.writeFileSync(path.join(work, 'pos.env'), env + '\n');
      fs.writeFileSync(path.join(work, 'manifest.json'), JSON.stringify({
        type: 'hdental-pos-transfer',
        version: this.appVersion(),
        created_at: new Date().toISOString(),
        from: os.hostname(),
      }, null, 2));

      onStatus('Création du fichier de transfert…');
      if (fs.existsSync(targetFile)) fs.rmSync(targetFile, { force: true });
      await this.run(this.tarExe(), ['-a', '-c', '-f', targetFile, '-C', work, '.'], { cwd: work, timeoutMs: 60 * 60_000 });
      const size = fs.statSync(targetFile).size;
      this.log(`Transfert exporté : ${targetFile} (${Math.round(size / 1024 / 1024)} Mo)`);
      return { file: targetFile, size };
    } finally {
      fs.rmSync(work, { recursive: true, force: true });
    }
  }

  /**
   * Replaces the data of this PC with the content of a transfer file made on the old PC. The current
   * database is saved first (ProgramData\H Dental POS\backups) and the current photos are kept aside.
   */
  async importTransfer(sourceFile, onStatus = () => {}) {
    const work = path.join(this.data, 'tmp', `restauration-${Date.now()}`);
    const stamp = new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '');
    fs.mkdirSync(work, { recursive: true });
    try {
      onStatus('Lecture du fichier de transfert…');
      await this.run(this.tarExe(), ['-x', '-f', sourceFile, '-C', work], { cwd: work, timeoutMs: 60 * 60_000 });
      const manifestFile = path.join(work, 'manifest.json');
      const dump = path.join(work, 'nexopos.sql');
      if (!fs.existsSync(manifestFile) || !fs.existsSync(dump)) {
        throw new Error("Ce fichier n'est pas un transfert H Dental POS (manifest.json ou nexopos.sql manquant).");
      }
      const manifest = JSON.parse(fs.readFileSync(manifestFile, 'utf8'));
      if (manifest.type !== 'hdental-pos-transfer') throw new Error("Ce fichier n'est pas un transfert H Dental POS.");
      if (this.compareVersions(manifest.version, this.appVersion()) > 0) {
        throw new Error(`Ce transfert vient de H Dental POS ${manifest.version}, plus récent que la version installée ici (${this.appVersion()}). Installez d'abord la même version ou une plus récente.`);
      }

      onStatus('Sauvegarde des données actuelles de ce PC…');
      const safety = await this.backup(path.join(this.data, 'backups')).catch((error) => {
        this.log(`Sauvegarde avant transfert : ${error.message}`);
        return null;
      });

      onStatus('Arrêt du POS pendant le transfert…');
      this.paused = true;
      clearInterval(this.scheduleTimer);
      for (const [name, child] of this.children) {
        if (name.startsWith('php-')) child.kill();
      }
      await new Promise((r) => setTimeout(r, 1500));

      try {
        onStatus('Import de la base de données…');
        const { rootPassword, dbPassword } = this.secrets();
        const mysql = path.join(this.maria, 'mariadb.exe');
        const root = ['-uroot', `-p${rootPassword}`, `-P${DB_PORT}`, '-h127.0.0.1'];
        await this.run(mysql, root, {
          input: [
            'DROP DATABASE IF EXISTS nexopos;',
            'CREATE DATABASE nexopos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;',
            `CREATE USER IF NOT EXISTS 'nexopos'@'localhost' IDENTIFIED BY '${dbPassword}';`,
            `CREATE USER IF NOT EXISTS 'nexopos'@'127.0.0.1' IDENTIFIED BY '${dbPassword}';`,
            "GRANT ALL PRIVILEGES ON nexopos.* TO 'nexopos'@'localhost';",
            "GRANT ALL PRIVILEGES ON nexopos.* TO 'nexopos'@'127.0.0.1';",
            'FLUSH PRIVILEGES;',
          ].join('\n'),
        });
        await this.run(mysql, [...root, '--default-character-set=utf8mb4', '--max-allowed-packet=512M', 'nexopos'], { input: dump, timeoutMs: 60 * 60_000 });

        onStatus('Copie des photos et documents…');
        const currentApp = path.join(this.storage, 'app');
        if (fs.existsSync(currentApp)) {
          fs.renameSync(currentApp, path.join(this.storage, `app-avant-transfert-${stamp}`));
        }
        this.copyDir(path.join(work, 'storage', 'app'), currentApp);
        fs.mkdirSync(path.join(currentApp, 'public'), { recursive: true });

        onStatus('Configuration…');
        const imported = {};
        const transferredEnv = path.join(work, 'pos.env');
        if (fs.existsSync(transferredEnv)) {
          for (const line of fs.readFileSync(transferredEnv, 'utf8').split(/\r?\n/)) {
            const match = line.match(/^([A-Z0-9_]+)=(.*)$/);
            if (match && !/^(DB_|APP_URL$|SESSION_DOMAIN$|HDENTAL_DESKTOP$|HDENTAL_HTTP_PORT$|SANCTUM_)/.test(match[1])) imported[match[1]] = match[2];
          }
        }
        this.ensureEnvValues(imported);
        fs.copyFileSync(this.envFile, path.join(this.pos, '.env'));
        for (const dir of ['views', 'cache/data', 'sessions']) {
          const target = path.join(this.storage, 'framework', dir);
          fs.rmSync(target, { recursive: true, force: true });
          fs.mkdirSync(target, { recursive: true });
        }

        onStatus('Mise à jour de la base de données…');
        await this.artisan(['migrate', '--force']).catch((error) => this.log(`Migrations : ${error.message}`));
        await this.artisan(['migrate', '--force', '--path=database/migrations/update']).catch((error) => this.log(`Migrations : ${error.message}`));
      } finally {
        this.paused = false;
        this.startPhp();
        this.startSchedule();
      }

      onStatus('Redémarrage du POS…');
      await this.waitForPage();
      this.log(`Transfert importé depuis ${manifest.from} (${manifest.created_at}), sauvegarde préalable : ${safety || 'aucune'}`);
      return { from: manifest.from, created_at: manifest.created_at, safety };
    } finally {
      fs.rmSync(work, { recursive: true, force: true });
    }
  }

  compareVersions(a, b) {
    const pa = String(a || '0').split('.').map(Number);
    const pb = String(b || '0').split('.').map(Number);
    for (let i = 0; i < 3; i++) {
      if ((pa[i] || 0) !== (pb[i] || 0)) return (pa[i] || 0) > (pb[i] || 0) ? 1 : -1;
    }
    return 0;
  }

  // ---------- clock ----------

  /**
   * After a power cut, a PC with a worn BIOS battery restarts with a wrong date (often years back). Documents
   * would get wrong dates and numbers (FAC-2015-…) and the online shop refuses the connection. The last
   * time the POS was running is kept in clock.json; a clock behind it, or far from the internet time, is
   * reported before the POS starts.
   */
  clockFile() {
    return path.join(this.data, 'clock.json');
  }

  rememberClock() {
    try {
      const now = Date.now();
      const previous = this.lastClock();
      if (!previous || now > previous) fs.writeFileSync(this.clockFile(), JSON.stringify({ last_seen: new Date(now).toISOString() }));
    } catch {
      // not critical
    }
  }

  lastClock() {
    try {
      return Date.parse(JSON.parse(fs.readFileSync(this.clockFile(), 'utf8')).last_seen) || null;
    } catch {
      return null;
    }
  }

  /** Internet time from the Date header of well-known sites, asked at the same time (null without internet). */
  internetTime() {
    const https = require('https');
    const hosts = ['https://hdental-products.hdental-products.workers.dev/', 'https://www.google.com/', 'https://www.microsoft.com/'];
    return new Promise((resolve) => {
      let pending = hosts.length;
      let done = false;
      const finish = (value) => {
        if (done) return;
        if (value) {
          done = true;
          resolve(value);
        } else if (--pending === 0) {
          done = true;
          resolve(null);
        }
      };
      for (const host of hosts) {
        const started = Date.now();
        // A wrong clock makes certificates look expired: only the Date header is read, nothing is trusted.
        const req = https.request(host, { method: 'HEAD', timeout: 5000, rejectUnauthorized: false }, (res) => {
          const date = Date.parse(res.headers.date || '');
          res.resume();
          finish(Number.isFinite(date) ? date + Math.round((Date.now() - started) / 2) : null);
        });
        req.on('timeout', () => req.destroy());
        req.on('error', () => finish(null));
        req.end();
      }
    });
  }

  /**
   * @returns {Promise<{ ok: boolean, reason?: string, now: number, last?: number|null, internet?: number|null }>}
   */
  async checkClock() {
    const now = Date.now();
    const last = this.lastClock();
    const internet = await this.internetTime();
    const toleranceMs = 10 * 60_000;
    if (internet && Math.abs(internet - now) > toleranceMs) {
      return { ok: false, reason: 'internet', now, last, internet };
    }
    if (last && now < last - toleranceMs) {
      return { ok: false, reason: 'behind', now, last, internet };
    }
    if (new Date(now).getFullYear() < 2026) {
      return { ok: false, reason: 'year', now, last, internet };
    }
    return { ok: true, now, last, internet };
  }

  /** Sets the Windows clock (administrator approval), from the internet time when available. */
  async setClock(timestamp) {
    const inner = `Set-Date -Date ([DateTimeOffset]::FromUnixTimeMilliseconds(${Math.round(timestamp)}).LocalDateTime)`;
    const encoded = Buffer.from(inner, 'utf16le').toString('base64');
    const command = `Start-Process -FilePath powershell -ArgumentList '-NoProfile','-WindowStyle','Hidden','-EncodedCommand','${encoded}' -Verb RunAs -Wait`;
    await this.run('powershell', ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', command], { timeoutMs: 2 * 60_000 });
    this.rememberClock();
  }

  /**
   * Addresses other PCs and tablets of the network use to open the POS: the shop network (LAN) address first
   * (phones and tablets can't resolve Windows PC names), then the PC name, then other adapters.
   * Virtual adapters (Hyper-V, VirtualBox, VMware, WSL, Docker, VPN) and link-local 169.254.x.x come last.
   */
  networkAddresses() {
    return this.rankedAddresses().map((item) => item.url);
  }

  /** The address encoded in the QR code and recommended to the other devices. */
  lanAddress() {
    const best = this.rankedAddresses().find((item) => item.kind === 'lan');
    return best ? best.url : null;
  }

  rankedAddresses() {
    const virtual = /(vethernet|hyper-v|virtualbox|vmware|vmnet|wsl|docker|loopback|bluetooth|tap|tun|vpn|tailscale|zerotier|hamachi|npcap|teredo|isatap)/i;
    const items = [];
    for (const [name, list] of Object.entries(os.networkInterfaces())) {
      for (const item of list || []) {
        if (item.family !== 'IPv4' && item.family !== 4) continue;
        if (item.internal) continue;
        const ip = item.address;
        const linkLocal = ip.startsWith('169.254.');
        const isPrivate = /^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/.test(ip);
        const isVirtual = virtual.test(name) || ip.startsWith('192.168.56.');
        let score = 0;
        if (isPrivate) score += 10;
        if (!isVirtual) score += 20;
        if (/^(ethernet|eth|wi-?fi|wlan|wireless|local area connection|connexion au réseau local|en\d)/i.test(name)) score += 5;
        if (linkLocal) score -= 50;
        items.push({ url: `http://${ip}:${HTTP_PORT}`, kind: !isVirtual && !linkLocal && isPrivate ? 'lan' : 'other', score, name });
      }
    }
    items.sort((a, b) => b.score - a.score);
    const lan = items.filter((item) => item.kind === 'lan');
    const others = items.filter((item) => item.kind !== 'lan');
    return [...lan, { url: `http://${os.hostname()}:${HTTP_PORT}`, kind: 'name', score: 0, name: 'hostname' }, ...others];
  }

  /** Automatic check used by the build: the POS starts, shows its sign-in page and holds the shipped data. */
  async smokeTest() {
    const result = { ok: false, checks: {} };
    try {
      await this.start();
      const page = await this.httpGet(`http://127.0.0.1:${HTTP_PORT}/sign-in`);
      result.checks.signIn = page.status === 200 && page.body.includes('sign-in-box');
      const css = page.body.match(/\/build\/assets\/[^"']+\.css/);
      result.checks.assets = css ? (await this.httpGet(`http://127.0.0.1:${HTTP_PORT}${css[0]}`)).status === 200 : false;
      const counts = await this.run(path.join(this.maria, 'mariadb.exe'), [
        '-uroot',
        `-p${this.secrets().rootPassword}`,
        `-P${DB_PORT}`,
        '-h127.0.0.1',
        '-N',
        '-e',
        'SELECT (SELECT COUNT(*) FROM nexopos.nexopos_products), (SELECT COUNT(*) FROM nexopos.nexopos_users), (SELECT COUNT(*) FROM nexopos.nexopos_options);',
      ]);
      const [products, users, options] = counts.trim().split(/\s+/).map(Number);
      result.checks.data = { products, users, options, ok: products > 0 && users > 0 && options > 0 };
      const migrations = await this.artisan(['migrate:status', '--path=database/migrations/update']);
      result.checks.migrations = !/\bPending\b/.test(migrations);
      const lan = this.lanAddress();
      result.checks.network = lan ? (await this.httpGet(`${lan}/sign-in`).catch(() => ({ status: 0 }))).status === 200 : 'no-lan';
      result.ok = result.checks.signIn && result.checks.assets && result.checks.data.ok && result.checks.migrations;
    } catch (error) {
      result.error = error.message;
    }
    fs.writeFileSync(path.join(this.data, 'smoke-test.json'), JSON.stringify(result, null, 2));
    return result;
  }
}

module.exports = { Services, HTTP_PORT };
