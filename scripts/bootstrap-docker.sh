#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    cp .env.example .env
    printf 'Created .env from .env.example. Edit passwords, DOMAIN and APP_URL, then run this script again.\n'
    exit 1
fi

set -a
. ./.env
set +a

case "${DB_PASSWORD:-}" in
    ''|CHANGE_THIS_*) echo 'Set a strong DB_PASSWORD in .env before deployment.' >&2; exit 1 ;;
esac
case "${MARIADB_ROOT_PASSWORD:-}" in
    ''|CHANGE_THIS_*) echo 'Set a strong MARIADB_ROOT_PASSWORD in .env before deployment.' >&2; exit 1 ;;
esac

docker compose -f docker-compose.example.yml up -d --build
docker compose -f docker-compose.example.yml exec -T -u www-data nuxbill php scripts/apply-system-updates.php
printf '\nStack started and core database updates applied. Apply mobile feature migrations with scripts/apply-mobile-migrations.sh.\n'
