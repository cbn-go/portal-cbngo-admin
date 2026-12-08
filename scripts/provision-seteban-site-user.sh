#!/usr/bin/env bash
set -euo pipefail

# Provisiona (de forma idempotente) o usuário MySQL utilizado pelo site do SETEBAN-GO
# com privilégio estritamente INSERT na tabela `seteban_inscricoes`.
#
# Uso:
#   SETEBAN_DB_PASSWORD='...' bash scripts/provision-seteban-site-user.sh [--verify]
#
# Variáveis opcionais:
#   SETEBAN_DB_USER     Nome do usuário do site (padrão: seteban_site)
#   SETEBAN_DB_HOST     Host permitido no GRANT (padrão: localhost)
#   DB_HOST             Host do servidor MySQL (padrão: lido do .env ou 127.0.0.1)
#   DB_PORT             Porta do servidor MySQL (padrão: lido do .env ou 3306)
#   DB_DATABASE         Nome do banco compartilhado (padrão: lido do .env)
#   DB_ADMIN_USERNAME   Usuário administrativo com permissão de GRANT (padrão: DB_USERNAME do .env)
#   DB_ADMIN_PASSWORD   Senha do usuário administrativo (padrão: DB_PASSWORD do .env)

VERIFY=false
if [[ "${1:-}" == "--verify" ]]; then
    VERIFY=true
fi

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="$APP_DIR/.env"

env_get() {
    local key="$1"
    if [[ ! -f "$ENV_FILE" ]]; then
        printf ''
        return 0
    fi
    local line
    line="$(grep -E "^${key}=" "$ENV_FILE" | tail -n 1 || true)"
    if [[ -z "$line" ]]; then
        printf ''
        return 0
    fi
    printf '%s' "${line#*=}" | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

DB_HOST="${DB_HOST:-$(env_get DB_HOST)}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-$(env_get DB_PORT)}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-$(env_get DB_DATABASE)}"
DB_ADMIN_USERNAME="${DB_ADMIN_USERNAME:-$(env_get DB_USERNAME)}"
DB_ADMIN_PASSWORD="${DB_ADMIN_PASSWORD:-$(env_get DB_PASSWORD)}"

SETEBAN_DB_USER="${SETEBAN_DB_USER:-seteban_site}"
SETEBAN_DB_HOST="${SETEBAN_DB_HOST:-localhost}"
SETEBAN_DB_PASSWORD="${SETEBAN_DB_PASSWORD:-}"

if [[ -z "$DB_DATABASE" ]]; then
    echo "Erro: DB_DATABASE não definido (configure no .env ou passe via variável de ambiente)." >&2
    exit 1
fi

if [[ -z "$DB_ADMIN_USERNAME" ]]; then
    echo "Erro: DB_ADMIN_USERNAME / DB_USERNAME não definido." >&2
    exit 1
fi

if [[ -z "$SETEBAN_DB_PASSWORD" ]]; then
    echo "Erro: defina SETEBAN_DB_PASSWORD com uma senha forte antes de executar." >&2
    exit 1
fi

if [[ ! "$DB_DATABASE" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "Erro: nome de banco inválido: $DB_DATABASE" >&2
    exit 1
fi

if [[ ! "$SETEBAN_DB_USER" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "Erro: nome de usuário inválido: $SETEBAN_DB_USER" >&2
    exit 1
fi

if [[ ! "$SETEBAN_DB_HOST" =~ ^[A-Za-z0-9._%-]+$ ]]; then
    echo "Erro: host inválido no GRANT: $SETEBAN_DB_HOST" >&2
    exit 1
fi

TMP_DIR="$(mktemp -d)"
umask 077
ADMIN_CNF="$TMP_DIR/admin.cnf"
SITE_CNF="$TMP_DIR/site.cnf"

cleanup() {
    rm -rf "$TMP_DIR"
}
trap cleanup EXIT

cat > "$ADMIN_CNF" <<EOF
[client]
host=${DB_HOST}
port=${DB_PORT}
user=${DB_ADMIN_USERNAME}
password=${DB_ADMIN_PASSWORD}
EOF

ESCAPED_PASS="${SETEBAN_DB_PASSWORD//\'/\'\'}"

mysql --defaults-extra-file="$ADMIN_CNF" <<SQL
CREATE USER IF NOT EXISTS '${SETEBAN_DB_USER}'@'${SETEBAN_DB_HOST}' IDENTIFIED BY '${ESCAPED_PASS}';
ALTER USER '${SETEBAN_DB_USER}'@'${SETEBAN_DB_HOST}' IDENTIFIED BY '${ESCAPED_PASS}';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${SETEBAN_DB_USER}'@'${SETEBAN_DB_HOST}';
GRANT INSERT ON \`${DB_DATABASE}\`.\`seteban_inscricoes\` TO '${SETEBAN_DB_USER}'@'${SETEBAN_DB_HOST}';
FLUSH PRIVILEGES;
SHOW GRANTS FOR '${SETEBAN_DB_USER}'@'${SETEBAN_DB_HOST}';
SQL

echo "Usuário '${SETEBAN_DB_USER}'@'${SETEBAN_DB_HOST}' provisionado com permissão exclusiva de INSERT em ${DB_DATABASE}.seteban_inscricoes."

if [[ "$VERIFY" == true ]]; then
    cat > "$SITE_CNF" <<EOF
[client]
host=${DB_HOST}
port=${DB_PORT}
user=${SETEBAN_DB_USER}
password=${SETEBAN_DB_PASSWORD}
database=${DB_DATABASE}
EOF

    SMOKE_EMAIL="smoke-test-$(date +%s)@example.invalid"

    echo "Executando verificação de privilégios (--verify)..."

    mysql --defaults-extra-file="$SITE_CNF" -e "
        INSERT INTO seteban_inscricoes
            (nome, email, whatsapp, whatsapp_digits, curso, unidade, lgpd_consentimento_em, origem)
        VALUES
            ('Smoke Test SETEBAN', '${SMOKE_EMAIL}', '(62) 98163-1570', '62981631570', 'bacharel-livre-em-teologia', 'sede', NOW(), 'site-seteban');
    "
    echo "  [OK] INSERT permitido."

    if mysql --defaults-extra-file="$SITE_CNF" -e "SELECT id FROM seteban_inscricoes LIMIT 1;" >/dev/null 2>&1; then
        echo "  [FALHA] SELECT deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] SELECT negado."

    if mysql --defaults-extra-file="$SITE_CNF" -e "UPDATE seteban_inscricoes SET nome = 'x' WHERE email = '${SMOKE_EMAIL}';" >/dev/null 2>&1; then
        echo "  [FALHA] UPDATE deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] UPDATE negado."

    if mysql --defaults-extra-file="$SITE_CNF" -e "DELETE FROM seteban_inscricoes WHERE email = '${SMOKE_EMAIL}';" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado."

    mysql --defaults-extra-file="$ADMIN_CNF" "$DB_DATABASE" -e "DELETE FROM seteban_inscricoes WHERE email = '${SMOKE_EMAIL}';"
    echo "Verificação concluída e registro de smoke test removido."
fi
