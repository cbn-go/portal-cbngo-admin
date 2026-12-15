#!/usr/bin/env bash
set -euo pipefail

# App Service Linux (PHP) startup: point nginx at Laravel's public/ directory.
NGINX_SRC="/home/site/wwwroot/deploy/azure/nginx-default"

apply_nginx() {
  local dst="$1"
  local dir
  dir="$(dirname "$dst")"
  if [[ ! -d "$dir" ]]; then
    return 1
  fi
  cp "$NGINX_SRC" "$dst"
  echo "Applied nginx config → $dst"
  if command -v nginx >/dev/null 2>&1; then
    nginx -t
    nginx -s reload 2>/dev/null || service nginx reload 2>/dev/null || true
  fi
  return 0
}

if [[ -f "$NGINX_SRC" ]]; then
  applied=0
  for dst in \
    /etc/nginx/sites-available/default \
    /etc/nginx/sites-enabled/default \
    /etc/nginx/conf.d/default.conf
  do
    if apply_nginx "$dst"; then
      applied=1
      break
    fi
  done
  if [[ "$applied" -ne 1 ]]; then
    echo "WARN: could not apply custom nginx config (paths missing); keeping image default" >&2
  fi
fi

# Ensure Livewire JS exists as a static file under public/ so nginx static-js
# rules cannot 404 Filament even if Laravel route fallback is blocked.
LIVEWIRE_SRC="/home/site/wwwroot/vendor/livewire/livewire/dist/livewire.min.js"
LIVEWIRE_DST_DIR="/home/site/wwwroot/public/livewire"
if [[ -f "$LIVEWIRE_SRC" ]]; then
  mkdir -p "$LIVEWIRE_DST_DIR"
  cp -f "$LIVEWIRE_SRC" "$LIVEWIRE_DST_DIR/livewire.min.js"
  if [[ -f "${LIVEWIRE_SRC}.map" ]]; then
    cp -f "${LIVEWIRE_SRC}.map" "$LIVEWIRE_DST_DIR/livewire.min.js.map"
  fi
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
