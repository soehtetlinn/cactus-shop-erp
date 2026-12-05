# Cactus Shop ERP – progress log

Last updated: 2026-12-04 05:25 (Bangkok), verification 05:25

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
- **Owner Telegram bot (core, inside Laravel)**: `app/Telegram/*`, `POST /telegram/webhook` (secret header
  `TELEGRAM_WEBHOOK_SECRET`, 200 at once, work in the queued job `HandleTelegramUpdate`), `php artisan telegram:webhook on|off|info`.
  Owners = `TELEGRAM_OWNER_IDS`. Non-owners: `/id` → their id + hint; other private messages → "🛍 Open shop" web_app button
  (`MINIAPP_URL`, hidden if empty). Owner commands (Burmese, HTML, escaped): `/start` `/help` `/id` `/orders` (today, Asia/Bangkok,
  no cancelled, per platform + total) `/stock` (out + at/below reorder point) `/sync` (runs `marketplace:sync`, replies "✅ done") `/find`.
  Photo/album (grouped by media_group_id, ~3 s, job `ProcessTelegramAlbum`):
  caption starting find/ရှာ/หา (+ optional weight) → Gemini 1688 search words, plus top offers with ¥ price and landed cost
  when `APIFY_TOKEN` + `APIFY_1688_ACTOR` are set (else search links); other caption → DRAFT product (`CaptionParser`: cost / sell /
  stock / sizes / link in EN-MY-TH, Myanmar & Thai digits; Gemini JSON-schema title_th, description_th, name_en, name_my, category;
  photos to the public disk; sizes → Size variants; sell suggested from cost with highest platform fee + `margin_target`, rounded to …9),
  reply with ✅ Approve (active + published; caption stock booked as opening stock when there is one variant) / 🗑 (deletes drafts only);
  no caption → buttons 📦 ပစ္စည်းတင် / 🔎 1688 ရှာ. After each `marketplace:sync`: "🛒 Order အသစ်" messages to owners
  (≤ 10 orders per message, LOW flag); first run only stores the watermark (setting `telegram_order_watermark`).
  **No Telegram API has been called** (no setWebhook, live bot untouched); all tests fake HTTP.
- **Oracle A1 launch helper** (`deploy/oracle/`, files only — nothing was run against Oracle): `cloud-init.yaml`
  (Docker + compose plugin, `deploy` user in the docker group with the same SSH key, 80/443 tcp + 443 udp opened in the
  OCI iptables rules before REJECT and persisted with netfilter-persistent, ufw if active, fail2ban, unattended-upgrades,
  4 GB swap, no SSH passwords, no root login, no secrets), `launch-a1.ps1` + `launch-a1.sh` (read `oci-launch.env`,
  git-ignored; VM.Standard.A1.Flex only, 4/24 → 2/12 → 1/6, name cactus-erp, 100 GB boot, public IP, retries forever on
  Out of host capacity / 500 / TooManyRequests with 60–180 s random waits, refuses if a non-terminated cactus-erp exists,
  prints IP + ssh command), `oci-launch.env.example`, Burmese `README-oracle.md`. Linted: `bash -n`, PowerShell parser, YAML.
- **Listing image cards** (`app/Marketing/ListingImage.php`, GD): square 1080×1080 and vertical 1080×1920 — product photo
  (unchanged, contained) on the brand colour (setting `brand_color`) or an AI scene, Thai title, ฿ price, old price
  (`compare_at_price`) struck through, brand name (`shop_name`) only. Saved to `products/cards/` and `products.listing_images`.
  Made automatically on bot ✅ Approve (sent back to the chat as photos) and by the *Listing images* action on the product page.
  Optional `SceneGenerator` (Cloudflare Workers AI FLUX, `CF_ACCOUNT_ID` / `CF_API_TOKEN`, off when empty): generates an
  EMPTY background only (prompt forbids people, hands, text, logos and the product) and the real photo is placed on top.
  Prod image now installs `fonts-thai-tlwg` for Thai text (Dockerfile change not rebuilt yet; `LISTING_FONT_PATH` overrides).
- **Prod image re-check (2026-12-04 05:15)**: rebuilt amd64 image (the Thai font line had not actually been added to the
  Dockerfile before — fixed, `fonts-thai-tlwg` now installed; Loma-Bold found). Local prod stack via
  `compose.localtest.yml`: app/mysql/redis healthy, `/up` and `/admin/login` 200, schedule shows `marketplace:sync` hourly and
  `storefront:build` 04:00; rendered 1080×1080 and 1080×1920 cards inside the app container with Thai title + price — OK.
  Dev 8088 and n8n 5678 untouched.
- **Verification run (2026-12-04 05:20 Bangkok)**: prod stack again with the local override + throwaway env — all of
  app, mysql, redis, queue, scheduler healthy after 64 s (the worker healthchecks run every 60 s, so they show "starting"
  for the first minute; no change needed). Torn down with `down -v`, throwaway `.env.production` deleted.
- **arm64 rebuild with fonts (2026-12-04)**: `docker buildx build --platform linux/arm64` of docker/prod/Dockerfile
  **succeeded** in ~4 min (cached layers). Under arm64: `aarch64`, Laravel 13.45.0, Loma-Bold.ttf present, GD FreeType
  renders Thai text. Image was removed afterwards and pushed nowhere.
- **docs/GO-LIVE-MM.md**: ordered Burmese go-live checklist (Oracle → ports → .env.production keys → deploy → sslip.io →
  shop:admin → Google OAuth → settings → sheet import → marketplaces → Telegram test/live → n8n → Mini App → static site →
  backups → Apps Script triggers last). Linked from the README.
- Tests: 66 passing (`php artisan test`).
- **Oracle A1 still unavailable (2026-12-05)**: 250+ "Out of host capacity" answers in Singapore since 2026-12-04.
  `launch-a1.ps1` keeps retrying in the background (restarted 17:04 as PID 1644; it stops when the PC sleeps).
- **AMD micro fallback prepared (2026-12-05)**, VM **not created yet** (needs the owner's explicit OK):
  - `deploy/oracle/launch-micro.ps1` creates `cactus-micro`, shape `VM.Standard.E2.1.Micro` only (checked: offered in
    AD-1), newest Ubuntu 24.04 Minimal x86_64, 50 GB boot volume, public IP. A1 100 GB + micro 50 GB stays under the
    free 200 GB. The name is not `cactus-erp`, so the A1 retrier keeps running.
  - `docker-compose.micro.yml` + `docker/prod/Caddyfile.micro`: no n8n; MySQL 8.4 with performance_schema off, 128M
    buffer pool, 30 connections and no binlog; Redis 32 MB; one `worker` runs queue:work and schedule:work;
    FrankenPHP 4 threads; mem_limits mysql 360M / app 280M / worker 200M / redis 48M / caddy 64M.
  - `deploy/micro/server-setup-micro.sh` (2 GB swap with swappiness 10, apt upgrade, unattended-upgrades, key-only SSH,
    iptables 80/443 persisted, Docker with logs capped at 3×10 MB, 03:30 backup cron).
    `init-env.sh <ip>` writes `.env.production` (chmod 600) with random secrets on the server only.
    `ship-image.sh <ip>` builds amd64 on the PC and streams it with `docker save | gzip | ssh docker load`.
    `deploy-micro.sh` runs `up -d`; `backup-micro.sh` does the daily dump.
  - 2026-12-05 19:01–19:24: the owner OK'd creating it, but the AMD micro is also "Out of host capacity" (5 tries).
    `launch-micro.ps1` is now a retrier like the A1 one: log `deploy/oracle/launch-micro.log`, success file
    `MICRO-SUCCESS.txt`. With `-AutoDeploy` it then runs `deploy/micro/auto-deploy.sh <ip>` unattended (setup, ship
    the image, init-env, deploy, HTTPS check, RAM) and stops at the first failing step. Started 19:22 as PID 9712.
  - **PC fallback running (2026-12-05)**: `deploy\pc\start-pc.ps1` (prod stack, project `cactus-pc`, localhost:8091,
    secrets in `C:\Users\dell\cactus-pc\.env.production`) + Cloudflare quick tunnel (owner OK'd 21:22). The URL changes
    on every start; re-run the script after a reboot. Data in volumes `cactus-pc_*`: move it to Oracle later with a
    mysqldump + storage copy.
  - **Telegram → PC ERP (prepared 2026-12-06, live bot NOT switched yet)**: owner said yes to switching
    @cactus_shop_management_bot from Apps Script to the ERP. `deploy\pc\set-secrets.ps1` asks with hidden input for
    TELEGRAM_BOT_TOKEN, TELEGRAM_OWNER_IDS, GEMINI_API_KEY, optional APIFY_TOKEN/APIFY_1688_ACTOR, CF_ACCOUNT_ID/CF_API_TOKEN
    (UTF-8 without BOM), restarts, runs local webhook tests, saves the current webhook URL to
    `cactus-pc\WEBHOOK-ROLLBACK.txt`, then switches only after the owner types YES (marker `TELEGRAM-ON`).
    `start-pc.ps1` re-points the webhook to each new tunnel link once switched. Undo: `deploy\pc\telegram-rollback.ps1`.
    Local test with a dummy token in a throwaway container: no/wrong secret 403, right secret 200, a stranger in a group
    is ignored, no failed jobs. `deploy\pc\import-sheet.ps1` imports the owner's .xlsx export (dry run first).
    The only .xlsx found in Downloads is `shop-stock-template.xlsx` (3 sample products) - not imported.
  - Local test on the PC (amd64 image, throwaway env): all services healthy, `/admin/login` and `/up` 200. RAM:
    mysql 198 MB, worker 107 MB, app 92 MB, caddy 11 MB, redis 8 MB, about 415 MB in total. Torn down with `down -v`.

## Resume point (exact next steps)
**Start here: [docs/GO-LIVE-MM.md](GO-LIVE-MM.md)** — the owner's ordered go-live checklist.

0a. Faster path, once the owner OKs it: `deploy\oracle\launch-micro.ps1`, then from Git Bash:
    `scp -i ~/.ssh/oracle_cactus deploy/micro/server-setup-micro.sh ubuntu@IP:` and
    `ssh ... bash server-setup-micro.sh`, then `bash deploy/micro/ship-image.sh IP`.
    On the VM: `cd ~/cactus && bash deploy/micro/init-env.sh IP && bash deploy/micro/deploy-micro.sh`,
    then `docker compose -f docker-compose.micro.yml --env-file .env.production exec app php artisan shop:admin`.
0. Create the VM: follow `deploy/oracle/README-oracle.md` (OCI CLI + API key, fill `oci-launch.env`, run
   `deploy\oracle\launch-a1.ps1` and leave it running until A1 capacity frees up; add Ingress 80/443 in the Security List).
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
5. Telegram bot go-live (manual, in this order): BotFather TEST bot → `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`,
   `TELEGRAM_OWNER_IDS` (send `/id` to learn yours) in `.env.production` → deploy with https → `php artisan telegram:webhook on`
   → `info` → try `/orders`, a photo with a caption, `find 200g`. Only then swap in the live @cactus_shop_management_bot token
   and run `telegram:webhook on` again (this replaces the Apps Script webhook, so the old bot stops).
   With several sizes, caption stock is not booked (enter stock per size in the ERP).
6. Later (old bot features left out on purpose): slide templates, video generation; AI scenes exist only as optional
   empty backgrounds (no background removal / product cut-out yet). Rebuild the prod image once to pick up the Thai fonts.
7. Nice-to-have later: return/refund APIs (TikTok returns are separate endpoints, not synced yet), pushing ERP stock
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
- Optional images (`.env`): `CF_ACCOUNT_ID`, `CF_API_TOKEN` (Workers AI), `LISTING_FONT_PATH`; Settings: `brand_color`.
- Oracle (`deploy/oracle/oci-launch.env`, local only): compartment, subnet, image, AD, SSH public key path.
- Telegram bot (`.env` only): `TELEGRAM_BOT_TOKEN` (TEST bot first), `TELEGRAM_WEBHOOK_SECRET`, `TELEGRAM_OWNER_IDS`,
  optional `MINIAPP_URL`, `APIFY_TOKEN`, `APIFY_1688_ACTOR`; `GEMINI_API_KEY` is used for titles and 1688 words.
- Admin → Settings: `shop_name`, `shop_tagline`, `contact_line`, `contact_telegram`, `page_tiktok/shopee/lazada`,
  `storefront_url`, `accounting_lock_date`, `expense_paid_from`.
- First Admin account: owner runs `php artisan shop:admin` and types the password.

## Open questions for the owner
- Domain name (later) — sslip.io works for now.
- Is the shop VAT-registered? VAT split is built but OFF (`vat_registered` = 0) until the owner answers.
- Shopee: live host is `partner.shopeemobile.com`; for the Shopee sandbox set `SHOPEE_HOST` in `.env`.
- Which Apify actor to use for 1688 search (free-plan credits are limited).
