#!/usr/bin/env bash
# Run as root on a fresh Ubuntu 24.04 Droplet. Does not create credentials.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath \
  composer unzip curl ca-certificates gnupg debian-keyring debian-archive-keyring \
  apt-transport-https ufw
curl -fsSL https://dl.cloudsmith.io/public/caddy/stable/gpg.key \
  | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
curl -fsSL https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt \
  -o /etc/apt/sources.list.d/caddy-stable.list
chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg
apt-get update
apt-get install -y caddy
usermod -a -G www-data caddy
install -d -o root -g www-data -m 0750 /var/www/cure-compliance
cat >/etc/php/8.3/fpm/conf.d/99-cure.ini <<'PHP'
expose_php=Off
upload_max_filesize=50M
post_max_size=55M
memory_limit=256M
opcache.enable=1
opcache.validate_timestamps=0
PHP
cat >/etc/systemd/system/cure-queue.service <<'UNIT'
[Unit]
Description=CureCompliance background jobs
After=network-online.target
Wants=network-online.target
[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/cure-compliance
ExecStart=/usr/bin/php artisan queue:work --queue=mail,default --sleep=3 --tries=3 --timeout=300 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=360
KillSignal=SIGTERM
NoNewPrivileges=true
PrivateTmp=true
UMask=0027
[Install]
WantedBy=multi-user.target
UNIT
cat >/etc/cron.d/cure-scheduler <<'CRON'
* * * * * www-data cd /var/www/cure-compliance && /usr/bin/php artisan schedule:run >> /var/www/cure-compliance/storage/logs/scheduler.log 2>&1
CRON
chmod 0644 /etc/cron.d/cure-scheduler
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
systemctl daemon-reload
systemctl restart php8.3-fpm
echo 'Runtime installed. Upload release and production configuration before starting the app.'
