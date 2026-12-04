#!/bin/bash
set -e

echo "⏳ Waiting for MySQL to be ready..."
until php -r "new PDO('mysql:host=${DB_HOST};port=${DB_PORT};dbname=${DB_DATABASE}', '${DB_USERNAME}', '${DB_PASSWORD}');" 2>/dev/null; do
    echo "  MySQL not ready yet, retrying in 3s..."
    sleep 3
done
echo "✅ MySQL is ready."

echo "⚙️  Running migrations..."
php artisan migrate --no-interaction --force

echo "🔗 Linking storage..."
php artisan storage:link --no-interaction --force 2>/dev/null || true

echo "🌐 Running NexoPOS symlinks..."
php artisan ns:translate --symlink --force 2>/dev/null || true
php artisan modules:symlink 2>/dev/null || true

echo "🔐 Fixing public module permissions..."
mkdir -p public/modules && chmod 755 public/modules 2>/dev/null || true

echo "🧹 Clearing and caching config..."
php artisan config:clear 2>/dev/null || true
php artisan cache:clear 2>/dev/null || true

echo "🚀 Starting PHP-FPM..."
exec php-fpm
