#!/usr/bin/env bash
set -euo pipefail
APP="${APP_DIR:-/home/u579305537/domains/painel.cbngo.org.br}"
ENV_FILE="$APP/.env"
env_get() {
  local line
  line="$(grep -E "^${1}=" "$ENV_FILE" | tail -n 1 || true)"
  printf '%s' "${line#*=}" | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}
U="$(env_get DB_USERNAME)"
P="$(env_get DB_PASSWORD)"
H="$(env_get DB_HOST)"
D="$(env_get DB_DATABASE)"
PORT="$(env_get DB_PORT)"
PORT="${PORT:-3306}"
IP="$(curl -fsS https://api.ipify.org 2>/dev/null || true)"
if [[ -z "$IP" ]]; then IP="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"; fi
echo "HOSTINGER_IP=${IP:-unknown}"
echo "DB=$D USER=$U HOST=$H"
for t in users churches ministers juban_transactions juban_reports passkeys municipalities notices news articles seteban_inscricoes seteban_posts seteban_unidades seteban_cursos; do
  errf="$(mktemp)"
  c="$(mysql -h"$H" -P"$PORT" -u"$U" -p"$P" "$D" -N -e "SELECT COUNT(*) FROM \`${t}\`" 2>"$errf" || true)"
  if [[ -z "$c" ]]; then
    echo "${t}=MISSING"
    if [[ -s "$errf" ]]; then echo "ERR_${t}=$(head -1 "$errf")" >&2; fi
  else
    echo "${t}=${c}"
  fi
  rm -f "$errf"
done
echo "MYSQL_BIN=$(command -v mysql)"
