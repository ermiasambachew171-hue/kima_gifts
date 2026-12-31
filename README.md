# Kima Gifts

A cross-border and local Ethiopian e-commerce platform for thoughtful gifts, artist-assisted surprises, secure Chapa payments, and seven-stage delivery tracking.

## Stack

- PHP 8.3+, Laravel 13, MySQL 8+
- Vue 3 + TypeScript, Inertia.js (CSR only), Tailwind CSS 4, GSAP/ScrollTrigger
- Vueform Multiselect, Vue DatePicker, vue-tel-input, and libphonenumber-js form controls
- FilamentPHP 5, Filament Shield 4, Spatie Permission
- Vite assets compiled locally; no Node.js runtime required on shared hosting

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure MySQL, admin credentials, mail recipient, and optional Chapa test credentials in .env.
# Keep ARENA_PREVIEW=false for an ordinary local HTTP installation.
php artisan migrate --seed
php artisan filament:assets
php artisan storage:link
npm ci
npm run build
php artisan serve
```

On Windows with Laragon, use PHP 8.3+, MySQL 8+, and Node.js 22 LTS. Run the commands from the project directory in Laragon's terminal. Setting `APP_URL=http://127.0.0.1:8000` and using `php artisan serve --host=127.0.0.1 --port=8000` avoids additional Apache virtual-host configuration; Laragon can supply PHP and MySQL. If `storage:link` requires elevated privileges on Windows, rerun that command from an administrator terminal.

For frontend-only preview development without PHP:

```bash
npm ci
npm run dev:preview
```

The preview adapter uses clearly marked demo data and never represents a real payment. Static-preview checkout and tracking are simulations only; they do not submit orders, send Contact messages, or contact Chapa. Production requests use Laravel routes and database-backed catalog, account, order, and tracking data. Chapa hosted checkout is initialized and verified server-side; browser callback fields alone never mark an order paid.

## Payment modes

**Real Chapa test or live checkout** is the default when the local simulator is disabled. Set matching `CHAPA_PUBLIC_KEY`, `CHAPA_SECRET_KEY`, `CHAPA_MODE`, callback/return URLs, and webhook secret. Every successful return, callback, or webhook re-queries Chapa and validates the reference, amount, currency, and mode before fulfillment. A fast return can produce a retryable pending state; it never marks an order paid by itself. Order-specific return redirects require an existing authorized session; other returners must verify their order number and checkout contact on the tracking page.

**Local demo simulator** is a separate, explicitly gated flow. To try it locally, use all of these values and restart/rebuild the config cache:

```dotenv
APP_ENV=local
CHAPA_DEMO_ENABLED=true
CHAPA_MODE=test
CHAPA_PUBLIC_KEY=
CHAPA_SECRET_KEY=
```

The simulator returns 404 unless every condition holds. It is unavailable in production, in non-local environments, in live mode, or whenever either Chapa key is present. Its successful references begin with `DEMO-`; it makes no Chapa HTTP request and always labels the outcome as a simulation, not a charge or real purchase. Checkout keys are bound to their payload and gateway, so switching between demo and Chapa requires a fresh checkout review rather than reusing the old key.

**Manual offline payment confirmation** is restricted to authorized Filament users with both `update_order` and `advance_order_stage`. It requires an independently verified reference, an audit note, and explicit confirmation. It never calls Chapa and cannot convert a demo order into a real payment.

## Forms and legal information

Reusable wrappers use the installed Multiselect, DatePicker, and international phone libraries. Server-side validation still applies, including international phone rules, explicit gift options, aggregate stock across locked gifts and extras, occasion eligibility, and current database prices. Legal links open the same copy used by `/privacy` and `/terms` in a modal without clearing the current form. The Contact form posts to a throttled Laravel endpoint and sends through the configured mailer to `MAIL_TO_ADDRESS`, with the customer as reply-to; static preview clearly reports that delivery is unavailable.

## Customer email and account security

Production customer mail uses the configured SMTP transport for welcome, order-received, payment-receipt, order-status, and password-reset messages. `MAIL_TO_ADDRESS` is only the Contact-form inbox, not a global recipient override. See `DEPLOYMENT_YEGARA.md` for plain SMTP values, implicit TLS on port 465, STARTTLS on port 587, and the required config-cache rebuild. The customer dashboard provides logout and a current-password-verified change-password form; password changes rotate the remember token and invalidate other web sessions.

## Demo administration

The local seeder creates `admin@kimagifts.com` with the role `super_admin`. Set `ADMIN_EMAIL`, `ADMIN_NAME`, and a strong `ADMIN_PASSWORD` in `.env` **before** running the seeder. The fallback password is for local evaluation only and is rejected in production.

Admin panel: `/admin`. The panel includes catalog and artist management, order workflow and proof actions, profitability tracking, Shield role management, and permission-guarded BI reports. Quick actions enforce their permissions in both visibility checks and action handlers: manual payment requires two workflow permissions plus reference/note/confirmation, delivery assignment writes an internal history audit, and artist confirmation requires a note and rechecks date conflicts while holding the artist lock.

Policies and role permissions are versioned in `app/Policies` and `database/seeders/RolePermissionSeeder.php`. After changing resources, regenerate them in a **non-production** PHP environment:

```bash
php artisan shield:generate --all
php artisan migrate --seed
```

Shield's destructive CLI commands are prohibited automatically when `APP_ENV=production`.

## Storefront

The storefront includes the luxury homepage, filterable catalog, configurable products, occasion pages with administrator-owned preconfigured gift bundles, independent Standard/VIP/VVIP service tiers, eligible non-preset gift extras, assigned-artist booking where required, consented moments gallery, complete delivery checkout, authenticated customer dashboard, and credential-protected seven-stage tracking. Standard never includes an artist; VIP/VVIP require an available artist assigned to the occasion, an offered service, and a valid future date. Gift presets are locked and complete, while extras require explicit options. Stock is checked across every locked and extra configuration, and checkout displays server-returned line totals before submitting the same server-priced payload. Legacy package-only, tier-only, gift-only, mismatched, and paid-add-on payloads are rejected. Demo data is used only in the explicit Vite preview; Laravel requests use database-backed serializers and server-recalculated order totals.

## Verification

```bash
npm run typecheck
npm run test:php-syntax
npm test
npm run build
php artisan test
```

`test:php-syntax` is a static syntax check and does not replace PHPUnit or Laravel integration tests.

## Deployment

See [DEPLOYMENT_YEGARA.md](DEPLOYMENT_YEGARA.md) for the cPanel document-root layouts, production environment, Chapa webhook setup, cron, optimization, and go-live checklist. With a validated local `.env` and committed `composer.lock`, `./scripts/build-shared-hosting.sh` creates an upload archive in the ignored `dist/` directory. Public assets are compiled into `public/build`; sessions use the database, cache uses files, and queues run synchronously by default.

## Asset credits

See `ASSETS.md`.
