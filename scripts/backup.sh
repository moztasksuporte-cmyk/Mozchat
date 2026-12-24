#!/bin/sh
# Cópia de segurança (Docker). Uso: ./scripts/backup.sh
set -e; . ./.env; D="backup-$(date +%Y%m%d-%H%M)"; mkdir -p "$D"
docker compose exec -T db mariadb-dump -u root -p"$DB_ROOT_PASS" "$DB_NAME" > "$D/mozchat.sql"
docker compose cp web:/var/www/html/storage/uploads "$D/uploads"
echo "Cópia criada em $D. Guarde-a noutro local."
