#!/usr/bin/env bash
# Helper executado NA Hostinger (não chamar localmente).
# Env: APP_DIR, BACKUP_ROOT, STAMP
set -euo pipefail

APP_DIR="${APP_DIR:?}"
BACKUP_ROOT="${BACKUP_ROOT:?}"
STAMP="${STAMP:?}"
ENV_FILE="${APP_DIR}/.env"

if [[ ! -f "$ENV_FILE" ]]; then
  echo "Arquivo .env não encontrado em $ENV_FILE" >&2
  exit 1
fi

env_get() {
  local key="$1"
  local line
  line="$(grep -E "^${key}=" "$ENV_FILE" | tail -n 1 || true)"
  if [[ -z "$line" ]]; then
    printf ''
    return 0
  fi
  printf '%s' "${line#*=}" | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

DB_CONNECTION="$(env_get DB_CONNECTION)"
DB_HOST="$(env_get DB_HOST)"
DB_PORT="$(env_get DB_PORT)"
DB_DATABASE="$(env_get DB_DATABASE)"
DB_USERNAME="$(env_get DB_USERNAME)"
DB_PASSWORD="$(env_get DB_PASSWORD)"

if [[ "$DB_CONNECTION" != "mysql" ]]; then
  echo "Esperado DB_CONNECTION=mysql (got $DB_CONNECTION)" >&2
  exit 1
fi

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT" || true
CNF="$BACKUP_ROOT/.my.cnf"
umask 077
# Aspas na senha: # no my.cnf seria comentário
{
  echo "[client]"
  echo "host=${DB_HOST:-127.0.0.1}"
  echo "port=${DB_PORT:-3306}"
  echo "user=${DB_USERNAME}"
  echo "password=\"${DB_PASSWORD}\""
} > "$CNF"

echo "Dumping ${DB_DATABASE}..."
mysqldump --defaults-extra-file="$CNF" \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  "$DB_DATABASE" | gzip > "$BACKUP_ROOT/db-${STAMP}.sql.gz"

: > "$BACKUP_ROOT/counts-exact-${STAMP}.txt"
for t in users churches ministers juban_transactions juban_reports passkeys municipalities notices news articles seteban_inscricoes seteban_posts seteban_unidades seteban_cursos; do
  c="$(mysql --defaults-extra-file="$CNF" -N -e "SELECT COUNT(*) FROM \`${DB_DATABASE}\`.\`${t}\`" 2>/dev/null || echo MISSING)"
  echo "${t}=${c}" >> "$BACKUP_ROOT/counts-exact-${STAMP}.txt"
done

ls -lh "$BACKUP_ROOT/db-${STAMP}.sql.gz"
echo "REMOTE_EXPORT_OK"
