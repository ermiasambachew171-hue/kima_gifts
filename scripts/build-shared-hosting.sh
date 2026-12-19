#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

for command in php composer node npm zip; do
    if ! command -v "$command" >/dev/null 2>&1; then
        echo "Required command is missing: $command" >&2
        exit 1
    fi
done

if [[ ! -f composer.lock ]]; then
    echo "composer.lock is missing. Run composer install in a PHP 8.3+ environment and commit the lock file first." >&2
    exit 1
fi

if [[ ! -f .env ]]; then
    echo "Create and validate a local deployment .env before building; it will not be included in the archive." >&2
    exit 1
fi

npm ci
npm run typecheck
npm test
npm run test:php-syntax
npm run build
composer install --no-dev --prefer-dist --optimize-autoloader
php artisan optimize:clear
php artisan filament:assets

mkdir -p dist
archive="dist/kima-gifts-shared-hosting.zip"
rm -f "$archive"
zip -r "$archive" \
    .htaccess .env.production.example artisan composer.json composer.lock \
    README.md DEPLOYMENT_YEGARA.md app bootstrap config database public resources routes storage vendor \
    -x 'public/hot' 'public/storage' \
    'storage/logs/*' 'storage/app/public/*' 'storage/app/private/*' 'storage/framework/sessions/*' \
    'storage/framework/views/*' 'storage/framework/cache/*' 'storage/framework/testing/*' \
    'bootstrap/cache/config.php' 'bootstrap/cache/routes-*.php' 'bootstrap/cache/events.php' 'bootstrap/cache/filament/*'

# Keep the tracked directory placeholders without packaging runtime files.
zip -q "$archive" \
    storage/logs/.gitignore storage/app/public/.gitignore storage/app/private/.gitignore \
    storage/framework/sessions/.gitignore storage/framework/views/.gitignore \
    storage/framework/cache/.gitignore storage/framework/testing/.gitignore

echo "Created $archive"
echo "Runtime PHPUnit, migrations, Chapa, and browser checks are not replaced by this package build."
