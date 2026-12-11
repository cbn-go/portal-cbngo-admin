#!/usr/bin/env bash
# Executa um comando no App Service via Kudu /api/command.
# Requer: AZURE_WEBAPP_PUBLISH_PROFILE (XML completo).
# Opcional: AZURE_WEBAPP_NAME (default: app-cbngo-admin-stg-wus2).
set -euo pipefail

COMMAND="${1:?usage: azure-kudu-command.sh '<command>' [dir]}"
DIR="${2:-/home/site/wwwroot}"
APP_NAME="${AZURE_WEBAPP_NAME:-app-cbngo-admin-stg-wus2}"
PROFILE="${AZURE_WEBAPP_PUBLISH_PROFILE:?AZURE_WEBAPP_PUBLISH_PROFILE is required}"

TMP="$(mktemp)"
printf '%s' "$PROFILE" > "$TMP"

readarray -t CREDS < <(python3 - "$TMP" <<'PY'
import sys
import xml.etree.ElementTree as ET

root = ET.parse(sys.argv[1]).getroot()
for profile in root.findall("publishProfile"):
    if profile.attrib.get("publishMethod") == "MSDeploy":
        print(profile.attrib["userName"])
        print(profile.attrib["userPWD"])
        break
else:
    raise SystemExit("MSDeploy profile not found in publish profile XML")
PY
)
rm -f "$TMP"

USER="${CREDS[0]}"
PASS="${CREDS[1]}"
SCM_HOST="${APP_NAME}.scm.azurewebsites.net"

BODY="$(COMMAND="$COMMAND" DIR="$DIR" python3 - <<'PY'
import json
import os

print(json.dumps({"command": os.environ["COMMAND"], "dir": os.environ["DIR"]}))
PY
)"

echo "Kudu command on ${SCM_HOST}: ${COMMAND}"
HTTP_CODE="$(curl -sS -o /tmp/kudu-out.json -w '%{http_code}' \
  -u "${USER}:${PASS}" \
  -H 'Content-Type: application/json' \
  -X POST "https://${SCM_HOST}/api/command" \
  -d "${BODY}")"

echo "HTTP ${HTTP_CODE}"
set +e
python3 - <<'PY'
import json
import sys

try:
    data = json.load(open("/tmp/kudu-out.json", encoding="utf-8"))
except Exception:
    print(open("/tmp/kudu-out.json", encoding="utf-8", errors="replace").read())
    sys.exit(1)

print(data.get("Output") or "")
err = data.get("Error") or ""
if err:
    print(err, file=sys.stderr)

exit_code = data.get("ExitCode", 0)
code = int(exit_code) if exit_code is not None else 0
sys.exit(code)
PY
KUDU_EXIT=$?
set -e

if [[ "$HTTP_CODE" != "200" ]]; then
  exit 1
fi

exit "$KUDU_EXIT"
