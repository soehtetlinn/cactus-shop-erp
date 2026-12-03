# Cactus Shop ERP

A small Odoo-style ERP for an online shop selling on TikTok Shop, Shopee and Lazada,
built with Laravel 13 + Filament 5. Excel-like tables, Excel/CSV import and export.

## Modules

| Area | What it does |
| --- | --- |
| Inventory | Products with Size/Color variants, stock ledger, low-stock alerts, stock counts |
| Purchasing | 1688 purchase orders with landed cost (CNY rate + cargo per kg), suppliers, **1688 matches** (find sizes/colours of an offer, create variants) |
| Sales | Marketplace orders with fees, shipping, profit; ship / complete / cancel / return |
| Marketing | Website & SEO fields, SEO score, AI title ideas (Gemini), keywords, content calendar, ad campaigns (ROAS) |
| Accounting | Thai SME chart of accounts, journals, double-entry journal entries with lock date, automatic posting, GL / trial balance / P&L / balance sheet (Excel, PDF) |
| Settings | Users with roles (Admin, Manager, Staff, Accountant, Viewer), Google sign-in with admin approval |

Public outputs:

* `GET /api/shop/catalog` – read-only product catalog (JSON, CORS, cached 5 min) for the Telegram Mini App and the website.
* `php artisan storefront:build` – static Thai/English website in `storefront-dist/` (product pages, schema.org, sitemap). Rebuilt nightly by the scheduler.
* `POST /api/sourcing/offers` – n8n sends a 1688 offer (link and/or page source); needs `Authorization: Bearer $SOURCING_API_TOKEN`.

## Local development (Docker / Sail)

```bash
cp .env.example .env            # fill APP_KEY with: php artisan key:generate
docker compose up -d
docker compose exec -u sail laravel.test php artisan migrate --seed
docker compose exec -u sail laravel.test php artisan shop:admin    # create your Admin (you type the password)
```

App: http://localhost:8088/admin · Tests: `docker compose exec -u sail laravel.test php artisan test`

Optional keys in `.env`: `GOOGLE_CLIENT_ID/SECRET` (Google sign-in), `GEMINI_API_KEY` (AI titles, photo → 1688 search words), `SOURCING_API_TOKEN` (n8n endpoint).

### Google sign-in (free, no billing)

Google Cloud Console → APIs & Services → OAuth consent screen: *External*, publishing status *Testing*, add your Google accounts as test users.
Credentials → Create OAuth client ID → *Web application* → Authorized redirect URI:
`http://localhost:8088/auth/google/callback` (and `https://<APP_DOMAIN>/auth/google/callback` for the server).
Put the client ID and secret into `.env`. New Google accounts wait on Settings → Users until an Admin approves them.

## Production (Oracle Cloud Always Free, Ubuntu 24.04 arm64)

Files: `docker-compose.prod.yml` (app on FrankenPHP, queue, scheduler, MySQL, Redis, n8n, Caddy with automatic HTTPS), `docker/prod/`, `.env.production.example`, `deploy/`.

```bash
git clone https://github.com/<you>/cactus-shop-erp.git && cd cactus-shop-erp
bash deploy/server-setup.sh          # Docker, firewall 80/443, nightly backup cron
cp .env.production.example .env.production && nano .env.production
bash deploy/deploy.sh                # build + start (safe to re-run for updates)
docker compose -f docker-compose.prod.yml --env-file .env.production exec app php artisan shop:admin
```

* No domain yet: use `erp.<ip-with-dashes>.sslip.io` and `n8n.<ip-with-dashes>.sslip.io` (see `.env.production.example`).
* Oracle console: add Ingress rules for TCP 80 and 443 on the VCN security list.
* Moving n8n: copy the old `N8N_ENCRYPTION_KEY` so saved credentials keep working.
* Backups: `deploy/backup.sh` (MySQL dump, n8n data, uploads) runs nightly, keeps 14 days in `~/backups`.

Progress notes and the resume point live in [docs/PROGRESS.md](docs/PROGRESS.md).
