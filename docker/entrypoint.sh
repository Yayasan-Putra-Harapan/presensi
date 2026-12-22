#!/bin/sh
set -e

# Pastikan direktori storage dan cache tersedia (termasuk saat volume baru di-mount)
mkdir -p \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Buat symlink storage jika belum ada
if [ ! -L /var/www/html/public/storage ]; then
    php artisan storage:link
fi

# Migrasi database otomatis pada setiap restart image baru
php artisan migrate --force

# Optimasi konfigurasi, route, dan view
php artisan optimize:clear
php artisan optimize

# Pastikan izin tulis dimiliki www-data (php-fpm & scheduler)
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

exec "$@"
