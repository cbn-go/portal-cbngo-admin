#!/usr/bin/env bash
# Exporta dump MySQL da Hostinger (produção) para uso no staging Azure (#171).
# Requer SSH host "cbn-go" (ver docs/deploy-producao.md).
#
# Uso:
#   ./scripts/azure-stg-db-export-hostinger.sh
#   OUT_DIR=./tmp ./scripts/azure-stg-db-export-hostinger.sh
set -euo pipefail

SSH_HOST="${SSH_HOST:-cbn-go}"
APP_DIR_REMOTE="${APP_DIR_REMOTE:-/home/u579305537/domains/painel.cbngo.org.br}"
OUT_DIR="${OUT_DIR:-${TMPDIR:-/tmp}/cbngo-azure-migration}"
STAMP="$(date +%Y%m%d-%H%M%S)"
REMOTE_DIR="/tmp/cbngo-mig-${STAMP}"

mkdir -p "$OUT_DIR"

echo "=== Export Hostinger MySQL via ${SSH_HOST} ==="

# Upload helper script to remote and run it
REMOTE_HELPER="${REMOTE_DIR}/export.sh"
ssh -o BatchMode=yes "$SSH_HOST" "mkdir -p '${REMOTE_DIR}' && chmod 700 '${REMOTE_DIR}'"

scp -o BatchMode=yes \
  "$(dirname "$0")/azure-stg-db-export-remote.sh" \
  "${SSH_HOST}:${REMOTE_HELPER}"

ssh -o BatchMode=yes "$SSH_HOST" \
  "APP_DIR='${APP_DIR_REMOTE}' BACKUP_ROOT='${REMOTE_DIR}' STAMP='${STAMP}' bash '${REMOTE_HELPER}'"

echo "Downloading artifacts..."
scp -o BatchMode=yes "${SSH_HOST}:${REMOTE_DIR}/db-${STAMP}.sql.gz" "$OUT_DIR/"
scp -o BatchMode=yes "${SSH_HOST}:${REMOTE_DIR}/counts-exact-${STAMP}.txt" "$OUT_DIR/"

ssh -o BatchMode=yes "$SSH_HOST" "rm -rf '${REMOTE_DIR}'" || true

echo "EXPORT_OK"
echo "DUMP=${OUT_DIR}/db-${STAMP}.sql.gz"
echo "COUNTS=${OUT_DIR}/counts-exact-${STAMP}.txt"
echo "STAMP=${STAMP}"
