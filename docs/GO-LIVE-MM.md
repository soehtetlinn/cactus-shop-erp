# Go-live checklist (မြန်မာ) — အစဉ်လိုက် လုပ်ရန်

ဒီစာရွက်က ဆိုင်ပိုင်ရှင် ကိုယ်တိုင် လုပ်ရမယ့် အဆင့်တွေ အကုန်ပါ။ **အပေါ်ကနေ အောက်ကို အစဉ်လိုက်** လုပ်ပါ။
Password / token / key တွေကို ဒီဖိုင်ထဲ (သို့) git ထဲ ဘယ်တော့မှ မရေးပါနဲ့ — server ပေါ်က `.env.production` ထဲမှာပဲ ထည့်ပါ။

အောက်မှာ `<IP>` = VM ရဲ့ public IP (ဥပမာ `140.245.1.2`)၊ `<IP-dash>` = dash နဲ့ (ဥပမာ `140-245-1-2`)။

---

## အဆင့် ၁ — Oracle VM ဖန်တီး (PC ပေါ်မှာ)

1. OCI CLI ထည့်၊ API key ဖန်တီး၊ `oci-launch.env` ဖြည့် — အသေးစိတ်: [deploy/oracle/README-oracle.md](../deploy/oracle/README-oracle.md)
   - Console: **Profile (ညာအပေါ်) → My profile → API keys → Add API key → Download private key → Add** → preview ကို `C:\Users\dell\.oci\config` ထဲ paste။
2. SSH key မရှိသေးရင်:
   ```powershell
   ssh-keygen -t ed25519 -f C:\Users\dell\.ssh\oracle_cactus
   ```
3. Script ကို run ပြီး A1 ရတဲ့အထိ ဖွင့်ထားပါ (Ctrl+C နဲ့ ရပ်):
   ```powershell
   cd C:\Users\dell\projects\cactus-shop
   powershell -ExecutionPolicy Bypass -File deploy\oracle\launch-a1.ps1
   ```
   ရရင် Public IP နဲ့ ssh command ပြမယ်။ ⚠️ Pay As You Go ကို upgrade မလုပ်ပါနဲ့။

## အဆင့် ၂ — Port 80/443 ဖွင့် (Oracle console)

**Networking → Virtual cloud networks → cactus-vcn → Subnets → cactus-public → Security Lists → Default Security List → Add Ingress Rules**
- Source CIDR `0.0.0.0/0`, IP Protocol **TCP**, Destination Port Range `80` → Add
- ထပ်ပြီး `443` (TCP) → Add
(VM ထဲက firewall ကို cloud-init က ဖွင့်ပြီးသား။)

## အဆင့် ၃ — Server ထဲ ဝင်ပြီး repo clone + `.env.production`

```powershell
ssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@<IP>
```
VM ထဲမှာ (cloud-init ပြီးမပြီး: `ls /var/lib/cactus-ready` ရှိရင် ပြီးပြီ):
```bash
git clone https://github.com/soehtetlinn/cactus-shop-erp.git && cd cactus-shop-erp
bash deploy/server-setup.sh        # backup cron (Docker / firewall ရှိပြီးသားဆို ကျော်သွားမယ်)
cp .env.production.example .env.production
nano .env.production
```
Repo က private ဆို GitHub က login မေးမယ် — password အစား **Personal access token** (read-only) သုံးပါ။

Random တန်ဖိုး ထုတ်ရန်: `openssl rand -hex 24` ။ `APP_KEY` အတွက်: `echo "base64:$(openssl rand -base64 32)"`

### `.env.production` key စာရင်း

**မဖြစ်မနေ ဖြည့်ရမယ်:**
| Key | ဘာထည့်မလဲ |
| --- | --- |
| `APP_DOMAIN` | `erp.<IP-dash>.sslip.io` |
| `N8N_DOMAIN` | `n8n.<IP-dash>.sslip.io` |
| `APP_URL` | `https://erp.<IP-dash>.sslip.io` |
| `APP_KEY` | `base64:...` (အပေါ်က command) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD` | random တစ်ခုစီ |
| `N8N_ENCRYPTION_KEY` | random — n8n အဟောင်းကနေ ပြောင်းရွှေ့ရင် **အဟောင်းကို** ထည့် |

**မထည့်လည်းရ (ထည့်မှ အဲဒီ feature ပွင့်မယ်):**
| Key | Feature |
| --- | --- |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Google login (အဆင့် ၇) |
| `GEMINI_API_KEY` (`GEMINI_MODEL`) | AI ခေါင်းစဉ်၊ bot draft၊ 1688 ရှာ |
| `SOURCING_API_TOKEN` | n8n → ERP 1688 offers (random) |
| `TIKTOK_APP_KEY`, `TIKTOK_APP_SECRET`, `TIKTOK_SERVICE_ID` | TikTok Shop sync |
| `SHOPEE_PARTNER_ID`, `SHOPEE_PARTNER_KEY` | Shopee sync |
| `LAZADA_APP_KEY`, `LAZADA_APP_SECRET` | Lazada sync |
| `ALERT_TELEGRAM_BOT_TOKEN`, `ALERT_TELEGRAM_CHAT_ID`, `ALERT_EMAIL` | token သက်တမ်းကုန်ခါနီး သတိပေး |
| `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `TELEGRAM_OWNER_IDS`, `MINIAPP_URL` | Owner bot (အဆင့် ၁၁) |
| `APIFY_TOKEN`, `APIFY_1688_ACTOR` | bot ထဲ 1688 ဈေးနှုန်းပါ ရှာ |
| `CF_ACCOUNT_ID`, `CF_API_TOKEN`, `LISTING_FONT_PATH` | listing ပုံ AI နောက်ခံ / font |
| `MAIL_*` | email ပို့ချင်ရင် |

ကျန်တဲ့ key (`APP_ENV`, `DB_HOST`, `QUEUE_CONNECTION` …) တွေကို မပြင်ပါနဲ့။

## အဆင့် ၄ — Deploy

```bash
bash deploy/deploy.sh
```
ပထမအကြိမ် ၅–၁၀ မိနစ် ကြာမယ်။ ပြီးရင် browser မှာ `https://erp.<IP-dash>.sslip.io/admin` ဖွင့်ပါ (HTTPS certificate ကို Caddy က အလိုအလျောက် ယူတယ်)။

## အဆင့် ၅ — sslip.io hostname စစ်ခြင်း

- `https://erp.<IP-dash>.sslip.io/up` → "Application up" ပေါ်ရမယ်။
- `https://n8n.<IP-dash>.sslip.io` → n8n ဖွင့်ရမယ်။
- မပွင့်ရင်: အဆင့် ၂ (port) နဲ့ `docker compose -f docker-compose.prod.yml --env-file .env.production logs caddy` ကို စစ်ပါ။
- Domain ဝယ်ပြီးရင် `APP_DOMAIN` / `N8N_DOMAIN` / `APP_URL` ပြောင်းပြီး `bash deploy/deploy.sh` ပြန် run။

## အဆင့် ၆ — ပထမ Admin account

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production exec app php artisan shop:admin
```
နာမည်၊ email၊ password ကို ကိုယ်တိုင် ရိုက်ထည့်ပါ။

## အဆင့် ၇ — Google login (မထည့်လည်းရ)

1. console.cloud.google.com → Project အသစ် → **APIs & Services → OAuth consent screen** → External → app name "Cactus Shop", support email → Save → **Publish app**။
2. **Credentials → Create credentials → OAuth client ID → Web application**
   - Authorized redirect URI: `https://erp.<IP-dash>.sslip.io/auth/google/callback`
3. Client ID / Secret ကို `.env.production` ထဲ ထည့် (`GOOGLE_REDIRECT_URI` = အပေါ်က URL) → `bash deploy/deploy.sh`။
4. ဝန်ထမ်း Google နဲ့ ဝင်ရင် "pending" ဖြစ်မယ် → **Settings → Users → Approve** (role ရွေး)။

## အဆင့် ၈ — ဆိုင် Settings

ERP → **Settings → Settings** မှာ စစ်/ပြင်ပါ:
`shop_name` (brand နာမည်ပဲ — လူနာမည် မထည့်ရ)၊ `shop_tagline`၊ `contact_line`၊ `contact_telegram`၊ `page_tiktok` / `page_shopee` / `page_lazada`၊ `storefront_url`၊
`fee_tiktok` / `fee_shopee` / `fee_lazada`၊ `cny_rate`၊ `cargo_thb_per_kg`၊ `margin_target`၊ `low_stock_threshold`၊ `brand_color`၊
`accounting_lock_date`၊ `expense_paid_from`၊ `vat_registered` (VAT မှတ်ပုံတင်ထားမှ `1`)။

## အဆင့် ၉ — Google Sheet အဟောင်း သွင်းခြင်း

1. Google Sheet → **File → Download → Microsoft Excel (.xlsx)**။
2. PC ကနေ server ဆီ ပို့:
   ```powershell
   scp -i C:\Users\dell\.ssh\oracle_cactus "C:\Users\dell\Downloads\Stock Syncing.xlsx" ubuntu@<IP>:~/sheet.xlsx
   ```
3. Server မှာ — အရင် စမ်း (ဘာမှ မသိမ်း):
   ```bash
   C="docker compose -f docker-compose.prod.yml --env-file .env.production"
   $C cp ~/sheet.xlsx app:/tmp/sheet.xlsx
   $C exec app php artisan shop:import-sheet /tmp/sheet.xlsx --dry-run
   ```
   မသိတဲ့ SKU တွေ ပြရင် Sheet ရဲ့ `Products` ထဲ ထည့်ပြီး ပြန်လုပ်ပါ။
4. အဆင်ပြေရင် တကယ်သွင်း (ထပ် run လည်း မထပ်ဘူး):
   ```bash
   $C exec app php artisan shop:import-sheet /tmp/sheet.xlsx
   ```

## အဆင့် ၁၀ — Marketplace (TikTok / Shopee / Lazada)

1. Partner console တစ်ခုချင်းစီမှာ app ဖန်တီးပြီး Redirect / Callback URL ကို ထည့်ပါ:
   `https://erp.<IP-dash>.sslip.io/marketplace/callback`
   - TikTok Shop Partner Center → App → **Redirect URL**
   - Shopee Open Platform → App → **Redirect URL domain** (`erp.<IP-dash>.sslip.io`)
   - Lazada Open Platform → App → **Callback URL**
2. Key တွေကို `.env.production` ထဲ ထည့် → `bash deploy/deploy.sh`။
3. Platform ပေါ်က **Seller SKU = ERP SKU** ဖြစ်အောင် စစ်ပါ။
4. ERP ကို Admin နဲ့ ဝင် → **Settings → Marketplace connections → Authorize** → ဆိုင် account နဲ့ ခွင့်ပြု → **Sync now**။
   Error ရှိရင် card ပေါ်မှာ ပြမယ်။ "SKUs not in the ERP" နဲ့ stock နှိုင်းယှဉ် ဇယားကို စစ်ပါ။
   နောက်ပိုင်း တစ်နာရီ တစ်ခါ အလိုအလျောက် sync လုပ်မယ်။

## အဆင့် ၁၁ — Telegram bot (test bot အရင်၊ ပြီးမှ live)

1. Telegram → @BotFather → `/newbot` → **TEST bot** ဖန်တီး → token ကို `TELEGRAM_BOT_TOKEN` ထဲ။
2. `TELEGRAM_WEBHOOK_SECRET` = `openssl rand -hex 24`၊ `MINIAPP_URL` (ရှိရင်)။
3. `bash deploy/deploy.sh` ပြီးရင်:
   ```bash
   $C exec app php artisan telegram:webhook on
   $C exec app php artisan telegram:webhook info
   ```
4. Test bot ကို `/id` ပို့ → ရလာတဲ့ id ကို `TELEGRAM_OWNER_IDS` ထဲ ထည့် (ကော်မာခြား) → `bash deploy/deploy.sh`။
5. စမ်း: `/orders`၊ `/stock`၊ ပုံ + `ဝယ် 120 ရောင်း 390 size S,M,L`၊ ပုံ + `find 200g`။
6. အားလုံး အဆင်ပြေမှ **live bot** (@cactus_shop_management_bot) ရဲ့ token ကို `TELEGRAM_BOT_TOKEN` ထဲ ပြောင်း → `deploy.sh` → `telegram:webhook on`။
   ⚠️ ဒါက Apps Script bot ရဲ့ webhook ကို အစားထိုးသွားမယ် (Apps Script bot ရပ်သွားမယ်)။

## အဆင့် ၁၂ — n8n workflow (မထည့်လည်းရ)

1. `https://n8n.<IP-dash>.sslip.io` → owner account ဖန်တီး။
2. **Workflows → Import from file** → `deploy/n8n/photo-to-1688-matches.json` (PC ကနေ ရွေး)။
3. Credentials (Telegram TEST bot, Gemini, Apify, ERP Bearer = `SOURCING_API_TOKEN`) ကို [deploy/n8n/README.md](../deploy/n8n/README.md) အတိုင်း ထည့်ပြီး Config node မှာ `app_url` နဲ့ `apify_actor` ပြင်ပါ → Activate။
   (ERP bot ထဲမှာ `find` ပါပြီးသားမို့ n8n က မဖြစ်မနေ မလိုပါ။)

## အဆင့် ၁၃ — Telegram Mini App ကို Laravel ဆီ ပြောင်းခြင်း

Mini App ရဲ့ code/config ထဲမှာ data `SOURCE` ကို `laravel` ပြောင်းပြီး catalog URL ကို
`https://erp.<IP-dash>.sslip.io/api/shop/catalog` ထားပါ။ Browser မှာ အဲဒီ URL ဖွင့်ရင် JSON ပေါ်ရမယ် (cost/supplier မပါ)။
ပြီးရင် Mini App ကို ဖွင့်ပြီး ပစ္စည်း၊ ဈေး၊ ပုံ မှန်/မမှန် စစ်ပါ။

## အဆင့် ၁၄ — Static website ထုတ်ဝေခြင်း (Cloudflare Pages / Netlify — free)

1. Server မှာ website ထုတ်ပြီး ကူးယူ:
   ```bash
   $C exec app php artisan storefront:build
   $C cp app:/app/storefront-dist ./site && tar czf site.tgz site
   ```
   ```powershell
   scp -i C:\Users\dell\.ssh\oracle_cactus ubuntu@<IP>:~/cactus-shop-erp/site.tgz C:\Users\dell\Downloads\
   ```
2. **Cloudflare Pages:** dash.cloudflare.com → Workers & Pages → Create → Pages → **Upload assets** → `site` folder ကို ဆွဲထည့်။
   (သို့) **Netlify:** app.netlify.com → Add new site → **Deploy manually** → `site` folder ကို ဆွဲထည့်။
3. ရလာတဲ့ URL ကို ERP Settings ရဲ့ `storefront_url` ထဲ ထည့်။ ERP က ညတိုင်း 04:00 မှာ ပြန်ထုတ်တယ် — အသစ်တင်ချင်ရင် 1–2 ကို ပြန်လုပ်ပါ။
   (Server ကနေ တိုက်ရိုက်ပြချင်ရင် `docker/prod/Caddyfile` ထဲက storefront block ကို ဖွင့်လို့ရတယ်။)

## အဆင့် ၁၅ — Backup စစ်ခြင်း

`server-setup.sh` က ညတိုင်း 03:30 backup cron ထည့်ပြီးသား (14 ရက် သိမ်း၊ `~/backups`)။ စစ်ရန်:
```bash
crontab -l | grep cactus-backup
bash deploy/backup.sh && ls -lh ~/backups
```
အရေးကြီးတဲ့ backup ကို တစ်လ တစ်ခါလောက် PC ဆီ ကူးထားပါ:
```powershell
scp -i C:\Users\dell\.ssh\oracle_cactus -r ubuntu@<IP>:~/backups C:\Users\dell\cactus-backups
```

## အဆင့် ၁၆ — (နောက်ဆုံးမှ) Apps Script trigger တွေ ပိတ်ခြင်း

ERP မှာ order / stock / bot အားလုံး ၂–၃ ရက် မှန်ကန်ကြောင်း စစ်ပြီးမှ:
1. script.google.com → Stock Syncing project → ဘယ်ဘက် **Triggers (နာရီ အိုင်ကွန်)** → trigger တစ်ခုချင်းစီ ⋮ → **Delete trigger** (ApiSync, bot, အခြား)။
2. Google Sheet ကို ဖျက်မပစ်ပါနဲ့ — read-only backup အဖြစ် ထားပါ။

✅ ပြီးပါပြီ။ ပြဿနာရှိရင် `docs/PROGRESS.md` မှာ အသေးစိတ် ရှိတယ်။
