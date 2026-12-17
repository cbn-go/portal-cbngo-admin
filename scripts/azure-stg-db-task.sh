#!/usr/bin/env bash
# Executa Artisan contra o MySQL staging a partir do runner (CI).
# Kudu no App Service Linux PHP não inclui o binário php — migrate/schedule
# rodam aqui, com firewall temporário liberando o IP do runner.
#
# Uso:
#   ./scripts/azure-stg-db-task.sh "php artisan migrate --force"
#   ./scripts/azure-stg-db-task.sh "php artisan schedule:run"
#
# Requer: az autenticado e PHP com pdo_mysql.
set -euo pipefail

CMD="${1:?usage: azure-stg-db-task.sh '<artisan command>'}"
RG="${AZURE_RESOURCE_GROUP:-rg-cbngo-stg-wus2}"
APP="${AZURE_WEBAPP_NAME:-app-cbngo-admin-stg-wus2}"
MYSQL="${AZURE_MYSQL_SERVER:-mysql-cbngo-stg-wus2}"
RULE_NAME="${AZURE_MYSQL_FW_RULE:-ci-runner-${GITHUB_RUN_ID:-$$}}"

echo "Fetching runner public IP..."
MY_IP="$(curl -fsS https://api.ipify.org)"
echo "IP=${MY_IP}"

cleanup() {
  echo "Removing MySQL firewall rule ${RULE_NAME}..."
  az mysql flexible-server firewall-rule delete \
    --resource-group "$RG" \
    --name "$MYSQL" \
    --rule-name "$RULE_NAME" \
    --yes \
    --output none || true
}
trap cleanup EXIT

echo "Opening MySQL firewall for runner..."
az mysql flexible-server firewall-rule create \
  --resource-group "$RG" \
  --name "$MYSQL" \
  --rule-name "$RULE_NAME" \
  --start-ip-address "$MY_IP" \
  --end-ip-address "$MY_IP" \
  --output none

echo "Loading App Settings from ${APP}..."
SETTINGS_JSON="$(az webapp config appsettings list --resource-group "$RG" --name "$APP" -o json)"

export_setting() {
  local key="$1"
  local value
  value="$(SETTINGS_JSON="$SETTINGS_JSON" KEY="$key" python3 - <<'PY'
import json, os
data = json.loads(os.environ["SETTINGS_JSON"])
key = os.environ["KEY"]
for item in data:
    if item.get("name") == key:
        print(item.get("value") or "", end="")
        break
PY
)"
  printf -v "$key" '%s' "$value"
  export "$key"
}

export_setting APP_KEY
export_setting APP_URL
export_setting DB_HOST
export_setting DB_DATABASE
export_setting DB_USERNAME
export_setting DB_PASSWORD
export_setting DB_PORT
export_setting DB_CONNECTION

# Push / FCM (#183/#185): sem isto o queue:work no runner herda .env.example
# (PUSH_ENABLED=false) e SendEventAnnouncementPushJob sai sem enviar nem logar.
export_setting PUSH_ENABLED
export_setting PUSH_DRIVER
export_setting PUSH_DEEP_LINK_BASE
export_setting FCM_PROJECT_ID
export_setting FCM_CREDENTIALS

export APP_ENV="${APP_ENV:-staging}"
export APP_DEBUG="${APP_DEBUG:-true}"
export SESSION_DRIVER="${SESSION_DRIVER:-database}"
export CACHE_STORE="${CACHE_STORE:-database}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-database}"
export FILESYSTEM_DISK="${FILESYSTEM_DISK:-local}"
export DB_CONNECTION="${DB_CONNECTION:-mysql}"
export DB_PORT="${DB_PORT:-3306}"

if [[ -z "${MYSQL_ATTR_SSL_CA:-}" ]]; then
  if [[ -f /etc/ssl/certs/ca-certificates.crt ]]; then
    export MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt
  fi
fi

echo "Running: ${CMD}"
bash -lc "$CMD"
