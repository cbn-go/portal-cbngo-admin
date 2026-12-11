#!/usr/bin/env bash
# Pós-deploy no Azure App Service (staging). Espelha scripts/post-deploy.sh
# sem caminhos Hostinger/public_html. PHP_BIN padrão = php do container.
#
# Nota: o ambiente Kudu deste stack Linux PHP muitas vezes NÃO tem `php`.
# No CI use scripts/azure-stg-db-task.sh (migrate/seed no runner). Este script
# serve quando houver SSH no container da app com PHP disponível.
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"

cd "$APP_DIR"

mkdir -p \
    resources/views \
    storage/app/public \
    storage/app/public/seteban \
    storage/app/private \
    storage/framework/sessions \
    storage/framework/cache/data \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chmod -R ug+rwx storage bootstrap/cache || true

"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan db:seed --class=MunicipalitySeeder --force
"$PHP_BIN" artisan db:seed --class=StatuteSeeder --force
"$PHP_BIN" artisan db:seed --class=InstitutionalSettingSeeder --force
"$PHP_BIN" artisan db:seed --class=SetebanUnidadeSeeder --force
"$PHP_BIN" artisan db:seed --class=SetebanHorarioSeeder --force
"$PHP_BIN" artisan db:seed --class=SetebanCursoSeeder --force
"$PHP_BIN" artisan db:seed --class=SetebanContatoSeeder --force
"$PHP_BIN" artisan db:seed --class=SetebanCategoriaBlogSeeder --force
"$PHP_BIN" artisan storage:link --force || true
# Malha do mapa do Painel de Estratégia: baixa só se ainda não existir.
"$PHP_BIN" artisan strategy:sync-map --if-missing || true

"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan icons:cache

if "$PHP_BIN" artisan list --raw 2>/dev/null | grep -q '^filament:cache-components'; then
    "$PHP_BIN" artisan filament:cache-components
fi
