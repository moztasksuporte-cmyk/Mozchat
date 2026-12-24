#!/bin/sh
# Atualização (Docker): cópia, nova versão e migrações
set -e; ./scripts/backup.sh; git pull; docker compose up -d --build; docker compose run --rm instalar
echo "Atualizado."
