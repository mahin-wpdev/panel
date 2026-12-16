#!/usr/bin/env sh
set -eu

BASE_URL="${BASE_URL:-https://localhost}"
BASE_URL="${BASE_URL%/}"

blocked_paths='
/docs/
/docs/index.html
/autorecharge/nogod.php
/autorecharge/nogod-webhook.log
/.user.ini
/.user.ini.backup
/update.php
/rad.php
/radius.php
/radius_backup.php
/whatsapp-gateway.php
/database/
/database/migrations/example.sql
/system/secure/
/system/uploads/invoices/private.pdf
/system/uploads/system/secret.png
/system/mobile/push-migration.sql
/infrastructure/caddy/Caddyfile
/deploy/
/installer/
/install/
/install/phpnuxbill.sql
/tests/
/services/
/.git/config
/.env
/.env.production
/unknown-private-route
'

failures=0
for path in $blocked_paths; do
    status="$(curl --insecure --silent --show-error --connect-timeout 5 --output /dev/null --write-out '%{http_code}' "$BASE_URL$path" || true)"
    if [ "$status" != "404" ]; then
        printf 'FAIL %s returned %s (expected 404)\n' "$path" "${status:-no-response}"
        failures=$((failures + 1))
    else
        printf 'PASS %s -> 404\n' "$path"
    fi
done

if [ "$failures" -gt 0 ]; then
    printf '\n%d exposure check(s) failed against %s\n' "$failures" "$BASE_URL" >&2
    exit 1
fi
printf '\nAll blocked-path checks passed against %s\n' "$BASE_URL"
