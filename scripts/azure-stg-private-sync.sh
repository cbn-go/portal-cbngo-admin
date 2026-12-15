#!/usr/bin/env bash
# Copia storage/app/private da Hostinger para o App Service staging (#171).
# PDFs/JUBAN usam o disco local (FILESYSTEM_DISK=local).
#
# Uso:
#   ./scripts/azure-stg-private-sync.sh
set -euo pipefail

SSH_HOST="${SSH_HOST:-cbn-go}"
APP_DIR_REMOTE="${APP_DIR_REMOTE:-/home/u579305537/domains/painel.cbngo.org.br}"
PRIVATE_REMOTE="${PRIVATE_REMOTE:-${APP_DIR_REMOTE}/storage/app/private}"
OUT_DIR="${OUT_DIR:-${TMPDIR:-/tmp}/cbngo-azure-migration}"
STAMP="$(date +%Y%m%d-%H%M%S)"
RG="${AZURE_RESOURCE_GROUP:-rg-cbngo-stg-wus2}"
APP="${AZURE_WEBAPP_NAME:-app-cbngo-admin-stg-wus2}"

mkdir -p "$OUT_DIR"
ARCHIVE="$OUT_DIR/private-${STAMP}.tar.gz"

echo "=== Inspecting private storage on ${SSH_HOST} ==="
REMOTE_SIZE="$(ssh -o BatchMode=yes "$SSH_HOST" "du -sk '${PRIVATE_REMOTE}' 2>/dev/null | awk '{print \$1}' || echo 0")"
REMOTE_SIZE="${REMOTE_SIZE:-0}"
echo "private_size_kb=${REMOTE_SIZE}"

# Só livewire-tmp / vazio: nada a sincronizar
if [[ "$REMOTE_SIZE" -lt 32 ]]; then
  echo "PRIVATE_SYNC_SKIP reason=empty_or_negligible size_kb=${REMOTE_SIZE}"
  exit 0
fi

echo "Packing private storage..."
ssh -o BatchMode=yes "$SSH_HOST" \
  "tar -C '${PRIVATE_REMOTE}' -czf - ." > "$ARCHIVE"
ls -lh "$ARCHIVE"

USER_PASS="$(az webapp deployment list-publishing-credentials \
  --resource-group "$RG" --name "$APP" --query "{u:publishingUserName,p:publishingPassword}" -o tsv)"
PUB_USER="$(printf '%s' "$USER_PASS" | awk '{print $1}')"
PUB_PASS="$(printf '%s' "$USER_PASS" | awk '{print $2}')"
KUDU="https://${APP}.scm.azurewebsites.net"

echo "Uploading zip via Kudu VFS..."
# Extrai e envia arquivo a arquivo via Kudu API (pasta pequena)
EXTRACT="$OUT_DIR/private-${STAMP}"
rm -rf "$EXTRACT"
mkdir -p "$EXTRACT"
tar -xzf "$ARCHIVE" -C "$EXTRACT"

# Cria diretório destino
curl -fsS -X PUT -u "${PUB_USER}:${PUB_PASS}" \
  "${KUDU}/api/vfs/site/wwwroot/storage/app/private/" \
  -H "If-Match: *" -H "Content-Type: application/json" -d '{}' >/dev/null || true

while IFS= read -r -d '' file; do
  rel="${file#"$EXTRACT"/}"
  rel_posix="${rel//\\//}"
  dest="${KUDU}/api/vfs/site/wwwroot/storage/app/private/${rel_posix}"
  echo "  -> ${rel_posix}"
  curl -fsS -X PUT -u "${PUB_USER}:${PUB_PASS}" \
    --data-binary @"$file" \
    -H "If-Match: *" \
    "$dest" >/dev/null
done < <(find "$EXTRACT" -type f -print0)

echo "PRIVATE_SYNC_OK app=${APP}"
