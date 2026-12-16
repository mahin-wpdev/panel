#!/usr/bin/env sh
set -eu

CONFIG=/var/www/html/config.php
SECURE_DIR="${JM_OLT_SECURE_DIR:-/var/www/html/system/secure}"
mkdir -p "$SECURE_DIR"
chown -R www-data:www-data "$SECURE_DIR"
chmod 0700 "$SECURE_DIR"

if [ ! -f "$CONFIG" ]; then
    php /var/www/html/scripts/generate-docker-config.php
    chown www-data:www-data "$CONFIG"
    chmod 0640 "$CONFIG"
fi

exec docker-php-entrypoint "$@"
