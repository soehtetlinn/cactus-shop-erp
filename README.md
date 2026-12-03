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
* `php artisan shop:import-sheet file.xlsx [--dry-run]` – one-time move from the old Google Sheet (sheets Products, Stock In, Orders).
* `POST /api/sourcing/offers` – n8n sends a 1688 offer (link and/or page source); needs `Authorization: Bearer $SOURCING_API_TOKEN`.

## မြန်မာလို အကျဉ်းချုပ်

**ဒါဘာလဲ:** TikTok Shop / Shopee / Lazada မှာ ရောင်းတဲ့ ဆိုင်အတွက် ERP အသေးလေး ဖြစ်ပါတယ်။ Excel လို ဇယားထဲမှာ တိုက်ရိုက်ပြင်လို့ရပြီး Excel/CSV နဲ့ import/export လုပ်လို့ရတယ်။

**Menu တွေ:**
- **Inventory** — ပစ္စည်း၊ size/color variant၊ stock အဝင်အထွက်၊ stock နည်းရင် သတိပေးချက်
- **Purchasing** — 1688 ကမှာတဲ့ PO (ယွမ်ငွေလဲနှုန်း + cargo နဲ့ cost တွက်ပေး)၊ **1688 matches** (size/color ရှာပြီး variant ဖန်တီး)
- **Sales** — platform order၊ fee၊ ပို့ခ၊ အမြတ်၊ ပို့/ပြီး/ပယ်ဖျက်/ပြန်အမ်း
- **Marketing** — website/SEO၊ AI title၊ keyword၊ content calendar၊ ကြော်ငြာ ROAS
- **Accounting** — ထိုင်း chart of accounts၊ journal entry၊ အလိုအလျောက် စာရင်းသွင်း၊ GL / Trial balance / P&L / Balance sheet (Excel, PDF)
- **Settings** — user နဲ့ role (Admin, Manager, Staff, Accountant, Viewer)၊ Google နဲ့ login (Admin approve လုပ်မှ ဝင်ရ)

**Google Sheet အဟောင်းကနေ ပြောင်းရွှေ့ခြင်း:** Google Sheet → File → Download → Microsoft Excel (.xlsx) ပြီးရင်:

```bash
php artisan shop:import-sheet /path/to/sheet.xlsx --dry-run   # အရင်စစ်ကြည့် (ဘာမှမသိမ်း)
php artisan shop:import-sheet /path/to/sheet.xlsx             # တကယ်သွင်း (ထပ် run လည်း မထပ်ဘူး)
```

Sheet နာမည်တွေ `Products`, `Stock In`, `Orders` ဖြစ်ရမယ်။ မသိတဲ့ SKU တွေကို စာရင်းပြပေးမယ် — `Products` ထဲ ထည့်ပြီး ပြန် run ပါ။

**Website:** `php artisan storefront:build` → `storefront-dist/` folder ကို Cloudflare Pages / Netlify (free) ပေါ် တင်လို့ရတယ်။ ညတိုင်း 04:00 မှာ အလိုအလျောက် ပြန်ထုတ်တယ်။

**Server (Oracle Always Free):** အောက်က "Production" အပိုင်းအတိုင်း လုပ်ပါ။ Domain မရှိသေးရင် `erp.<IP-dash>.sslip.io` ကို အခမဲ့ သုံးလို့ရတယ်။

**n8n (ပုံ → 1688):** [deploy/n8n/README.md](deploy/n8n/README.md) မှာ ကြည့်ပါ။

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
* Local smoke test of the whole stack: `docker/prod/compose.localtest.yml` (internal TLS on ports 8443–8445).
* Backups: `deploy/backup.sh` (MySQL dump, n8n data, uploads) runs nightly, keeps 14 days in `~/backups`.

Progress notes and the resume point live in [docs/PROGRESS.md](docs/PROGRESS.md).
