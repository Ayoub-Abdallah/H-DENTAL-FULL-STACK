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

## Business rules worth knowing

- **Invoices are edited in place** (`InvoiceRevisionService`): same number, stock moves by differences, payment status follows, money received beyond a lower total becomes an avoir (`hdental_returns`, refund or customer credit), a correction journal (`hdental_invoice_revision`) keeps the ledger balanced, linked BLs follow. History in `hdental_document_revisions`. Invoices with product returns (NexoPOS refunds) cannot be edited.
- **Validated BLs are edited** via `DeliveryNoteService::revise`: stock by differences; an invoiced BL updates its invoice (`update_invoice`); a BL delivering an invoice can exceed it only by updating the invoice.
- **Prices**: counter (POS, quotes, BL, invoices) = `wholesale_price`; shop = `sale_price` (retail). `CatalogService::counterPrice()`. Publishing online asks for the retail price when it equals the wholesale one and is not confirmed (`hdental_web_listings.retail_confirmed`).
- **Shop settings from the POS** (`WebShopService::pushShopSettings`, shop `POST /api/integration/shop-settings`): `show_prices` (prices on request everywhere on the site, e-mails and assistant), contact details from Paramètres › Société, social links. Demo catalogue removal: shop `POST /api/integration/catalog/purge-others` (done live on 2026-12-11).
- **Assistant orders** need a phone number the customer actually wrote (or WhatsApp), plausible (no 0555555555), and a name/address given by the customer (`customerDetailsError` in shop `assistant.tools.ts` and POS `AssistantTools.php`).
- **Cancelling** a sale/invoice (`SaleCancellationService`, invoice page and sales page): stock back (NexoPOS void), money refunded or kept as customer credit (avoir in `hdental_returns`), settlement journal `hdental_sale_cancellation`, linked BLs cancelled, quote reopened. Returns (`SalesService::returnProducts`) are also on the invoice page; « Avoir sur le compte client » now credits the wallet.
- **Roles & permissions**: `/dashboard/parametres/roles` (`RolePermissionService`), Administrateur always keeps every right.
- **Sessions**: Paramètres › Connexion & réseau (`hd_session_mode` stay / inactivity / close, `ApplySessionPreferencesMiddleware`).
- NexoPOS options keep leading zeros now (`Options::decodeOptionValue`): NIF, NIS, RIB, phones.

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
- **502 Bad Gateway, `php-91xx s'est arrêté` in a loop, `VCRUNTIME140.dll 14.0 is not compatible with this PHP build linked with 14.44`**: the PC's Microsoft Visual C++ runtime is too old for PHP 8.4 (vs17). Since 1.2.1 the runtime DLLs ship next to `php.exe`, the installer runs `bundle\vcredist\vc_redist.x64.exe`, and the app checks PHP at start (installs the redistributable with administrator approval, or shows a clear error). Older installs: install https://aka.ms/vs/17/release/vc_redist.x64.exe and restart the POS.
- **`Starting crash recovery` in `mariadb.log` at every start**: MariaDB was killed before finishing its shutdown (fixed in 1.2.1: `stop()` waits up to 60 s). Harmless, the data is recovered.
- **`Aborted connection … 'unauthenticated'` in `mariadb.log`**: the app's port check (`waitForPort`). Harmless.
- **Port already used** (another MariaDB/XAMPP on 3307, or 8900 taken): the log says which. Ports are constants at the top of `services.js`.
- **Antivirus quarantine** of `php-cgi.exe` / `mariadbd.exe`: allow `C:\Program Files\H Dental POS`.
- **Other PCs can't connect**: same network? The firewall rule `H Dental POS` exists (`netsh advfirewall firewall show rule name="H Dental POS"`; the app checks it every minute, warns at start and re-creates it from the tray › « Autoriser l'accès réseau », with administrator approval)? Main PC awake? Use the address from the tray or Paramètres › Connexion & réseau (`network.json` in ProgramData, written every minute). Sign-in on other PCs relies on `SANCTUM_STATEFUL_DOMAINS` containing `*:8900`.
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
