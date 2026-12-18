# Kima Gifts

A cross-border and local Ethiopian e-commerce platform for thoughtful gifts, artist-assisted surprises, secure Chapa payments, and seven-stage delivery tracking.

## Stack

- PHP 8.3+, Laravel 13, MySQL 8+
- Vue 3 + TypeScript, Inertia.js (CSR only), Tailwind CSS 4, GSAP/ScrollTrigger
- FilamentPHP 5, Filament Shield 4, Spatie Permission
- Vite assets compiled locally; no Node.js runtime required on shared hosting

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure MySQL and Chapa credentials in .env
php artisan migrate --seed
npm ci
npm run build
php artisan serve
```

For frontend-only preview development without PHP:

```bash
npm ci
npm run dev:preview
```

The preview adapter uses clearly marked demo data and never represents a real payment. Production requests use Laravel routes and database-backed catalog, account, order, and tracking data. Chapa hosted checkout is initialized and verified server-side; browser callback fields alone never mark an order paid.

## Demo administration

The local seeder creates `admin@kimagifts.com` with the role `super_admin`. Set `ADMIN_EMAIL`, `ADMIN_NAME`, and a strong `ADMIN_PASSWORD` in `.env` **before** running the seeder. The fallback password is for local evaluation only and is rejected in production.

Admin panel: `/admin`. The panel includes catalog and artist management, order workflow and proof actions, profitability tracking, Shield role management, and permission-guarded BI reports.

Policies and role permissions are versioned in `app/Policies` and `database/seeders/RolePermissionSeeder.php`. After changing resources, regenerate them in a **non-production** PHP environment:

```bash
php artisan shield:generate --all
php artisan migrate --seed
```

Shield's destructive CLI commands are prohibited automatically when `APP_ENV=production`.

## Storefront

The storefront includes the luxury homepage, filterable catalog, configurable products, surprise-package builder, artist directory and booking selection, consented moments gallery, dual-audience checkout, authenticated customer dashboard, and credential-protected seven-stage tracking. Demo data is used only in the explicit Vite preview; Laravel requests use database-backed serializers and server-recalculated order totals.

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
