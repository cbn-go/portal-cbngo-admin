#!/usr/bin/env bash
set -euo pipefail

# Provisiona (de forma idempotente) o usuário MySQL `seteban_site_leitura` utilizado
# pelo site público do SETEBAN-GO com privilégio estritamente SELECT nas tabelas de
# conteúdo (`seteban_*`, exceto `seteban_inscricoes`, logs de auditoria e tabelas do painel).
#
# Uso:
#   SETEBAN_READ_DB_PASSWORD='...' bash scripts/provision-seteban-site-leitura-user.sh [--verify]
#
# Variáveis opcionais:
#   SETEBAN_READ_DB_USER     Nome do usuário de leitura (padrão: seteban_site_leitura)
#   SETEBAN_READ_DB_HOST     Host permitido no GRANT (padrão: localhost)
#   DB_HOST                  Host do servidor MySQL (padrão: lido do .env ou 127.0.0.1)
#   DB_PORT                  Porta do servidor MySQL (padrão: lido do .env ou 3306)
#   DB_DATABASE              Nome do banco compartilhado (padrão: lido do .env)
#   DB_ADMIN_USERNAME        Usuário administrativo com permissão de GRANT (padrão: DB_USERNAME do .env)
#   DB_ADMIN_PASSWORD        Senha do usuário administrativo (padrão: DB_PASSWORD do .env)

VERIFY=false
if [[ "${1:-}" == "--verify" ]]; then
    VERIFY=true
fi

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="$APP_DIR/.env"

# Allowlist canônica (alinhada com config/seteban.php -> content_tables).
# Ao adicionar novas tabelas de conteúdo (#146-#151), inclua-as aqui e reexecute o script.
CONTENT_TABLES=(
    "seteban_conteudo_versao"
    "seteban_midias"
    "seteban_unidades"
    "seteban_horarios"
    "seteban_cursos"
    "seteban_curso_unidade"
    "seteban_disciplinas"
    "seteban_valores"
    "seteban_contato"
    "seteban_categorias_blog"
    "seteban_posts"
    "seteban_posts_redirecionamentos"
)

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

SETEBAN_READ_DB_USER="${SETEBAN_READ_DB_USER:-seteban_site_leitura}"
SETEBAN_READ_DB_HOST="${SETEBAN_READ_DB_HOST:-localhost}"
SETEBAN_READ_DB_PASSWORD="${SETEBAN_READ_DB_PASSWORD:-}"

if [[ -z "$DB_DATABASE" ]]; then
    echo "Erro: DB_DATABASE não definido (configure no .env ou passe via variável de ambiente)." >&2
    exit 1
fi

if [[ -z "$DB_ADMIN_USERNAME" ]]; then
    echo "Erro: DB_ADMIN_USERNAME / DB_USERNAME não definido." >&2
    exit 1
fi

if [[ -z "$SETEBAN_READ_DB_PASSWORD" ]]; then
    echo "Erro: defina SETEBAN_READ_DB_PASSWORD com uma senha forte antes de executar." >&2
    exit 1
fi

if [[ ! "$DB_DATABASE" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "Erro: nome de banco inválido: $DB_DATABASE" >&2
    exit 1
fi

if [[ ! "$SETEBAN_READ_DB_USER" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "Erro: nome de usuário inválido: $SETEBAN_READ_DB_USER" >&2
    exit 1
fi

if [[ ! "$SETEBAN_READ_DB_HOST" =~ ^[A-Za-z0-9._%-]+$ ]]; then
    echo "Erro: host inválido no GRANT: $SETEBAN_READ_DB_HOST" >&2
    exit 1
fi

TMP_DIR="$(mktemp -d)"
umask 077
ADMIN_CNF="$TMP_DIR/admin.cnf"
READ_CNF="$TMP_DIR/read.cnf"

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

ESCAPED_PASS="${SETEBAN_READ_DB_PASSWORD//\'/\'\'}"

GRANTS_SQL=""
for table in "${CONTENT_TABLES[@]}"; do
    if [[ ! "$table" =~ ^seteban_[a-z0-9_]+$ ]]; then
        echo "Erro: nome de tabela inválido na allowlist: $table" >&2
        exit 1
    fi
    GRANTS_SQL+="GRANT SELECT ON \`${DB_DATABASE}\`.\`${table}\` TO '${SETEBAN_READ_DB_USER}'@'${SETEBAN_READ_DB_HOST}';"$'\n'
done

mysql --defaults-extra-file="$ADMIN_CNF" <<SQL
CREATE USER IF NOT EXISTS '${SETEBAN_READ_DB_USER}'@'${SETEBAN_READ_DB_HOST}' IDENTIFIED BY '${ESCAPED_PASS}';
ALTER USER '${SETEBAN_READ_DB_USER}'@'${SETEBAN_READ_DB_HOST}' IDENTIFIED BY '${ESCAPED_PASS}';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${SETEBAN_READ_DB_USER}'@'${SETEBAN_READ_DB_HOST}';
${GRANTS_SQL}FLUSH PRIVILEGES;
SHOW GRANTS FOR '${SETEBAN_READ_DB_USER}'@'${SETEBAN_READ_DB_HOST}';
SQL

echo "Usuário '${SETEBAN_READ_DB_USER}'@'${SETEBAN_READ_DB_HOST}' provisionado com SELECT exclusivo nas tabelas de conteúdo do SETEBAN-GO."

if [[ "$VERIFY" == true ]]; then
    cat > "$READ_CNF" <<EOF
[client]
host=${DB_HOST}
port=${DB_PORT}
user=${SETEBAN_READ_DB_USER}
password=${SETEBAN_READ_DB_PASSWORD}
database=${DB_DATABASE}
EOF

    echo "Executando verificação de privilégios (--verify)..."

    for table in "${CONTENT_TABLES[@]}"; do
        mysql --defaults-extra-file="$READ_CNF" -e "SELECT COUNT(*) FROM \`${table}\`;" >/dev/null
        echo "  [OK] SELECT permitido em ${table}."
    done

    if mysql --defaults-extra-file="$READ_CNF" -e "UPDATE seteban_conteudo_versao SET versao = versao + 1 WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] UPDATE em seteban_conteudo_versao deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] UPDATE negado em seteban_conteudo_versao."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_conteudo_versao WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_conteudo_versao deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_conteudo_versao."

    if mysql --defaults-extra-file="$READ_CNF" -e "INSERT INTO seteban_midias (pasta, caminho, texto_alternativo, largura, altura, mime_type, tamanho_bytes) VALUES ('geral', 'smoke.webp', 'smoke', 400, 300, 'image/webp', 100);" >/dev/null 2>&1; then
        echo "  [FALHA] INSERT em seteban_midias deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] INSERT negado em seteban_midias."

    if mysql --defaults-extra-file="$READ_CNF" -e "INSERT INTO seteban_unidades (slug, nome, tipo, logradouro, cidade, uf, ordem, ativa) VALUES ('smoke', 'Smoke', 'extensao', 'Rua 1', 'Goiânia', 'GO', 99, 1);" >/dev/null 2>&1; then
        echo "  [FALHA] INSERT em seteban_unidades deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] INSERT negado em seteban_unidades."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_horarios WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_horarios deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_horarios."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_cursos WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_cursos deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_cursos."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_disciplinas WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_disciplinas deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_disciplinas."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_valores WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_valores deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_valores."

    if mysql --defaults-extra-file="$READ_CNF" -e "UPDATE seteban_contato SET email_inscricoes = 'x@x.test' WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] UPDATE em seteban_contato deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] UPDATE negado em seteban_contato."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_categorias_blog WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_categorias_blog deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_categorias_blog."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_posts WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_posts deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_posts."

    if mysql --defaults-extra-file="$READ_CNF" -e "DELETE FROM seteban_posts_redirecionamentos WHERE id = 1;" >/dev/null 2>&1; then
        echo "  [FALHA] DELETE em seteban_posts_redirecionamentos deveria ter sido negado!" >&2
        exit 1
    fi
    echo "  [OK] DELETE negado em seteban_posts_redirecionamentos."

    for denied_table in seteban_inscricoes seteban_inscricao_access_logs seteban_conteudo_audit_logs users; do
        if mysql --defaults-extra-file="$READ_CNF" -e "SELECT 1 FROM \`${denied_table}\` LIMIT 1;" >/dev/null 2>&1; then
            echo "  [FALHA] SELECT em ${denied_table} deveria ter sido negado!" >&2
            exit 1
        fi
        echo "  [OK] SELECT negado em ${denied_table}."
    done

    echo "Verificação de privilégios concluída com sucesso."
fi
