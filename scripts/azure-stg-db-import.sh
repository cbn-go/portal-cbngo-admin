#!/usr/bin/env bash
# Importa dump gzip para o MySQL Flexible staging Azure (#171).
# Requer: az autenticado, mysql client, dump local.
#
# Uso:
#   ./scripts/azure-stg-db-import.sh /path/to/db-YYYYMMDD.sql.gz
#
# Nota: senhas com #/$ devem ir em my.cnf entre aspas. MariaDB (Hostinger)
# usa --ssl; MySQL 8 client usa --ssl-mode=REQUIRED.
set -euo pipefail

DUMP="${1:?usage: azure-stg-db-import.sh <db-stamp.sql.gz>}"
RG="${AZURE_RESOURCE_GROUP:-rg-cbngo-stg-wus2}"
APP="${AZURE_WEBAPP_NAME:-app-cbngo-admin-stg-wus2}"
MYSQL_SERVER="${AZURE_MYSQL_SERVER:-mysql-cbngo-stg-wus2}"
RULE_NAME="${AZURE_MYSQL_FW_RULE:-mig-import-$$}"
DB_NAME="${AZURE_MYSQL_DATABASE:-cbngo}"

if [[ ! -f "$DUMP" ]]; then
  echo "Dump não encontrado: $DUMP" >&2
  exit 1
fi

echo "Fetching public IP..."
MY_IP="$(curl -fsS https://api.ipify.org)"
echo "IP=${MY_IP}"

cleanup() {
  echo "Removing MySQL firewall rule ${RULE_NAME}..."
  az mysql flexible-server firewall-rule delete \
    --resource-group "$RG" \
    --name "$MYSQL_SERVER" \
    --rule-name "$RULE_NAME" \
    --yes \
    --output none || true
  rm -f "${CNF:-}"
}
trap cleanup EXIT

echo "Opening MySQL firewall..."
az mysql flexible-server firewall-rule create \
  --resource-group "$RG" \
  --name "$MYSQL_SERVER" \
  --rule-name "$RULE_NAME" \
  --start-ip-address "$MY_IP" \
  --end-ip-address "$MY_IP" \
  --output none

echo "Loading DB credentials from App Settings..."
SETTINGS_JSON="$(az webapp config appsettings list --resource-group "$RG" --name "$APP" -o json)"
get_setting() {
  local key="$1"
  SETTINGS_JSON="$SETTINGS_JSON" KEY="$key" python3 - <<'PY'
import json, os
data = json.loads(os.environ["SETTINGS_JSON"])
key = os.environ["KEY"]
for item in data:
    if item.get("name") == key:
        print(item.get("value") or "", end="")
        break
PY
}

DB_HOST="$(get_setting DB_HOST)"
DB_USER="$(get_setting DB_USERNAME)"
DB_PASS="$(get_setting DB_PASSWORD)"
DB_PORT="$(get_setting DB_PORT)"
DB_PORT="${DB_PORT:-3306}"

if [[ -z "$DB_HOST" || -z "$DB_USER" || -z "$DB_PASS" ]]; then
  echo "Falha ao ler DB_* do App Service" >&2
  exit 1
fi

CNF="$(mktemp)"
chmod 600 "$CNF"
# Aspas obrigatórias: # na senha vira comentário no my.cnf
python3 - "$CNF" "$DB_HOST" "$DB_PORT" "$DB_USER" "$DB_PASS" <<'PY'
import sys
path, host, port, user, password = sys.argv[1:6]
with open(path, "w", encoding="utf-8") as fh:
    fh.write("[client]\n")
    fh.write(f"host={host}\n")
    fh.write(f"port={port}\n")
    fh.write(f"user={user}\n")
    fh.write(f'password="{password}"\n')
PY

mysql_ssl_args() {
  if mysql --help 2>/dev/null | grep -q -- '--ssl-mode'; then
    local ca="${MYSQL_ATTR_SSL_CA:-}"
    if [[ -z "$ca" ]]; then
      if [[ -f /etc/ssl/certs/ca-certificates.crt ]]; then
        ca=/etc/ssl/certs/ca-certificates.crt
      elif [[ -f "${TMPDIR:-/tmp}/cacert.pem" ]]; then
        ca="${TMPDIR:-/tmp}/cacert.pem"
      fi
    fi
    if [[ -n "$ca" ]]; then
      printf '%s\n' --ssl-mode=REQUIRED --ssl-ca="$ca"
    else
      printf '%s\n' --ssl-mode=REQUIRED
    fi
  else
    # MariaDB client (ex.: jump Hostinger)
    printf '%s\n' --ssl
  fi
}
mapfile -t MYSQL_SSL_ARGS < <(mysql_ssl_args)

echo "Recreating database ${DB_NAME} on ${DB_HOST}..."
mysql --defaults-extra-file="$CNF" "${MYSQL_SSL_ARGS[@]}" \
  -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

echo "Importing ${DUMP} (this may take several minutes)..."
gunzip -c "$DUMP" | mysql --defaults-extra-file="$CNF" "${MYSQL_SSL_ARGS[@]}" \
  --max_allowed_packet=512M \
  "$DB_NAME"

echo "IMPORT_OK database=${DB_NAME} host=${DB_HOST}"
