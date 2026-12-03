# Cactus Shop ERP – progress log

Last updated: 2026-12-03

## Done
- **Phase A – ERP core**: products/variants (Size, Color), stock ledger, 1688 purchase orders with landed cost,
  TikTok/Shopee/Lazada sales orders with fees and profit, expenses, profit report, Excel/CSV import/export.
- **Phase A – users & access**: roles Admin/Manager/Staff/Accountant/Viewer (Filament Shield), Users page
  (approve/disable/role), Google sign-in (new accounts pending until approved), `php artisan shop:admin`.
  17 tests pass.
- **Production files** (for Oracle Cloud Always Free, arm64): `docker/prod/Dockerfile` (FrankenPHP, PHP 8.5),
  `docker-compose.prod.yml` (app, queue, scheduler, mysql, redis, n8n, caddy), `docker/prod/Caddyfile`,
  `.env.production.example`, `deploy/server-setup.sh`, `deploy/deploy.sh`, `deploy/backup.sh`.
  The production image builds locally (amd64).

## Resume point (exact next step)
1. Smoke-test the prod stack locally: throwaway env file outside the repo, then
   `docker compose -p cactus-prodtest -f docker-compose.prod.yml --env-file <file> up -d app mysql redis`
   and check `curl http://localhost/up` inside `app` (healthcheck uses curl – confirm it exists in the image).
   Check `public/storage` symlink target (build log printed `storagepublic`).
2. Re-run `php artisan test` (RolesSeeder was changed to keep later permission edits).
3. Phase C – double-entry accounting (chart of accounts Thai SME, journals, entries, auto-posting, GL/TB/P&L/BS).
4. Phase D – marketing/SEO + static storefront (`php artisan storefront:build`, brand only, no owner name).
5. Phase B – 1688 size/variant discovery (table `sourcing_candidates` exists).
Commit after each phase without AI trailers; push to origin main.

## Open questions for the owner
- Domains for APP_DOMAIN / N8N_DOMAIN on the Oracle VM.
- Google OAuth client: owner creates it (consent screen External/Testing, add test users, Web client,
  redirect `https://<APP_DOMAIN>/auth/google/callback` and `http://localhost:8088/auth/google/callback`).

## Deploy (summary)
On the VM: clone repo, `bash deploy/server-setup.sh`, copy `.env.production.example` to `.env.production`
and fill it, `bash deploy/deploy.sh`, then `docker compose -f docker-compose.prod.yml --env-file .env.production exec app php artisan shop:admin`.
Open TCP 80/443 in the Oracle VCN security list. Copy the old n8n encryption key into N8N_ENCRYPTION_KEY.
