# Cactus Shop ERP – progress log

Last updated: 2026-12-04 04:45 (Bangkok)

## Done (all pushed to origin/main, no AI trailers)
- **Phase A – ERP core**: products/variants, stock ledger, 1688 POs with landed cost, marketplace sales orders,
  expenses, profit report, Excel/CSV import/export.
- **Phase A – users & access**: roles Admin/Manager/Staff/Accountant/Viewer (Filament Shield), Users page
  (approve/disable/role), Google sign-in (new accounts pending until approved), `php artisan shop:admin`.
- **Production setup** (Oracle Always Free arm64): FrankenPHP image, `docker-compose.prod.yml`
  (app, queue, scheduler, mysql, redis, n8n, caddy), `.env.production.example`, `deploy/*.sh`.
  Smoke-tested locally on 2026-12-04 (app healthy, `/up` 200, migrations + seeds run, login page 200).
- **Phase C – accounting**: Thai SME chart of accounts (33), journals SAL/PUR/BNK/CSH/MISC, journal entries
  (draft/posted, balance check, lock date setting `accounting_lock_date`, reverse instead of edit),
  auto-posting (PO received, shipped, cancel/return reversal, payouts, expenses, stock adjustments, opening stock → capital),
  reports GL / trial balance / P&L / balance sheet with Excel + PDF (dompdf). Setting `accounting_auto_post`.
- **Phase D – marketing/SEO + storefront**: product website/SEO fields + SEO score, Gemini title ideas,
  keywords, content calendar, ad campaigns (ROAS/CPA/CTR), `GET /api/shop/catalog` (v1 shape, CORS, 5-min cache,
  stock shown only when ≤ `low_stock_threshold`), `php artisan storefront:build` → `storefront-dist/`
  (TH default + EN toggle, product pages, schema.org, sitemap, robots, 404), nightly rebuild 04:00.
- **Phase B – 1688 variants**: parser for 1688 page source / scraper JSON (skuProps + skuInfoMap),
  Chinese→English option names/values, "1688 matches" → *Find variants* (link or pasted source) and
  *Create variants* (cost = CNY price × rate + cargo), listing action *Find on 1688 (AI)* (Gemini vision →
  Chinese search words + 1688 search links), `POST /api/sourcing/offers` for n8n (Bearer `SOURCING_API_TOKEN`).
  1688 login/slider checks are never bypassed: the user pastes page source instead.
- **Production smoke test (2026-12-04)**: full `docker-compose.prod.yml` stack on this PC with
  `docker/prod/compose.localtest.yml` (Caddy `tls internal` on 8443 app / 8444 n8n / 8445 storefront).
  All 7 containers healthy; `/up`, `/admin/login`, `/api/shop/catalog`, `/auth/pending`, n8n → 200; secure cookies;
  migrations + seeders ran; product → catalog → `storefront:build` → product page served by Caddy; auto-posting worked.
  Fixed: storefront-dist volume (permission denied as www-data) and queue/scheduler healthchecks (inherited
  FrankenPHP admin check). Torn down afterwards (`down -v`).
- **ARM64 (Oracle A1)**: `docker buildx build --platform linux/arm64` of docker/prod/Dockerfile **succeeded** (2026-12-04, ~48 min under QEMU on this PC; on a real A1 it is much faster). Image runs under arm64: `php artisan --version` OK; extensions loaded: pdo_mysql, redis, intl, zip, gd, bcmath, pcntl, opcache, exif. Image was not pushed anywhere.
- **Sheet migration**: `php artisan shop:import-sheet file.xlsx [--dry-run]` imports the Google Sheet export
  (Products / Stock In / Orders) with original dates, cancelled & returned orders, idempotent, unknown-SKU summary.
- **n8n**: `deploy/n8n/photo-to-1688-matches.json` (Telegram TEST bot → Gemini keywords → Apify 1688 search →
  `/api/sourcing/offers` → Telegram reply), placeholder credentials, verified it imports into a clean n8n;
  Burmese guide `deploy/n8n/README.md`. Not imported into the running n8n.
- **Marketplace connections** (replaces Apps Script ApiSync.gs): `app/Marketplace/{TikTok,Shopee,Lazada}Client.php`
  (TikTok API 202309, Shopee v2, Lazada TH; signing, auth URL, token get/refresh), `MarketplaceSync` (orders since last
  sync − 3 days, first run 30 days; upsert keyed by platform + order no + seller SKU (`sales_order_lines.external_sku`);
  status moves Open→Shipped→Completed, Cancelled/Returned use the existing cancel()/markReturned() so stock and the
  sale journal entry are reversed automatically; unknown SKUs → order skipped and listed), `platform_stocks` snapshot,
  Admin-only page *Settings → Marketplace connections* (Authorize / Re-authorize, status, Sync now, Disconnect,
  platform-vs-ERP stock table with "only mismatches" filter), `GET /marketplace/callback` (state/p = tiktok|shopee|lazada,
  Admin login required), `php artisan marketplace:sync [platform] [--no-stock]` hourly, expiry alert once a day when a
  refresh token has < 14 days left (Telegram and/or email, separate alert bot — not the live management bot).
  Keys only from `.env`; each platform is off while its keys are empty; tokens encrypted in `platform_tokens`.
  Tests fake all HTTP (`Http::preventStrayRequests`); **no real API call has been made yet**.
- **VAT 7% (optional, OFF)**: settings `vat_registered` (0) and `vat_rate` (7). When on, prices are treated as
  VAT-inclusive: sales → 41xx net + 2201 Output VAT; platform fees and expenses → net + 1301 Input VAT.
  Purchases (imports) are not split (import VAT is paid at customs on its own document).
- Tests: 47 passing (`php artisan test`).

## Resume point (exact next steps)
1. Deploy when the Oracle VM exists: follow README → Production. Use sslip.io hostnames until a domain is bought.
   Then: `shop:admin`, fill Settings, export the Google Sheet as .xlsx and run `shop:import-sheet --dry-run` then for real.
   Import the n8n workflow (deploy/n8n) with the TEST bot first.
2. Optional: host `storefront-dist/` (Cloudflare Pages / Netlify free, or uncomment the Caddy block in
   `docker/prod/Caddyfile` and mount the folder).
3. Optional: n8n workflow that sends 1688 offers to `/api/sourcing/offers`; point the Telegram Mini App at
   `/api/shop/catalog`.
4. Marketplace go-live: create the partner apps, put the keys in `.env.production`, register
   `https://<APP_DOMAIN>/marketplace/callback` as redirect URL, sign in as Admin → Settings → Marketplace connections →
   Authorize each shop → Sync now. Check "SKUs not in the ERP" and the stock comparison table.
   First real run = first real test of the protocols (unit tests only use faked responses); if a platform answers with
   an error it is shown on the card (`last_error`). Make sure seller SKUs on the platforms equal ERP SKUs.
   Stop the old Apps Script ApiSync trigger after the ERP sync is confirmed, so orders are not counted twice in the sheet.
5. Nice-to-have later: return/refund APIs (TikTok returns are separate endpoints, not synced yet), pushing ERP stock
   back to the platforms, year-end closing entry,
   per-warehouse stock valuation, dashboards for marketing.

## Placeholders the owner fills in (never commit real values)
- `.env` / `.env.production`: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GEMINI_API_KEY`,
  `SOURCING_API_TOKEN`, `N8N_ENCRYPTION_KEY`, DB/Redis passwords, `APP_KEY`, `APP_DOMAIN`, `N8N_DOMAIN`.
- Marketplace (`.env` only): `TIKTOK_APP_KEY`, `TIKTOK_APP_SECRET`, `TIKTOK_SERVICE_ID`, `SHOPEE_PARTNER_ID`,
  `SHOPEE_PARTNER_KEY`, `LAZADA_APP_KEY`, `LAZADA_APP_SECRET`; optional alerts `ALERT_TELEGRAM_BOT_TOKEN`,
  `ALERT_TELEGRAM_CHAT_ID`, `ALERT_EMAIL` (email also needs `MAIL_*`). Optional `MARKETPLACE_CALLBACK_URL`
  (default `APP_URL/marketplace/callback`).
- Admin → Settings: `vat_registered` (0/1), `vat_rate` (7).
- Admin → Settings: `shop_name`, `shop_tagline`, `contact_line`, `contact_telegram`, `page_tiktok/shopee/lazada`,
  `storefront_url`, `accounting_lock_date`, `expense_paid_from`.
- First Admin account: owner runs `php artisan shop:admin` and types the password.

## Open questions for the owner
- Domain name (later) — sslip.io works for now.
- Is the shop VAT-registered? VAT split is built but OFF (`vat_registered` = 0) until the owner answers.
- Shopee: live host is `partner.shopeemobile.com`; for the Shopee sandbox set `SHOPEE_HOST` in `.env`.
- Which Apify actor to use for 1688 search (free-plan credits are limited).
