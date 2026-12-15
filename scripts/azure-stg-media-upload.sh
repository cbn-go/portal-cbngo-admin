#!/usr/bin/env bash
# Empacota mídia da Hostinger e sobe para o Blob container media (#171).
# Requer: SSH host cbn-go, az autenticado com acesso ao Storage Account.
#
# Uso:
#   ./scripts/azure-stg-media-upload.sh
#   MEDIA_ROOT_REMOTE=/path OUT_DIR=/tmp/x ./scripts/azure-stg-media-upload.sh
set -euo pipefail

SSH_HOST="${SSH_HOST:-cbn-go}"
MEDIA_ROOT_REMOTE="${MEDIA_ROOT_REMOTE:-/home/u579305537/domains/media.cbngo.org.br/public_html}"
OUT_DIR="${OUT_DIR:-${TMPDIR:-/tmp}/cbngo-azure-migration}"
STAMP="$(date +%Y%m%d-%H%M%S)"
ACCOUNT="${AZURE_STORAGE_ACCOUNT:-stcbngostgwus2kdtdefk6al}"
CONTAINER="${AZURE_STORAGE_CONTAINER:-media}"
RG="${AZURE_RESOURCE_GROUP:-rg-cbngo-stg-wus2}"

mkdir -p "$OUT_DIR"
ARCHIVE="$OUT_DIR/media-${STAMP}.tar.gz"
EXTRACT_DIR="$OUT_DIR/media-${STAMP}"

echo "=== Packing media from ${SSH_HOST}:${MEDIA_ROOT_REMOTE} ==="
ssh -o BatchMode=yes "$SSH_HOST" \
  "du -sh '${MEDIA_ROOT_REMOTE}' && tar -C '${MEDIA_ROOT_REMOTE}' -czf - --exclude='./index.html' ." \
  > "$ARCHIVE"
ls -lh "$ARCHIVE"

echo "Extracting locally..."
rm -rf "$EXTRACT_DIR"
mkdir -p "$EXTRACT_DIR"
tar -xzf "$ARCHIVE" -C "$EXTRACT_DIR"

echo "Ensuring Blob public read (staging smoke)..."
# Conta pode exigir allow-blob-public-access=true antes do ACL do container
# (política Azure: PublicAccessNotPermitted até propagar).
az storage account update \
  --resource-group "$RG" \
  --name "$ACCOUNT" \
  --allow-blob-public-access true \
  --output none
sleep 5
if ! az storage container set-permission \
      --account-name "$ACCOUNT" \
      --name "$CONTAINER" \
      --public-access blob \
      --auth-mode login \
      --output none 2>/dev/null; then
  az storage container set-permission \
    --account-name "$ACCOUNT" \
    --name "$CONTAINER" \
    --public-access blob \
    --output none
fi


echo "Uploading to ${ACCOUNT}/${CONTAINER}..."
az storage blob upload-batch \
  --account-name "$ACCOUNT" \
  --destination "$CONTAINER" \
  --source "$EXTRACT_DIR" \
  --overwrite true \
  --auth-mode login \
  --output none 2>/dev/null \
  || az storage blob upload-batch \
       --account-name "$ACCOUNT" \
       --destination "$CONTAINER" \
       --source "$EXTRACT_DIR" \
       --overwrite true \
       --output none

BLOB_COUNT="$(az storage blob list --account-name "$ACCOUNT" --container-name "$CONTAINER" --auth-mode login --query "length(@)" -o tsv 2>/dev/null \
  || az storage blob list --account-name "$ACCOUNT" --container-name "$CONTAINER" --query "length(@)" -o tsv)"

echo "MEDIA_UPLOAD_OK account=${ACCOUNT} container=${CONTAINER} blobs=${BLOB_COUNT}"
echo "MEDIA_URL_BASE=https://${ACCOUNT}.blob.core.windows.net/${CONTAINER}"
echo "ARCHIVE=${ARCHIVE}"
