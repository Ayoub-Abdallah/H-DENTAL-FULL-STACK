# H Dental Products

The e-commerce platform for **H Dental Products**: dental supplies, equipment, consumables and anaesthetics, sold in Algeria and abroad.

- **API**: NestJS, running on **Cloudflare Workers** (`nodejs_compat`).
- **Database**: **Cloudflare D1** (SQLite).
- **Media**: product and category images in **Cloudflare R2**.
- **Storefront and admin**: React 19 + Vite + Tailwind v4, served by the same Worker through Workers Static Assets.
- **Languages**: French (default), Arabic (RTL) and English.
- **Currency**: Algerian dinar (DA).

One Worker serves everything. Requests to `/api/*` go to NestJS; every other URL serves the React app.

```
apps/
  api/          NestJS API (compiled with tsc, then bundled by wrangler)
  web/          React storefront + /admin back office
migrations/     D1 SQL migrations
scripts/        seed (demo catalog + admin account) and seed images
wrangler.jsonc  Worker config: D1 (DB), R2 (MEDIA), static assets (ASSETS)
```

## Features

**Storefront**
- Home page matching the mockup: hero, trust badges, categories, popular products carousel, brands, and the call to action.
- Catalog with search and instant suggestions; filters for category, brand, price and stock; sorting and pagination.
- Product page with gallery, specs, stock level, reviews and similar products.
- Cart that is checked against live stock and prices. Shipping is free above a configurable threshold.
- Checkout for guests or signed-in customers:
  - all 58 wilayas, or international delivery;
  - cash on delivery or bank transfer/CCP;
  - stock is reserved atomically when the order is placed.
- Order confirmation, plus order tracking by order number and phone.
- Customer account: profile and default address, orders with a timeline, wishlist (synced after login), and password change.
- Sign-in, sign-up and password reset on their own full-screen pages (no shop navigation). Password reset e-mails a 6-digit code (15 min, 5 tries); changing or resetting a password signs out every other session.
- About and Contact pages. The contact form saves messages to the admin.

**Admin (`/admin`, in French)**
- Dashboard: revenue, orders, average basket, 14-day revenue chart, statuses, low stock and best sellers.
- Orders: filters, details, and status changes with history. Cancelling an order returns its items to stock.
- Products: create and edit with FR/AR/EN fields, specs, badge, featured flag, stock and image gallery (uploaded to R2).
- Categories and brands: create, edit and delete, with images.
- Customers: activate or deactivate accounts and set roles. Messages: read and delete.
- Settings: shipping fees, free-shipping threshold, contact details, bank details, social links, the alerts e-mail, and an e-mail status banner with a test button.
- Changing an order's status e-mails the customer (optional per change, with the admin's note).

**E-mail** (FR/AR/EN, branded HTML + plain text)
- Password reset code, password changed, order confirmation, order status updates.
- Alerts to the shop for new orders and contact messages (reply-to set to the customer).
- Providers: Cloudflare Email Service (`send_email` binding), Resend or Brevo, auto-detected. `MAIL_PROVIDER=console` prints e-mails in the terminal for local development.

**Security**
- PBKDF2 password hashing, HS256 sessions that are revoked on password change (token version).
- Login lockout after 8 failures per account (30 per IP) in 15 minutes; reset codes limited to 3 per 15 minutes per address and 10 per hour per IP. Reset requests answer the same way for unknown addresses.
- Reset codes are stored hashed and peppered with the server secret.

**SEO**: per-page titles, Open Graph tags, `robots.txt`, and a live `/sitemap.xml` built from the catalog.

## Run locally

Requirements: Node 20+.

```bash
npm install
cp .dev.vars.example .dev.vars        # local-only secret; production uses `wrangler secret put JWT_SECRET`
npm run setup:local                   # local D1 migrations + demo catalog + images in local R2
npm run build                         # builds the API and the web app
npm run dev                           # http://localhost:8787 (the real Worker, with local D1/R2)
```

`setup:local` prints the admin email and password. The default local admin is `admin@hdentalproducts.dz` / `HDental2026!` (override with `ADMIN_PASSWORD` before seeding).

### Open the site from other devices on your network

`npm run dev` listens on `0.0.0.0:8787`. Once, from an **elevated** PowerShell, allow the port through Windows Firewall:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\allow-lan-firewall.ps1
```

Then find your PC's LAN IP:

```powershell
Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -ne '127.0.0.1' -and $_.PrefixOrigin -ne 'WellKnown' }
```

On another device on the same Wi-Fi/network, open `http://<your-LAN-IP>:8787` (for example `http://192.168.0.198:8787`). Keep `npm run dev` running on the host.

E-mails (reset codes, order confirmations) are printed in the `npm run dev` terminal, because `.dev.vars.example` sets `MAIL_PROVIDER=console`.

For hot-reloading frontend work, keep `npm run dev` running and also run `npm run dev:web`. Then open http://localhost:5173, where Vite proxies `/api` to the Worker.

## Deploy to Cloudflare

See **[DEPLOY.md](DEPLOY.md)**. In short: add 4 secrets to the GitHub repository (Cloudflare API token and account ID, `JWT_SECRET`, `ADMIN_PASSWORD`), run the **Deploy to Cloudflare** workflow once with *first-install*, and every push to `main` deploys from then on. The workflow creates the D1 database and R2 bucket if needed, applies migrations, deploys and uploads secrets.

Notes:
- The seed is idempotent (`ON CONFLICT DO NOTHING`), so running it again does not duplicate anything.
- `CORS_ORIGIN` in `wrangler.jsonc` only matters if the frontend is hosted on a different domain.
- The bundle is about 650 KB gzipped, which fits the Workers free plan. `minify` is off on purpose because NestJS relies on class names.

## Useful scripts

| Command | What it does |
| --- | --- |
| `npm run dev` | Build the API, then run the Worker locally on :8787 |
| `npm run dev:web` | Vite dev server on :5173 (proxies `/api` to :8787) |
| `npm run build` | Build the API (`apps/api/dist`) and the web app (`apps/web/dist`) |
| `npm run typecheck` | Type-check both apps |
| `npm run db:migrate:local` / `:remote` | Apply D1 migrations |
| `npm run seed:local` / `:remote` | Seed the categories, brands, products, images and admin (`ADMIN_ONLY=1`, `ADMIN_RESET_PASSWORD=1`) |
| `npm run provision` | Create the D1 database and R2 bucket if missing, and write the database id into `wrangler.jsonc` |
| `npm run deploy` | Build and `wrangler deploy` |

## How NestJS runs on Workers

- `apps/api/src/worker.ts` boots the Nest app lazily on the first request and serves it through `httpServerHandler` from `cloudflare:node`.
- Bindings (`DB`, `MEDIA`) are read with `import { env } from 'cloudflare:workers'`.
- The code is compiled with `tsc` first, because esbuild cannot emit the decorator metadata Nest's dependency injection needs. Wrangler then bundles `apps/api/dist/worker.js`.
- Optional Nest packages that are never used (microservices, websockets, class-validator) are aliased to an empty stub in `wrangler.jsonc`. Validation uses zod instead.
- Passwords are hashed with PBKDF2-SHA256 (WebCrypto), and sessions use HS256 JWTs (`jose`).

## Content

- Prices are stored as whole dinars.
- Product names and descriptions are stored in FR, AR and EN. If a translation is empty, French is shown.
- Demo products beyond the 5 from the mockup reuse their category's image as a placeholder. Replace them from **Admin → Produits**.
