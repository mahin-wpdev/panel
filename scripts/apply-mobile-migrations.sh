#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    echo '.env is required; copy .env.example and configure it first.' >&2
    exit 1
fi
set -a
. ./.env
set +a

migrations='
autorecharge/migration.sql
database/migrations/20261217_mobile_auth_sessions.sql
database/migrations/20261217_mobile_payment_collections.sql
database/migrations/20261217_sms_gateway_tables.sql
database/migrations/20261217_sms_gateway_sender_allowlist.sql
database/migrations/20261217_sms_payment_ingest.sql
database/migrations/20261217_mobile_refresh_token_reuse.sql
system/mobile/admin-recharge-idempotency-migration.sql
'

for migration in $migrations; do
    printf 'Applying %s\n' "$migration"
    docker compose -f docker-compose.example.yml exec -T mariadb sh -c \
        'exec mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
        < "$migration"
done
echo 'Mobile feature migrations applied.'
