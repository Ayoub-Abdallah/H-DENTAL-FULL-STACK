# Deploying H Dental Products

Everything runs on **Cloudflare**: one Worker serves the shop, the admin and the API, **D1** is the database and **R2** stores the images. The free plan is enough to start.

There are two ways to deploy. Pick one.

- **A. Automatic from GitHub (recommended).** You set it up once (about 20 minutes, all in the browser). After that, every change pushed to the `main` branch goes live by itself in about 2 minutes.
- **B. From your computer**, with a few commands. Useful if you don't use GitHub.

Then set up **e-mail** (section C) so password resets and order e-mails are sent, and connect **your domain** (section D).

---

## A. Automatic deploy from GitHub

The workflow is in `.github/workflows/deploy.yml`. It creates the database and the image storage if they don't exist, applies database changes, deploys, uploads the secrets and checks the site answers.

### A1. Enable R2 once

Open https://dash.cloudflare.com → **R2 Object Storage** and click **Enable** / accept the terms (10 GB free; Cloudflare may ask for a card but doesn't charge inside the free tier). Do this once per account.

### A2. Create a Cloudflare API token

1. https://dash.cloudflare.com/profile/api-tokens → **Create Token**.
2. Next to **Edit Cloudflare Workers**, click **Use template**.
3. Under **Permissions**, click **+ Add more** and add these two rows (skip any that are already listed):
   - **Account** · **D1** · **Edit**
   - **Account** · **Workers R2 Storage** · **Edit**
4. **Account Resources**: Include → your account. **Zone Resources**: All zones (or your domain).
5. **Continue to summary** → **Create Token**. Copy the token now (it's shown only once).

Your **Account ID** is on the right side of **Workers & Pages → Overview** (or in the dashboard URL: `dash.cloudflare.com/<account-id>/...`).

### A3. Add the secrets to GitHub

In your repository: **Settings → Secrets and variables → Actions → New repository secret**. Add:

| Secret | Value |
| --- | --- |
| `CLOUDFLARE_API_TOKEN` | The token from A2. |
| `CLOUDFLARE_ACCOUNT_ID` | Your account ID. |
| `JWT_SECRET` | A long random string (48+ characters). It signs logins. Generate one at https://www.random.org/strings/ or with `node -e "console.log(require('crypto').randomBytes(48).toString('base64url'))"`. Never change it afterwards, or everyone is logged out. |
| `ADMIN_PASSWORD` | The password you want for the admin account (12+ characters). |
| `ADMIN_EMAIL` | Optional. Admin login e-mail. Default `admin@hdentalproducts.dz`. Use a real inbox you own so you can reset the password by e-mail. |

E-mail secrets (`MAIL_FROM`, `RESEND_API_KEY`, `APP_URL`) are explained in section C. You can add them later.

### A4. First deploy

**Actions** tab → **Deploy to Cloudflare** → **Run workflow** → choose **first-install (demo catalogue + admin account)** → **Run workflow**.

When it turns green (2 to 4 minutes), open the run: the summary shows the address, `https://hdental-products.<your-subdomain>.workers.dev`. Open it, go to `/admin`, and sign in with `ADMIN_EMAIL` / `ADMIN_PASSWORD`.

Choose **create-admin-only** instead if you want to start with an empty catalogue.

### A5. Every update after that

Push to `main` (or merge a pull request). The site redeploys automatically. Database changes (new files in `migrations/`) are applied first, in order, and never twice.

Forgot the admin password and e-mail isn't set up? Change the `ADMIN_PASSWORD` secret, then **Run workflow → reset-admin-password**.

---

## B. Deploy from your computer

Requirements: Node.js 20+ (https://nodejs.org, LTS version). Open a terminal in the project folder.

```bash
npm install
npx wrangler login                 # a browser window opens, click Allow
npm run provision                  # creates the D1 database + R2 bucket, fills in wrangler.jsonc
npm run build
npm run db:migrate:remote          # creates the tables
npx wrangler deploy                # first deploy
npx wrangler secret put JWT_SECRET # paste a long random string (see A3)
ADMIN_EMAIL=you@yourdomain.com ADMIN_PASSWORD='a-long-strong-password' npm run seed:remote
```

On Windows PowerShell, set variables first: `$env:ADMIN_EMAIL="you@yourdomain.com"; $env:ADMIN_PASSWORD="..."; npm run seed:remote`.

Later updates: `npm run db:migrate:remote && npm run deploy`.

If R2 isn't enabled yet, `provision` tells you: do step A1, then run it again.

---

## C. E-mail (password reset codes, order confirmations, alerts)

The shop sends these e-mails, in the customer's language (FR/AR/EN):

- **Password reset**: a 6-digit code, valid 15 minutes, 5 tries. A confirmation is sent after every password change.
- **Order confirmation** to the customer (items, total, delivery address, bank details for transfers, tracking link).
- **Status updates** when you change an order's status in the admin (you can untick "Prévenir le client" for any change).
- **Alerts to you**: every new order and every contact-form message. They go to **Admin → Paramètres → E-mail des alertes**, or to the contact e-mail if that's empty.

Until e-mail is configured, everything else works, and "Mot de passe oublié ?" tells customers to contact you instead.

You need your own domain (section D) so e-mails come from `@hdentalproducts.dz` and don't land in spam. Choose **one** provider:

### Option 1: Resend (simplest, free up to 3,000 e-mails/month)

1. Sign up at https://resend.com → **Domains → Add Domain** → `hdentalproducts.dz`.
2. Resend shows 3 or 4 DNS records. Add them in Cloudflare → your domain → **DNS → Records** (if your domain is on Cloudflare, Resend can add them for you with **Sign in to Cloudflare**). Wait until Resend shows **Verified**.
3. **API Keys → Create API Key** (permission: Sending access) → copy it.
4. Add GitHub secrets (or `npx wrangler secret put <NAME>` for option B):
   - `RESEND_API_KEY` = the key
   - `MAIL_FROM` = `H Dental Products <no-reply@hdentalproducts.dz>`
   - `APP_URL` = `https://hdentalproducts.dz` (used for links inside e-mails)
5. Re-run the deploy (push anything, or **Run workflow → deploy-only**).

### Option 2: Cloudflare Email Service (stays 100% on Cloudflare)

Your domain's DNS must be on Cloudflare. Cloudflare may require the Workers Paid plan ($5/month) to send to any address; check the limits shown in the dashboard.

1. Dashboard → **Compute (Workers) → Email Service → Email Sending → Onboard Domain** → pick your domain. Cloudflare adds the SPF/DKIM/DMARC records itself.
2. In `wrangler.jsonc`, uncomment the line `"send_email": [{ "name": "EMAIL" }],`.
3. Add the `MAIL_FROM` and `APP_URL` secrets as in option 1 (no API key needed). Push to deploy.

### Option 3: Brevo (300 e-mails/day free)

Same as option 1 with https://brevo.com: verify your domain, create an API key (**SMTP & API → API Keys**), and add it as `BREVO_API_KEY` with `MAIL_FROM` and `APP_URL`.

### Check it works

**Admin → Paramètres** shows a green **E-mails activés** banner. Click **Envoyer un e-mail de test**: it goes to the alerts address. Then try "Mot de passe oublié ?" on the login page with a customer account.

---

## D. Connect your domain

1. In Cloudflare, **Add a domain** (`hdentalproducts.dz`) and follow the instructions to change the nameservers at your registrar. This can take a few hours.
2. **Workers & Pages → hdental-products → Settings → Domains & Routes → Add → Custom domain** → `hdentalproducts.dz` (and again for `www.hdentalproducts.dz` if you want both).
3. Set the `APP_URL` secret to `https://hdentalproducts.dz` and redeploy.

Cloudflare creates the DNS record and the HTTPS certificate automatically.

Then submit `https://hdentalproducts.dz/sitemap.xml` in Google Search Console (https://search.google.com/search-console) so your products show up in Google.

## E. Connect the H Dental POS (orders, stock, catalogue, assistant)

Everything is driven from the POS, which only needs Internet access: it pulls new orders and assistant conversations every minute and pushes stock, the products you publish, and the assistant settings. The assistant itself (site chat and WhatsApp) runs here, on Cloudflare, so it answers 24/7 even when the POS computer is off.

1. In the POS, **Boutique en ligne → Connexion boutique**: enter the shop address, click **Générer** to create the integration key, then **Enregistrer**.
2. In GitHub (**Settings → Secrets and variables → Actions**), add the secret `POS_API_KEY` with that same key, then run the **Deploy to Cloudflare** workflow (or push to `main`). From the POS folder, this copies the key without displaying it and redeploys:
   ```bash
   docker exec -u www-data nexopos_app php artisan tinker --execute 'echo app(App\Services\HDental\WebShopService::class)->apiKey();' 2>/dev/null | tail -n1 | gh secret set POS_API_KEY -R <owner>/<repo> && gh workflow run deploy.yml -R <owner>/<repo> -f "task=deploy-only"
   ```
3. Click **Tester** in the POS connection page. Then publish products in **Boutique en ligne → Catalogue en ligne**.
4. Assistant: in **POS → Assistant IA → Réglages**, add the Gemini key, enable the assistant and save: the settings and the knowledge base are sent to the shop, and the chat bubble appears on the site. For WhatsApp, declare the webhook address shown in that page (`https://<shop>/api/whatsapp/webhook`) in Meta.

Optional: `POS_WEBHOOK_URL` = `https://<pos-address>/api/hdental/public/webshop/webhook` makes new orders appear instantly when the POS is reachable in HTTPS (otherwise within a minute).

Check the link locally with `npm run test:integration` and the assistant with `npm run dev:test` + `npm run test:assistant` (both need `POS_API_KEY` in `.dev.vars`).

---

## Settings reference

| Name | Type | What it is |
| --- | --- | --- |
| `JWT_SECRET` | secret, **required** | Signs logins. 32+ characters. |
| `MAIL_FROM` | secret | Sender, e.g. `H Dental Products <no-reply@hdentalproducts.dz>`. Required to send e-mail. |
| `RESEND_API_KEY` / `BREVO_API_KEY` | secret | E-mail provider key (or the `send_email` binding for Cloudflare Email Service). |
| `APP_URL` | secret | Public address of the shop, for links in e-mails and the sitemap. |
| `POS_API_KEY` | secret | Integration key shared with the H Dental POS (24+ characters). Without it the `/api/integration` endpoints answer 503. |
| `POS_WEBHOOK_URL` | secret or variable | POS address that receives new orders instantly. Optional (the POS also pulls every minute). |
| `MAIL_PROVIDER` | optional | Forces a provider: `resend`, `brevo`, `cloudflare`, or `console` (prints e-mails in the terminal, local development). Auto-detected otherwise. |
| `DB`, `MEDIA` | `wrangler.jsonc` | D1 database and R2 bucket. Filled in by `npm run provision`. |
| `APP_NAME`, `CORS_ORIGIN` | `wrangler.jsonc` → `vars` | Shop name; leave `CORS_ORIGIN` as `*`. |

Shop settings (phone, e-mails, address, shipping fees, free-shipping threshold, bank/CCP details, social links) are edited in **Admin → Paramètres**, not in files.

## Before you announce the shop (go-live checklist)

1. **Admin → Paramètres**: replace the placeholder phone (`+213 555 00 00 00`) and e-mail, enter your real bank/CCP details, check the shipping fees and the free-shipping threshold, set the alerts e-mail and your social links. Send a test e-mail.
2. **Admin → Produits**: the seeded products are demos. Fix prices and stock, replace the placeholder photos (many reuse their category image), delete what you don't sell.
3. **Place one test order** from your phone with your own e-mail: you should get the confirmation, and the alert should reach you. Then find it in **Admin → Commandes**, change its status (the customer gets an e-mail), and cancel it (cancelling returns the stock).
4. **Test "Mot de passe oublié ?"** with a customer account.
5. Optional extra shield: **Security → WAF → Rate limiting rules**: `URI Path` starts with `/api/auth/`, 20 requests per minute per IP, **Block** 10 minutes. The app already locks an account after 8 wrong passwords and limits reset codes; this adds an edge-level limit.

## Backups

D1 keeps 30 days of automatic history (Time Travel), so you can restore to any minute of the last 30 days:

```bash
npx wrangler d1 time-travel restore hdental-db --timestamp=2026-11-20T10:00:00Z
```

Manual copy at any time:

```bash
npx wrangler d1 export hdental-db --remote --output backup.sql
```

## If something goes wrong

- **The GitHub run fails at "Check required secrets"**: a secret from A3 is missing or misspelled.
- **It fails at "Create database and storage"** with an authentication error: the API token is missing a permission from A2. With "R2 is not enabled": do A1.
- **"You need to register a workers.dev subdomain"**: open **Workers & Pages** in the dashboard once and choose a subdomain, then re-run.
- **Login shows an error**: `JWT_SECRET` is missing or too short.
- **Pages load but no products**: the seed hasn't run. Use **Run workflow → first-install**.
- **"Mot de passe oublié ?" says to contact you**: e-mail isn't configured yet (section C). The admin settings banner says what's missing.
- **E-mails don't arrive**: click **Envoyer un e-mail de test** in the admin; the error message comes from the provider (usually an unverified domain or a `MAIL_FROM` that isn't on the verified domain). Logs are in **Workers & Pages → hdental-products → Logs**.
- **Roll back a bad deploy**: **Workers & Pages → hdental-products → Deployments**, pick the previous version, **Rollback**.
