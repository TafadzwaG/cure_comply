#!/usr/bin/env bash
set -euo pipefail
chmod 0755 /var/www
cd /var/www/cure-compliance
chmod 0640 .env database/ca-certificate.crt
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
php artisan migrate --force
for seeder in RolesAndPermissionsSeeder FrameworkLibrarySeeder PrivacyCureAssessmentFrameworkSeeder TrainingLibrarySeeder DocumentLibrarySeeder; do
    php artisan db:seed --class="$seeder" --force
done
php artisan storage:link
php artisan optimize
chown -R root:www-data /var/www/cure-compliance
find /var/www/cure-compliance -type d -exec chmod 0750 {} +
find /var/www/cure-compliance -type f -exec chmod 0640 {} +
chown -R www-data:www-data storage bootstrap/cache
usermod -a -G www-data caddy
cp deployment/Caddyfile /etc/caddy/Caddyfile
caddy validate --config /etc/caddy/Caddyfile
cp deployment/cure-queue.service /etc/systemd/system/cure-queue.service
cp deployment/cure-scheduler /etc/cron.d/cure-scheduler
chmod 0644 /etc/cron.d/cure-scheduler
systemctl daemon-reload
systemctl enable --now cure-queue
systemctl restart php8.3-fpm caddy
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
echo CURE_DEPLOYMENT_COMPLETE
