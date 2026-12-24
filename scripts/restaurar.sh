#!/bin/sh
# Restaura uma cópia (Docker). Uso: ./scripts/restaurar.sh backup-AAAAMMDD-HHMM
set -e; . ./.env; D="$1"; [ -f "$D/mozchat.sql" ] || { echo "Cópia não encontrada"; exit 1; }
docker compose exec -T db mariadb -u root -p"$DB_ROOT_PASS" "$DB_NAME" < "$D/mozchat.sql"
docker compose cp "$D/uploads/." web:/var/www/html/storage/uploads
echo "Restaurado."
