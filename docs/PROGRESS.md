# Cactus Shop ERP – progress log

Last updated: 2026-12-04 (Bangkok)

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
- Tests: 34 passing (`php artisan test`).

## Resume point (exact next steps)
1. Deploy when the Oracle VM exists: follow README → Production. Use sslip.io hostnames until a domain is bought.
2. Optional: host `storefront-dist/` (Cloudflare Pages / Netlify free, or uncomment the Caddy block in
   `docker/prod/Caddyfile` and mount the folder).
3. Optional: n8n workflow that sends 1688 offers to `/api/sourcing/offers`; point the Telegram Mini App at
   `/api/shop/catalog`.
4. Nice-to-have later: VAT handling in auto-posting (accounts 1301/2201 exist, not used yet), year-end closing entry,
   per-warehouse stock valuation, dashboards for marketing.

## Placeholders the owner fills in (never commit real values)
- `.env` / `.env.production`: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GEMINI_API_KEY`,
  `SOURCING_API_TOKEN`, `N8N_ENCRYPTION_KEY`, DB/Redis passwords, `APP_KEY`, `APP_DOMAIN`, `N8N_DOMAIN`.
- Admin → Settings: `shop_name`, `shop_tagline`, `contact_line`, `contact_telegram`, `page_tiktok/shopee/lazada`,
  `storefront_url`, `accounting_lock_date`, `expense_paid_from`.
- First Admin account: owner runs `php artisan shop:admin` and types the password.

## Open questions for the owner
- Domain name (later) — sslip.io works for now.
- Is the shop VAT-registered? If yes, auto-posting should split 7% VAT.
