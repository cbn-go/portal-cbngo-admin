#!/usr/bin/env bash
set -euo pipefail

# App Service Linux (PHP) startup: point nginx at Laravel's public/ directory.
NGINX_SRC="/home/site/wwwroot/deploy/azure/nginx-default"
NGINX_DST="/etc/nginx/sites-available/default"

if [[ -f "$NGINX_SRC" ]]; then
  cp "$NGINX_SRC" "$NGINX_DST"
  nginx -t
  nginx -s reload || service nginx reload || true
fi

# Ensure writable dirs exist on the persistent wwwroot volume.
mkdir -p \
  /home/site/wwwroot/storage/app/public \
  /home/site/wwwroot/storage/app/private \
  /home/site/wwwroot/storage/framework/sessions \
  /home/site/wwwroot/storage/framework/cache/data \
  /home/site/wwwroot/storage/framework/views \
  /home/site/wwwroot/storage/logs \
  /home/site/wwwroot/bootstrap/cache

chmod -R ug+rwx /home/site/wwwroot/storage /home/site/wwwroot/bootstrap/cache || true
