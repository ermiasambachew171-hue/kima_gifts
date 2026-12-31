# Kima Gifts — Yegara Host cPanel deployment

## 1. Hosting requirements

Confirm the Yegara plan provides:

- PHP 8.3 or newer with `gd`, `intl`, `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, and `fileinfo`. `ext-intl` is required by the locked dependencies and localized storefront.
- MySQL 8.0+ and a database user with permission to create/alter tables.
- HTTPS, cPanel cron, writable `storage/` and `bootstrap/cache/`, and symbolic-link support for public uploads.
- Web/PHP-FPM upload limits that accommodate proof media. The application allows up to 8 MiB per image and 80 MiB per video; a 2 MB PHP limit rejects these files before Laravel receives them. Verify the web SAPI values, not only CLI values.
- Apache `mod_rewrite` and permission to use the supplied `.htaccess` files.

Node.js, Redis, Supervisor, and queue daemons are **not** required on the server. Vite assets and Composer dependencies are built before upload. Sessions use MySQL, cache uses files, and queues run synchronously.

## 2. Prepare a reproducible release locally

Use a staging database and staging `.env`, never the production database.

```bash
composer install
cp .env.production.example .env
# Replace every placeholder and generate a unique APP_KEY.
php artisan key:generate
php artisan migrate --force
php artisan test
npm ci
npm run typecheck
npm test
npm run test:php-syntax
npm run build
php artisan filament:assets
npm audit --audit-level=high
```

Commit the generated `composer.lock` and the validated source changes before packaging. The lock file is required for a reproducible release.

**Warning:** the test suite uses `RefreshDatabase`. Never run `php artisan test`, `migrate:fresh`, or `db:wipe` with production credentials.

When PHP, Composer, Node, and a validated local `.env` are available, create the upload archive with:

```bash
./scripts/build-shared-hosting.sh
```

The script creates `dist/kima-gifts-shared-hosting.zip`. It includes `vendor/` without development packages, the compiled `public/build/`, and the Filament assets published by `php artisan filament:assets`; it excludes `.env`, Node modules, logs, sessions, uploaded `storage/app/public` and private `storage/app/private` media, public symlinks, and stale caches. It does not run PHPUnit, migrations, Chapa, or browser tests.

## 3. Upload and choose the document root

### Recommended: document root points to `public/`

1. Upload and extract the archive to a path such as `/home/USER/kima_gifts`.
2. In cPanel, set the domain/addon domain document root to `/home/USER/kima_gifts/public`.
3. Keep `app/`, `vendor/`, `storage/`, `.env`, and all other project files outside that document root.

This is the preferred layout. Laravel's supplied `public/.htaccess` handles storefront and admin routes.

### Fallback: cPanel forces `public_html` as the document root

Extract the **whole project** directly into `public_html`; do not move only the contents of `public/`. The project-root `.htaccess` denies direct requests for environment/Composer/CLI files and rewrites requests to `public/`.

This fallback is less desirable than isolating the application from the document root. If it causes a 500 error, ask Yegara to enable the required Apache overrides or use the recommended document-root layout instead.

## 4. Configure production environment

Create `.env` in the project root on the server from `.env.production.example`. The archive deliberately does not contain a real `.env`. Replace every placeholder, especially:

| Setting | Required value |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | Canonical HTTPS origin, without a trailing slash |
| `APP_TIMEZONE` | `Africa/Addis_Ababa`; keeps delivery-date cutoffs aligned with the storefront around UTC midnight |
| `APP_KEY` | Unique key generated with `php artisan key:generate` |
| `DB_*` | Yegara MySQL 8 database and credentials |
| `TRUSTED_PROXIES` | Actual cPanel/CDN proxy IPs; use `127.0.0.1` only when Apache connects directly from localhost |
| `SESSION_*` | `SESSION_DRIVER=database` and `SESSION_SECURE_COOKIE=true` behind HTTPS |
| `CACHE_STORE` / `QUEUE_CONNECTION` | `file` / `sync` |
| `MAIL_*` | Verified Yegara/mail-provider SMTP credentials and sender |
| `MAIL_TO_ADDRESS` | Monitored Kima Care inbox for validated Contact-form messages |
| `ADMIN_*` | Unique admin email and a unique password of at least 16 characters |
| `CHAPA_*` | Keys and mode from the same Chapa test or live environment |
| `CHAPA_DEMO_ENABLED` | Always `false` in production; the simulator also refuses production, non-local, live-mode, and credentialed runtimes |
| `ARENA_PREVIEW` | `false`; never enable the embedded-preview session cookies on the public production site |

Set these exact Chapa URLs, replacing the origin with the canonical `APP_URL`:

```text
CHAPA_CALLBACK_URL=https://www.your-domain.example/payment/chapa/callback
CHAPA_RETURN_URL=https://www.your-domain.example/payment/chapa/return
CHAPA_WEBHOOK_URL=https://www.your-domain.example/webhooks/chapa
```

In the Chapa dashboard, register `https://www.your-domain.example/webhooks/chapa`, choose **Chapa Signature** authentication, and generate a random secret hash. Put that same hash in `CHAPA_WEBHOOK_SECRET`; it is separate from the Chapa API secret key. The endpoint verifies the lowercase hexadecimal HMAC-SHA256 of the exact raw request body in `x-chapa-signature` before parsing the payload. The legacy optional `chapa-signature` secret HMAC is also supported. Use HTTPS; the CSRF exclusion does not bypass signature verification. Payment notifications still trigger an independent server-side Chapa verification before any order change.

Every webhook attempt is durably recorded in `chapa_webhook_calls`, including rejected signatures and validation/provider failures. Audit history begins when this release and migration are deployed; earlier unlogged deliveries are not backfilled and must be reconciled through their saved payment references and fresh Chapa verification. Authenticated deliveries are deduplicated by a credential-, environment-, and raw-body-scoped hash. `delivery_count`, `first_received_at`, and `last_received_at` show repeated deliveries; an identical completed delivery receives its stored response without another provider call or fulfillment. Retryable provider failures can be processed again, while a stale `processing` marker becomes retryable after `CHAPA_WEBHOOK_PROCESSING_TIMEOUT` seconds (default `300`, minimum `30`). Invalid signatures are logged without parsing or retaining their event payload. Request JSON is sanitized before storage; authorization secrets, signatures, passwords, PINs, OTPs, USSD values, and card data are redacted. Full payloads, IP addresses, and user agents are visible only in authorized admin detail views.

Open **Operations → Chapa Webhooks** at `/admin/chapa-webhook-calls` to inspect delivery state, sanitized request JSON, independent verification JSON, processed order/transaction state, and the exact HTTP response. Super admins, operations managers, and finance auditors can view audits; only super admins and operations managers can use **Re-verify with Chapa**. The same functions are available to authenticated, authorized roles as JSON: `GET /api/v1/admin/chapa-webhooks`, `GET /api/v1/admin/chapa-webhooks/{id}`, and `POST /api/v1/admin/chapa-webhooks/{id}/reverify`. An authorized customer’s existing `POST /payment/chapa/verify` response now includes safe `verification` details and a `webhook` summary; `webhook.received=false` means no authenticated webhook has been associated with that order. These responses do not expose the admin-only request payload.

Payment events are verified before fulfillment. Payout notifications are recorded as `ignored` and never change orders. V2 refund notifications are recorded and returned as `422` for manual reconciliation because their payment notification does not include the separate refund reference required by Chapa’s Verify Refund API; never treat them as a new payment or apply a refund without that independent refund verification. V1 charge refund/reversal events continue through the existing verified refund workflow.

The application’s payload contract is explicit: v1 sends a decimal-string `amount`, `currency`, `tx_ref`, customer fields, `customization[title]`/`[description]`, and `meta[payment_reason]`/`[invoices]`; v2 sends an integer minor-unit `amount`, `currency`, a maximum-20-character `merchant_reference`, `customer`, `return_url`, the same customization fields, and order/payment-reason metadata. When retrying an ambiguous v2 initialization, the application reuses the merchant reference as the `Idempotency-Key`. Verification must match the attempt and order amount, currency, reference, and mode. For v2, either the reported gross `amount` must exactly equal both expected amounts, or gross `amount` minus the explicitly reported, nonnegative integer-minor-unit `service_fee` must exactly equal both. The application never infers a fee from the difference; missing, malformed, negative, or inconsistent fee details fail closed. A browser callback or an `initialized`/pending status is not proof of payment. When reconciling an existing attempt after a fix, re-verify its saved Chapa reference and inspect the provider’s gross amount and `service_fee`; do not create another live attempt or manually mark the order paid. Never log or store card PIN, OTP, or USSD credentials.

Start with test credentials and `CHAPA_MODE=test`. Do not mix a test secret with live mode or vice versa. Switch all Chapa values to live only after the staging/test checklist passes. Keep `CHAPA_DEMO_ENABLED=false`: setting it to `true` does not override the simulator's production and credential gates. The local simulator requires `APP_ENV=local`, test mode, blank public/secret keys, and an explicit `CHAPA_DEMO_ENABLED=true`; it must never be used as a production payment fallback.

Set `MAIL_TO_ADDRESS` to a monitored Kima Care inbox, separately from the sender identity in `MAIL_FROM_ADDRESS`. It is used **only** for validated Contact-form messages; it must never become a global recipient for customer receipts, welcome messages, or password resets. Contact submissions are validated and throttled, then sent synchronously with the customer as reply-to. A mail transport failure must remain visible as a failed request rather than a false success message.

For SMTP, use plain environment values without `http://`, `mailto:`, or markdown/link formatting. A port-465 implicit-TLS configuration looks like this (replace the placeholders locally and never commit the real password):

```text
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_USERNAME="hello@example.com"
MAIL_PASSWORD="replace-with-the-provider-secret"
MAIL_SCHEME=smtps
MAIL_ENCRYPTION=ssl
MAIL_TIMEOUT=30
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"
MAIL_TO_ADDRESS="care@example.com"
```

`MAIL_SCHEME` takes precedence over the legacy `MAIL_ENCRYPTION` fallback. If both are blank, port `465` automatically uses `smtps`. For STARTTLS on port `587`, use `MAIL_SCHEME=smtp`, `MAIL_ENCRYPTION=tls`, and `MAIL_REQUIRE_TLS=true`; leave `MAIL_AUTO_TLS=true` unless the provider documents otherwise. The sender address must be authorized by the mail provider and will normally match the SMTP username. Do not disable certificate verification to work around a connection error.

After changing any `MAIL_*` value, rebuild the configuration cache with the commands below; an old cached `MAIL_MAILER=log` or old SMTP host will otherwise remain active. Customer mail is synchronous: registration and checkout can continue after a transport failure, but the warning/log must be investigated rather than treated as delivered mail. Check `storage/logs/laravel.log` for the exact SMTP error and the `Customer email could not be sent` context (`welcome`, `order_received`, `payment_confirmed`, or `order_status_updated`). Order-accepted email is enabled by default in the admin transition action and can be opted out per transition. Never post or commit the SMTP password while troubleshooting.

After every `.env` change, clear and rebuild caches from the project root:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize
```

### PHP limits and private temporary uploads

Set the **web/PHP-FPM** `upload_max_filesize` and `post_max_size` high enough for the largest proof file plus multipart overhead. A 2 MB limit is insufficient for the advertised media limits. `128M` is a practical starting point for one maximum-size file, but confirm the hosting-supported values and test the actual file; larger multi-file requests need a correspondingly larger post limit. CLI `php -i` can report different values from the web server.

Keep `FILESYSTEM_DISK=local` and `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local`. Temporary uploads and original delivery proof must never inherit the public disk. If the browser reports `The files.0 failed to upload`, check these web PHP limits, the PHP temporary directory, and web-server request limits before changing application validation. Do not weaken MIME, size, ownership, or consent checks as a workaround.

## 5. Permissions, database, and first admin

From the project root in cPanel Terminal or the SSH facility included with the plan:

```bash
php artisan storage:link
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan db:seed --class=AdminUserSeeder --force
```

Run the admin seeder only when creating or deliberately resetting the initial admin. It rejects the local fallback, template placeholders, and passwords shorter than 16 characters in production. Add real catalog content through Filament; run `CatalogSeeder` or `ShowcaseSeeder` only when demo content is explicitly wanted.

Make `storage/` and `bootstrap/cache/` writable by the PHP/web-server user. Prefer the hosting account's recommended group permissions rather than world-writable `777`. If `storage:link` fails, ask Yegara to enable symlinks; public product, artist, and **approved showcase copies** depend on `public/storage` being a symbolic link to `storage/app/public`, not a real placeholder directory. Original delivery proof stays in `storage/app/private` and is served only through authorized, expiring signed URLs; never move it into public storage to fix a showcase image.

Verify the link after deployment:

```bash
ls -ld public/storage
readlink -f public/storage
ls -l public/storage/showcase
```

If `public/storage` is a real directory, first run `find public/storage -mindepth 1 -maxdepth 1 -print`. If it is empty, `rmdir public/storage` is safe (it refuses non-empty directories), then run `php artisan storage:link`. If it contains anything, stop and preserve it for inspection rather than deleting or overwriting it. A 403 can also come from Apache symlink/hotlink rules; in that case provide Yegara the exact URL, `namei -l public/storage/showcase`, and the corresponding Apache error-log entry.

**Package-image decision:** this release intentionally adds no standalone Surprise Package image upload or table column. Gift bundles use their product/occasion imagery and service tiers are configurations rather than physical products. A standalone package image would require a separately approved migration, validated upload, serializer/storefront consumer, and tests; its absence is not a broken public-media URL. The media repair covers the existing product, artist, category, occasion, and approved-showcase fields only.

For subsequent releases, run `php artisan migrate --force`. Whenever a release adds or changes Filament resources or role permissions, also run `php artisan db:seed --class=RolePermissionSeeder --force`; this synchronizes the versioned role permissions without resetting the admin user. Do not run `AdminUserSeeder` or the demo seeders unless a reset is explicitly intended.

Shield permissions are versioned in `RolePermissionSeeder` and policies. After changing Filament resources, run `php artisan shield:generate --all` in a **non-production** environment, review the resulting permissions, update the versioned seeder, and test each role. Do not run destructive Shield commands in production.

## 6. Cron and synchronous queues

Add this cPanel cron entry, replacing the path with the actual project root:

```cron
* * * * * cd /home/USER/kima_gifts && php artisan schedule:run >> /dev/null 2>&1
```

No queue worker is needed while `QUEUE_CONNECTION=sync`. If a queue is introduced later, use a hosting-supported scheduler rather than assuming Redis, Supervisor, or a persistent daemon is available.

## 7. Required staging and go-live verification

Complete these checks on staging first:

- [ ] `php artisan about` and `php artisan migrate:status` use the intended PHP and MySQL environment.
- [ ] Homepage, catalog, product options, packages, artist profiles, moments, login/register, and dashboard load over HTTPS with no mixed-content errors.
- [ ] All four roles have only their intended Filament/Shield access; financial reports require `view_financial_reports`.
- [ ] As a super admin and as a catalog/artist manager, open **Artists → edit → Individually priced services** and verify per-artist ETB/USD controls; open **Artist Services**; and open **Surprise Packages → create/edit** to verify Standard/VIP/VVIP, the VIP/VVIP default artist service, and per-package Delivery / equipment ETB/USD fields. Confirm operations managers and finance auditors still cannot open these catalog resources.
- [ ] Cart and currency survive reload; checkout totals are recalculated from server database prices.
- [ ] Every active occasion has an assigned, complete gift bundle; customers can pair it with an independent tier and eligible non-preset extras. Required options, quantities, removal, aggregate stock, line prices, and checkout totals match the server quote.
- [ ] Multiselect, DatePicker, and phone controls work on mobile and desktop; invalid phone/option/stock input is also rejected server-side.
- [ ] Privacy and Terms open from checkout/registration without clearing entered data, and modal copy matches the standalone legal pages.
- [ ] Reduced-motion mode disables golden drift/pointer transforms and mobile-navigation motion; the bottom navigation remains usable at narrow widths.
- [ ] Two checkouts cannot book the same artist/date; admin unavailability dates are honored. Exact rules are keyed by artist, date, gift bundle, service tier, and artist service; gift items/options are quote-validated but are not rule identity. Legacy artist-wide blocks and active bookings still apply, while cancelled orders are excluded.
- [ ] A Chapa **test** payment redirects to Chapa, returns successfully, and is independently verified for reference, amount, currency, and mode.
- [ ] A fast/pending Chapa return never fulfills the order; authorized tracking retries eventually verify it, while an unauthorized return receives no order session or private redirect.
- [ ] Repeating checkout or delivering the same webhook does not create another order/payment attempt, decrement stock twice, or duplicate fulfillment history.
- [ ] A signed Chapa test webhook creates an admin audit row with sanitized request JSON, independent verification JSON, processed state, and the returned HTTP response. Repeating the identical raw delivery increments `delivery_count` without a second provider verification; a temporary provider failure can be retried successfully.
- [ ] An invalid webhook signature returns `401`, creates a rejected audit row without retaining the untrusted payload, and leaves the order unchanged. Authorized customer verification shows `webhook.received` accurately, and admin JSON/UI access is denied to unauthorized users.
- [ ] Demo routes return 404 in production and whenever Chapa credentials are present; demo success makes no Chapa HTTP request and is always labeled as no-charge simulation. Demo and Chapa checkout keys cannot be switched.
- [ ] Cancelling an order restores committed stock exactly once; completed/cancelled orders cannot be transitioned again, and cancellation alone never marks a payment refunded.
- [ ] Browser callback fields alone cannot mark an order paid; invalid webhook signatures are rejected before verification.
- [ ] Tracking rejects wrong credentials, accepts the matching buyer email or phone, and JSON tracking omits exact addresses and internal costs.
- [ ] Delivery proofs use expiring signed URLs; unsigned/tampered media requests fail, and public showcase copies require explicit recorded consent.
- [ ] Publish a consented test proof and verify both its quote and image/video on `/moments`; confirm the original in **Order → Delivery proof** uses a signed private URL. Reopening **Upload Delivery & Reaction Proof** starts a blank new-entry form by design.
- [ ] Feedback is accepted only for an authorized completed order.
- [ ] Finance auditors cannot invoke operational quick actions; manual confirmation requires reference, note, and explicit confirmation; delivery/artist changes write audits and artist conflicts are rejected.
- [ ] Contact validation, throttling, recipient delivery, and customer reply-to work through the configured SMTP sender; static preview never claims delivery.
- [ ] Order confirmation mail arrives through the configured SMTP sender.
- [ ] `/.env`, Composer metadata, storage files, and the project CLI bootstrap are not publicly downloadable.

Only then configure live Chapa keys/mode and make a small real purchase. Verify the amount and order in both Kima and Chapa, then perform a controlled refund and confirm payment/inventory handling through the applicable independently verified refund workflow. Keep the admin payment field read-only; never type `paid` or `refunded` into Filament, and reconcile V2 refund notifications manually when their separate refund reference is unavailable.

## 8. Updates and rollback

1. Back up the database and the current project files.
2. Enable maintenance mode and upload the new release without overwriting the server `.env` or uploaded media in `storage/app/public` and `storage/app/private`.
3. When upgrading from a release that stored proofs publicly, back up and copy `storage/app/public/proof` to `storage/app/private/proof`, preserve the existing `proof/...` database paths, and fix permissions. Do not move catalog or approved-showcase media. Verify signed proof delivery, then remove the old public copies.
4. Run `php artisan optimize:clear` and `php artisan migrate --force`. If the release adds or changes resources or permissions, also run `php artisan db:seed --class=RolePermissionSeeder --force`. Rebuild the config, route, view, and Filament caches listed in section 4. Uploading files alone does not refresh Filament's cached panel components or PHP OPcache; `optimize:clear` includes `filament:optimize-clear`, and OPcache must be reset through the hosting control panel when available.
5. Run the staging smoke checks—including the admin pricing controls above—disable maintenance mode, and monitor `storage/logs/laravel.log`.
6. Keep the previous release and database backup for rollback. Use backward-compatible migrations; do not use `migrate:fresh` as a deployment or rollback strategy.

## 9. Common issues

- **500 after upload:** check PHP version/extensions, file permissions, `storage/logs/laravel.log`, and Apache overrides.
- **419/CSRF or secure-cookie problems:** align `APP_URL`, HTTPS, trusted proxy IPs, and the canonical domain.
- **Chapa 401/422:** check that keys and `CHAPA_MODE` belong to the same environment and that webhook secrets match exactly. Open **Operations → Chapa Webhooks** to compare the sanitized request, verification amount/currency/reference/mode, processed state, and error for that delivery.
- **Webhook 401:** verify the raw-body/`x-chapa-signature` HMAC configuration (or the legacy `chapa-signature` mode); never disable signature verification to make a test pass. The rejected attempt is visible in the admin audit with no untrusted payload retained.
- **Webhook stays `processing` or `pending`:** inspect `processing_started_at`, `last_received_at`, and the provider error in the audit. Identical completed deliveries return their stored response; retryable failures and markers older than `CHAPA_WEBHOOK_PROCESSING_TIMEOUT` can be processed again. Authorized operations users can use **Re-verify with Chapa** rather than creating a new payment attempt.
- **Payment verified but inventory review required:** restock or correct the product, then advance the paid order through the protected workflow; do not create another payment attempt.
- **Admin CSS/JS return 404:** run `php artisan filament:assets` after Composer install/update and include the generated `public/css/filament`, `public/js/filament`, and `public/fonts/filament` files in the release.
- **New admin resources or form sections are missing after upload:** first confirm that production is running the intended release, not an older default-branch deployment. Then run `php artisan optimize:clear`, rebuild the caches in section 4, and reset PHP OPcache through the hosting control panel when available. If the release adds permissions, run `php artisan db:seed --class=RolePermissionSeeder --force`. Do not weaken role policies to work around a stale release.
- **Images return 404:** repair the `public/storage` symlink and public-disk permissions. Private proofs instead require a valid, unexpired tracking-issued signature and private-disk permissions.
- **A showcase quote appears but its media returns 403:** confirm `public/storage` is the symlink described above, then check Apache symlink/hotlink rules and the web-server error log. The database record and a readable file alone do not prove the URL maps to that file. Do not expose the private original or use world-writable permissions.
- **Proof URLs return 403:** request a fresh tracking URL; check that `APP_KEY` and `APP_URL` did not change and that the signature has not expired.
- **Mail fails or customers do not receive it:** confirm `MAIL_MAILER=smtp`, plain host/username values, the correct port/TLS scheme, an authorized sender, and a freshly rebuilt config cache. `MAIL_TO_ADDRESS` is only the Contact-form inbox; customer messages must go to their own buyer/account address. Inspect the exact transport exception in `storage/logs/laravel.log` before retrying customer actions or Contact submissions, and rotate any credential that was shared outside the server.
- **Demo checkout is unavailable:** confirm local/non-production environment, explicit demo flag, test mode, and blank Chapa keys. Do not bypass the gate on a deployed site.
