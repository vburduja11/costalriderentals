# Coastal Ride Rentals — launch checklist (spec I10, phase 13)

Nothing here has been deployed. Everything below is either done in the code (✅), waiting on the client (🟣),
or a step to do on the server at go-live (🔧). Live Stripe keys are only ever entered by the client, on the server.

## 1. Done in the code (✅)

- ✅ Staff login with required MFA, roles and permissions on every screen and action, rate-limited login.
- ✅ Security headers on every page: Content Security Policy (our domain, Stripe, Bunny Fonts only), HSTS on HTTPS,
  `nosniff`, `SAMEORIGIN`, strict referrer, permissions policy. Session cookies HTTP-only, SameSite=Lax, HTTPS-only in production.
- ✅ License photos encrypted on the private disk, signed 10-minute links, every view logged, never emailed or in PDFs.
- ✅ Rate limits on search, holds, checkout, manage-booking lookup and codes, contact form, uploads, Stripe webhook.
- ✅ Retention jobs: license photos (`licenses:purge`, rule 4), webhook payloads 90 days, email logs 1 year,
  expired holds and access codes 1 day (`model:prune`), activity log 2 years (`activitylog:clean`).
- ✅ Owner-only customer data request on the customer page: "Export their data" (JSON) and "Remove their personal data"
  (keeps bookings, payments, invoices and signed agreements).
- ✅ Nightly encrypted backup (database + private and public files, never `.env`), kept 30 days, health check each morning.
- ✅ Counter iPad "Lock" button, and it locks itself after 10 minutes without a touch.
- ✅ `composer audit` and `npm audit`: no known vulnerabilities (Dec 8, 2026).
- ✅ Accessibility: axe-core finds no critical or serious issues on 8 customer pages and 6 admin pages
  (`tests/Browser/AccessibilityTest.php`); no JavaScript errors with the CSP on.
- ✅ Full test suite, Pint and Larastan (level 8) pass.

## 2. Waiting on the client (🟣)

- 🟣 Answers to the 27 business rules, then the Owner approves each one in Settings (every "Needs client approval" label disappears).
- 🟣 Lawyer-reviewed rental agreement wording and e-signature consent text (template v2026.1 is a placeholder; the
  agreement PDF refuses to generate in production until approved).
- 🟣 Retention for bookings, payments and agreements (ask the accountant), and rule 4 (license photo retention).
- 🟣 Seller tax ID (Settings › Business details), real logo, real vehicle list and photos, business details.
- 🟣 Hosting confirmed (ChimiCloud), domain, mail server details, and an off-site backup destination.
- 🟣 Stripe account confirmed for vehicle rental; ask Stripe about extended authorization (long deposit holds).
- 🟣 Who receives staff emails (bell alerts exist; staff emails and Stripe disputes are not built yet).
- 🟣 Optional: old customers / bookings to import (one-off script, only if needed).

## 3. Go-live on the server (🔧)

1. 🔧 PHP 8.4 with `gd`, `intl`, `bcmath`, `pdo_mysql`; MySQL 8; `mysqldump` available (backups need it).
2. 🔧 `.env` (never in git): `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, a fresh `APP_KEY`
   **written down and stored offline** (losing it makes license photos and encrypted fields unreadable;
   rotate with `APP_PREVIOUS_KEYS`), database, `MAIL_*` for the business's own SMTP server (port 587, TLS),
   `BACKUP_ARCHIVE_PASSWORD` (stored offline too), `BACKUP_NOTIFY_EMAIL`, `BACKUP_DISKS`, `TRUSTED_PROXIES` only if
   the host has a proxy in front.
3. 🔧 The client enters live Stripe keys and the live webhook secret; add the webhook endpoint
   `https://<domain>/stripe/webhook` in the Stripe dashboard.
4. 🔧 `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`,
   `php artisan db:seed --class=RolesAndPermissionsSeeder`, `--class=SettingsSeeder`, `php artisan zips:import`,
   `php artisan staff:create --role=owner`, then `php artisan optimize`.
5. 🔧 Cron: `* * * * * php /path/artisan schedule:run`; queue worker kept running by Supervisor
   (`php artisan queue:work --tries=3`) for emails and PDFs.
6. 🔧 DNS for email: SPF including the mail server, DKIM signing, DMARC policy, a real reply-to. Then press
   "Send a test email" in Settings › Business details.
7. 🔧 HTTPS certificate; check the security headers with `curl -I https://<domain>`.
8. 🔧 Backup restore test (before launch, then every quarter):
   `php artisan backup:run` → copy the newest zip from `storage/app/backups` to a scratch machine → unzip with the
   archive password → import the `.sql` dump into an empty database → copy `storage/app/private` → start the app with
   the same `APP_KEY` → open a booking, an agreement PDF and a license photo.
9. 🔧 Staff training on the iPad: Counter page, check-out / check-in wizard, signing, Lock button.
10. 🔧 One real test booking end to end with a live card, then refund it.

Sign-off: ____________________ (Owner) Date: ________
