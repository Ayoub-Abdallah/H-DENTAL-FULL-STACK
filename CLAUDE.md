# H Dental Products — full stack

Private snapshot repository of the H Dental platform. Two applications, each developed in its own local repository and copied here as plain files (no shared history):

| Folder | Application | Source repository (developer PC) |
|---|---|---|
| `erp/` | POS / ERP — NexoPOS fork, Laravel 12 + Vue 3. Also holds the Windows desktop app in `erp/desktop/`. | `~/Projects/H dental POS` (local commits only; its `origin` is upstream NexoPOS — never push there) |
| `shop/` | Online shop — NestJS on Cloudflare Workers (D1, R2) + React. Hosts the AI assistant (web chat + WhatsApp). | `~/Projects/H-Dental-Products` → github.com/Ayoub-Abdallah/H-Dental-Products (push to `main` deploys) |

A fix made here must also land in the source repository (or the next snapshot overwrites it). Shop changes only go live from the shop repository's `main`.

## How the pieces talk

- Live shop: https://hdental-products.hdental-products.workers.dev (admin at `/admin`).
- The POS calls the shop's integration API (`/api/integration/*`, Bearer `POS_API_KEY`) every minute (`hdental-webshop-sync` in `erp/routes/console.php`): assistant inbox mirror, web orders, catalogue push (what is published online is chosen in the POS), stock push.
- The assistant runs on the shop Worker (Gemini). The POS only manages it: settings, knowledge base, inbox, replies.
- **Only one POS may sync with the live shop.** Since 2026-12-09 that is the client's Windows POS. The developer's Docker POS has the shop sync off (`hd_webshop_enabled = no`); keep it off.

## Windows desktop POS (`erp/desktop/`)

Electron app bundling PHP 8.4 NTS (4 `php-cgi` workers on 9101–9104), MariaDB 11.8 (127.0.0.1:3307) and nginx (port 8900, open to the local network). No Docker, no XAMPP.

- `main.js` — single instance, splash, window on `http://127.0.0.1:8900/dashboard`, tray menu (network address, backup, logs, start with Windows, quit), `--smoke-test`, `--hidden`.
- `services.js` — first launch (create the database, import `seed/nexopos.sql`, copy photos, write `.env`), start/stop of MariaDB, PHP, nginx, migrations, `schedule:run` every 60 s, backups, smoke test.
- `installer.nsh` — NSIS additions: stops the services before an update, ProgramData folder + permissions, firewall rule `H Dental POS` (TCP 8900, local subnet).
- `templates/` — `php.ini` and `nginx.conf` written at every start.
- `scripts/prepare-bundle.ps1` — downloads PHP/MariaDB/nginx and builds `bundle/` (Windows build machine).
- `scripts/export-data.sh` — exports the developer POS data (database, photos, `APP_KEY`) to `pos-data.zip`.

### Build and release

- Workflow `.github/workflows/windows-pos.yml` (**Actions → Windows POS installer → Run workflow**). It builds on `windows-latest`, installs the result silently, runs `--smoke-test` twice and uploads the artifact `H-Dental-POS-Windows`.
- Data shipped with the installer: asset `pos-data.zip` of the **pre-release `pos-data`** of this repo. It contains customer data and the `APP_KEY` that decrypts saved secrets. **This repo must stay private.**
- Installers handed to clients are attached to releases `windows-pos-v<version>`.
- Download a workflow artifact with `gh api repos/Ayoub-Abdallah/H-DENTAL-FULL-STACK/actions/artifacts/<id>/zip > a.zip` (`gh run download` fails on it: "path traversal").
- New version: bump `erp/desktop/package.json` `version`. Installing over an older version keeps the data.

### On the client PC

| What | Where |
|---|---|
| Program | `C:\Program Files\H Dental POS\` (`resources\bundle\{php,mariadb,nginx,pos,seed}`) |
| Data (kept on update and uninstall) | `C:\ProgramData\H Dental POS\` |
| Database files | `...\mysql\` (root and app passwords in `...\secrets.json`) |
| Configuration | `...\pos.env` (copied to `pos\.env` at each start) |
| Photos, Laravel storage | `...\storage\` (`LARAVEL_STORAGE_PATH`) |
| Desktop app log (start steps, errors, last `/sign-in` answer) | `...\logs\desktop.log` |
| Service logs | `...\logs\{mariadb,php-9101…,nginx}.log`, `...\logs\php-errors.log`, `...\nginx\logs\error.log` |
| Laravel log | `...\storage\logs\` |
| Backups (tray → Sauvegarder) | `Documents\H Dental POS\` |

Troubleshooting:

- **Start error / white page**: read `logs\desktop.log` first (it logs each step and the last answer of `/sign-in`), then `storage\logs\laravel-*.log` and `logs\php-errors.log`.
- **Port already used** (another MariaDB/XAMPP on 3307, or 8900 taken): the log says which. Ports are constants at the top of `services.js`.
- **Antivirus quarantine** of `php-cgi.exe` / `mariadbd.exe`: allow `C:\Program Files\H Dental POS`.
- **Other PCs can't connect**: same network? The firewall rule `H Dental POS` exists (`netsh advfirewall firewall show rule name="H Dental POS"`)? Main PC awake? Use the address from the tray (`http://<pc-name>:8900`). Sign-in on other PCs relies on `SANCTUM_STATEFUL_DOMAINS` containing `*:8900`.
- **Shop sync failing**: POS → Boutique en ligne → Connexion shows the last error in French. A 503 `INTEGRATION_DISABLED` means the shop has no `POS_API_KEY` secret.
- **Check an install without the UI**: `"C:\Program Files\H Dental POS\H Dental POS.exe" --smoke-test`, then read `C:\ProgramData\H Dental POS\smoke-test.json`.
- **Laravel cache paths**: don't set `APP_*_CACHE` env vars to `C:\…` paths; Laravel treats them as relative. Caches stay in `pos\bootstrap\cache`.
- **Fresh start** (deletes the client's data; back up first): quit from the tray, delete `C:\ProgramData\H Dental POS`, start again. The seed is imported again.

## Tests

- POS (developer Docker): `docker exec -u www-data nexopos_app vendor/bin/phpunit --no-coverage -c storage/framework/testing/phpunit-hdental.xml`.
- Shop: `npm run dev:test`, then `npm run test:assistant` and `npm run test:integration`.

## Rules

- Never commit `.env`, `.dev.vars`, storage, backups or `pos-data.zip`. Never write passwords or keys in this repo.
- The assistant must answer in Algerian darija (Arabic letters by default, Arabizi only if the customer keeps writing it) or French — never Tunisian/Moroccan/Egyptian words. The rules live in `shop/apps/api/src/modules/assistant/assistant.service.ts` (`LANGUAGE_RULES`) and are mirrored in `erp/app/Services/HDental/Assistant/AssistantService.php`.
