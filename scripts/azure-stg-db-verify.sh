#!/usr/bin/env bash
# Compara contagens de tabelas críticas: arquivo origem (Hostinger) vs Azure staging.
#
# Uso:
#   ./scripts/azure-stg-db-verify.sh /path/to/counts-exact-STAMP.txt
set -euo pipefail

ORIGIN_COUNTS="${1:?usage: azure-stg-db-verify.sh <counts-exact-STAMP.txt>}"
RG="${AZURE_RESOURCE_GROUP:-rg-cbngo-stg-wus2}"
APP="${AZURE_WEBAPP_NAME:-app-cbngo-admin-stg-wus2}"
MYSQL_SERVER="${AZURE_MYSQL_SERVER:-mysql-cbngo-stg-wus2}"
RULE_NAME="${AZURE_MYSQL_FW_RULE:-mig-verify-$$}"
DB_NAME="${AZURE_MYSQL_DATABASE:-cbngo}"
TABLES=(
  users churches ministers juban_transactions juban_reports passkeys
  municipalities notices news articles
  seteban_inscricoes seteban_posts seteban_unidades seteban_cursos
)

if [[ ! -f "$ORIGIN_COUNTS" ]]; then
  echo "Arquivo de contagens origem não encontrado: $ORIGIN_COUNTS" >&2
  exit 1
fi

MY_IP="$(curl -fsS https://api.ipify.org)"
CNF=""
cleanup() {
  az mysql flexible-server firewall-rule delete \
    --resource-group "$RG" --name "$MYSQL_SERVER" \
    --rule-name "$RULE_NAME" --yes --output none || true
  rm -f "${CNF:-}" "${DEST_FILE:-}"
}
trap cleanup EXIT

az mysql flexible-server firewall-rule create \
  --resource-group "$RG" --name "$MYSQL_SERVER" \
  --rule-name "$RULE_NAME" \
  --start-ip-address "$MY_IP" --end-ip-address "$MY_IP" \
  --output none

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

CNF="$(mktemp)"
chmod 600 "$CNF"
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
    if [[ -z "$ca" && -f /etc/ssl/certs/ca-certificates.crt ]]; then
      ca=/etc/ssl/certs/ca-certificates.crt
    elif [[ -z "$ca" && -f "${TMPDIR:-/tmp}/cacert.pem" ]]; then
      ca="${TMPDIR:-/tmp}/cacert.pem"
    fi
    if [[ -n "$ca" ]]; then
      printf '%s\n' --ssl-mode=REQUIRED --ssl-ca="$ca"
    else
      printf '%s\n' --ssl-mode=REQUIRED
    fi
  else
    printf '%s\n' --ssl
  fi
}
mapfile -t MYSQL_SSL_ARGS < <(mysql_ssl_args)

DEST_FILE="$(mktemp)"
for t in "${TABLES[@]}"; do
  c="$(mysql --defaults-extra-file="$CNF" "${MYSQL_SSL_ARGS[@]}" -N -e \
    "SELECT COUNT(*) FROM \`${DB_NAME}\`.\`${t}\`" 2>/dev/null || echo MISSING)"
  echo "${t}=${c}" >> "$DEST_FILE"
done

echo "=== Contagens origem (Hostinger dump) vs destino (Azure staging) ==="
printf "%-28s %12s %12s %8s\n" "table" "origin" "azure" "status"
MISMATCH=0
for t in "${TABLES[@]}"; do
  o="$(grep -E "^${t}=" "$ORIGIN_COUNTS" | tail -n1 | cut -d= -f2- || echo MISSING)"
  d="$(grep -E "^${t}=" "$DEST_FILE" | tail -n1 | cut -d= -f2- || echo MISSING)"
  if [[ "$o" == "$d" ]]; then
    st="OK"
  else
    st="DIFF"
    MISMATCH=$((MISMATCH + 1))
  fi
  printf "%-28s %12s %12s %8s\n" "$t" "$o" "$d" "$st"
done

if [[ "$MISMATCH" -gt 0 ]]; then
  echo "VERIFY_FAIL mismatches=${MISMATCH}" >&2
  exit 1
fi
echo "VERIFY_OK"
