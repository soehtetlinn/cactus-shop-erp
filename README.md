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
| Settings | Users with roles (Admin, Manager, Staff, Accountant, Viewer), Google sign-in with admin approval, **Marketplace connections** (Admin only) |
| Owner Telegram bot | `/orders` `/stock` `/sync` `/id` `/help` `/find`; photo + caption → draft product (Gemini title/description, sizes → variants, ✅ Approve / 🗑); photo + `find 200g` → 1688 search with landed cost; new-order messages after each sync. Off while `TELEGRAM_BOT_TOKEN` is empty |
| Marketplace connections | TikTok Shop / Shopee / Lazada: Authorize once, then orders and platform stock sync every hour (`php artisan marketplace:sync`). Orders match by seller SKU = ERP SKU; cancel/return reverse stock and accounting. Platform stock vs ERP stock table |

Public outputs:

* `GET /api/shop/catalog` – read-only product catalog (JSON, CORS, cached 5 min) for the Telegram Mini App and the website.
* `php artisan storefront:build` – static Thai/English website in `storefront-dist/` (product pages, schema.org, sitemap). Rebuilt nightly by the scheduler.
* `php artisan shop:import-sheet file.xlsx [--dry-run]` – one-time move from the old Google Sheet (sheets Products, Stock In, Orders).
* `GET /marketplace/callback` – OAuth return URL to register in the TikTok / Shopee / Lazada partner consoles (Admin must be signed in).
* `POST /telegram/webhook` – owner bot webhook (checks `X-Telegram-Bot-Api-Secret-Token`); `php artisan telegram:webhook on|off|info` (manual).
* `POST /api/sourcing/offers` – n8n sends a 1688 offer (link and/or page source); needs `Authorization: Bearer $SOURCING_API_TOKEN`.

## မြန်မာလို အကျဉ်းချုပ်

> **Go-live လုပ်ဖို့ အဆင့်ဆင့် checklist:** [docs/GO-LIVE-MM.md](docs/GO-LIVE-MM.md)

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

**Marketplace connections (TikTok / Shopee / Lazada API):** Apps Script ApiSync.gs အစား ဖြစ်ပါတယ်။
1. Partner console တစ်ခုချင်းစီမှာ app ဖွင့်ပြီး key တွေကို `.env` ထဲ ထည့်ပါ (repo ထဲ ဘယ်တော့မှ မထည့်ရ):
   `TIKTOK_APP_KEY`, `TIKTOK_APP_SECRET`, `TIKTOK_SERVICE_ID`, `SHOPEE_PARTNER_ID`, `SHOPEE_PARTNER_KEY`, `LAZADA_APP_KEY`, `LAZADA_APP_SECRET`။
   Key မထည့်ရသေးတဲ့ platform က ပိတ်ထားပါလိမ့်မယ်။
2. Callback / Redirect URL ကို `https://<ERP domain>/marketplace/callback` လို့ console မှာ မှတ်ပုံတင်ပါ။
3. Admin နဲ့ login ဝင်ပြီး **Settings → Marketplace connections** → **Authorize** နှိပ် → ဆိုင်ပိုင်ရှင် account နဲ့ ခွင့်ပြုပါ။
4. နောက်ပိုင်း တစ်နာရီတစ်ခါ order နဲ့ platform stock ကို အလိုအလျောက် ဆွဲပါတယ် (**Sync now** နဲ့လည်း ချက်ချင်း ဆွဲလို့ရ)။
   Platform က seller SKU = ERP SKU ဖြစ်ရမယ်။ ERP မှာ မရှိတဲ့ SKU ဆို order ကို ကျော်ပြီး စာရင်းပြပေးမယ်။
5. Refresh token သက်တမ်း ၁၄ ရက်အောက် ကျန်ရင် Telegram/email နဲ့ သတိပေးမယ် (`ALERT_TELEGRAM_BOT_TOKEN`, `ALERT_TELEGRAM_CHAT_ID`, `ALERT_EMAIL` — မထည့်လည်းရ)။ သတိပေးချက်ရရင် **Re-authorize** နှိပ်ပါ။

**Owner Telegram bot (ERP ထဲမှာ):** Apps Script bot ရဲ့ အဓိကအပိုင်း ဖြစ်ပါတယ်။ Token မထည့်ရင် ပိတ်ထားတယ်။
1. **Test bot အရင်:** Telegram မှာ @BotFather → `/newbot` → token ကို `.env` ရဲ့ `TELEGRAM_BOT_TOKEN` ထဲ ထည့်ပါ (live @cactus_shop_management_bot ရဲ့ token ကို အခုမထည့်ပါနဲ့)။
2. `TELEGRAM_WEBHOOK_SECRET` — စာလုံး/ဂဏန်း ရှည်ရှည် ကိုယ်တိုင်ပေးပါ (ဥပမာ `openssl rand -hex 24`)။
3. `TELEGRAM_OWNER_IDS` — bot ကို `/id` ပို့ရင် ကိုယ့် id ပြန်ပြောမယ်။ ကော်မာခြားပြီး ထည့်ပါ (ဥပမာ `12345,67890`)။
4. `MINIAPP_URL` (မထည့်လည်းရ) — owner မဟုတ်တဲ့သူတွေကို "🛍 Open shop" ခလုတ် ပြမယ်။ 1688 ဈေးနှုန်းပါ ရှာချင်ရင် `APIFY_TOKEN`, `APIFY_1688_ACTOR` ထည့်ပါ (မထည့်ရင် ရှာဖို့ စကားလုံးနဲ့ link ပဲ ပြမယ်)။
5. ERP ကို https နဲ့ deploy ပြီးမှ `php artisan telegram:webhook on` → `php artisan telegram:webhook info` နဲ့ စစ်ပါ။ Queue worker run နေရမယ် (prod compose ထဲမှာ ပါပြီးသား)။
6. Test bot နဲ့ အဆင်ပြေမှ live bot token ကို ပြောင်းထည့်ပြီး `telegram:webhook on` ပြန် run ပါ။ (Apps Script ရဲ့ webhook ကို အစားထိုးသွားမယ် — Apps Script bot ရပ်သွားမယ်။)

သုံးပုံ: `/orders` (ဒီနေ့ order)၊ `/stock` (နည်း/ကုန်)၊ `/sync`၊ ပုံ + `ဝယ် 120 ရောင်း 390 လက်ကျန် 10 size S,M,L` → draft ပစ္စည်း → ✅ Approve နှိပ်မှ website ပေါ်တက်မယ်။ ပုံ + `find 200g` (သို့) `ရှာ` → 1688။ Caption မပါရင် ဘာလုပ်မလဲ မေးမယ်။

**Listing ပုံ (1:1 နဲ့ 9:16):** Bot မှာ ✅ Approve နှိပ်ရင် (သို့) ERP ပစ္စည်းစာမျက်နှာက **Listing images** နှိပ်ရင် ပစ္စည်းပုံ + ထိုင်းခေါင်းစဉ် + ฿ ဈေး (+ ဈေးဟောင်း ခြစ်ထား) + brand နာမည် ပါတဲ့ ပုံ ၂ မျိုး ထုတ်ပေးတယ်။ Brand အရောင်ကို Settings ထဲက `brand_color` မှာ ပြောင်းလို့ရတယ်။ `CF_ACCOUNT_ID`, `CF_API_TOKEN` (Cloudflare Workers AI, free) ထည့်ရင် AI နောက်ခံ scene ပါ ထုတ်ပေးမယ် — လူ/လက်/စာ မပါအောင် ပိတ်ထားပြီး ပစ္စည်းပုံကို မပြင်ပါ။

**Oracle VM ဖန်တီးခြင်း (capacity မရရင်):** [deploy/oracle/README-oracle.md](deploy/oracle/README-oracle.md) ကို ကြည့်ပါ။

**VAT 7%:** ပုံမှန် ပိတ်ထားတယ်။ VAT မှတ်ပုံတင်ထားရင် Settings ထဲက `vat_registered` ကို `1` ပြောင်းပါ — အရောင်းမှာ Output VAT (2201)၊ platform fee နဲ့ ကုန်ကျစရိတ်မှာ Input VAT (1301) ကို ခွဲစာရင်းသွင်းပေးမယ် (ဈေးနှုန်းတွေ VAT ပါပြီးသားလို့ ယူဆ)။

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
