# Integração Painel ↔ Site SETEBAN-GO (Pré-inscrições)

O site do SETEBAN-GO (`cbn-go/site-seteban-go`) e o painel administrativo da CBN-GO (`cbn-go/portal-cbngo-admin`) compartilham o **mesmo banco MySQL**, seguindo o mesmo princípio arquitetural da [integração com o portal público](integracao-portal-publico.md):

- **O painel é o único dono do schema.** Apenas `portal-cbngo-admin` executa migrations (`php artisan migrate`). O site nunca cria nem altera tabelas.
- **O site do SETEBAN-GO só grava pré-inscrições.** Ele se conecta com um usuário MySQL dedicado (`seteban_site`) cuja única permissão é `INSERT` na tabela `seteban_inscricoes` — sem `SELECT`, `UPDATE`, `DELETE` nem acesso a qualquer outra tabela do banco compartilhado.
- **A secretaria consulta pelo painel.** Na v1 do módulo, o model `App\Models\SetebanInscricao` é somente leitura no painel.
- **Falha de banco no site não pode perder a inscrição.** O registro no banco complementa o envio de e-mail e o encaminhamento para o WhatsApp (conforme [cbn-go/site-seteban-go#31](https://github.com/cbn-go/site-seteban-go/issues/31)).

---

## Contrato da tabela `seteban_inscricoes`

Migration dona do schema: `database/migrations/2026_12_08_150000_create_seteban_inscricoes_table.php`.

Os campos espelham exatamente a saída validada de `site-seteban-go/src/Forms/EnrollmentValidator.php`:

| Coluna | Tipo MySQL | Nulo | Padrão | Índice | Observação |
| --- | --- | :---: | --- | :---: | --- |
| `id` | `BIGINT UNSIGNED AUTO_INCREMENT` | Não | — | PK | Identificador da pré-inscrição |
| `nome` | `VARCHAR(150)` | Não | — | — | Nome completo do candidato (3–120 chars no site) |
| `email` | `VARCHAR(190)` | Não | — | — | E-mail validado do candidato |
| `whatsapp` | `VARCHAR(20)` | Não | — | — | Número formatado, ex.: `(62) 98163-1570` |
| `whatsapp_digits` | `VARCHAR(15)` | Não | — | `INDEX` | Somente dígitos (10 ou 11 dígitos sem DDI `55`), usado na busca com/sem máscara |
| `cidade_uf` | `VARCHAR(120)` | Sim | `NULL` | — | Ex.: `Goiânia/GO` |
| `igreja` | `VARCHAR(150)` | Sim | `NULL` | — | Igreja onde o candidato congrega |
| `pastor` | `VARCHAR(150)` | Sim | `NULL` | — | Opcional; gravar `NULL` quando vazio |
| `curso` | `VARCHAR(80)` | Não | — | — | Slug do curso (atualmente `bacharel-livre-em-teologia`) |
| `modalidade` | `VARCHAR(30)` | Sim | `NULL` | — | `Presencial` ou `Semipresencial` |
| `unidade` | `VARCHAR(30)` | Não | — | `INDEX` | Slug da unidade: `sede`, `renovo`, `filadelfia`, `anapolis`, `rio-verde` |
| `observacoes` | `TEXT` | Sim | `NULL` | — | Texto puro (até 1000 chars); gravar `NULL` quando vazio. Nunca renderizar como HTML no painel |
| `lgpd_consentimento_em` | `DATETIME` | Não | — | — | Data e hora (UTC/servidor) do aceite LGPD no formulário |
| `origem` | `VARCHAR(40)` | Não | `'site-seteban'` | — | Identificador do canal de origem |
| `created_at` | `DATETIME` | Não | `CURRENT_TIMESTAMP` | `INDEX` | Data/hora de gravação da pré-inscrição (tabela sem `updated_at`) |

### Slugs de referência

- **Cursos:** `bacharel-livre-em-teologia`
- **Modalidades:** `Presencial`, `Semipresencial`
- **Unidades:** `sede`, `renovo`, `filadelfia`, `anapolis`, `rio-verde`

### Exemplo de `INSERT` via PDO (`site-seteban-go#31`)

O usuário `seteban_site` **não** possui permissão de `SELECT`, portanto o repositório do site deve executar apenas `INSERT` com prepared statements (sem depender de queries de verificação posterior):

```sql
INSERT INTO seteban_inscricoes (
    nome,
    email,
    whatsapp,
    whatsapp_digits,
    cidade_uf,
    igreja,
    pastor,
    curso,
    modalidade,
    unidade,
    observacoes,
    lgpd_consentimento_em,
    origem
) VALUES (
    :nome,
    :email,
    :whatsapp,
    :whatsapp_digits,
    :cidade_uf,
    :igreja,
    :pastor,
    :curso,
    :modalidade,
    :unidade,
    :observacoes,
    :lgpd_consentimento_em,
    :origem
);
```

- `created_at` é preenchido automaticamente pelo MySQL (`DEFAULT CURRENT_TIMESTAMP`) caso omitido, ou pode ser enviado explicitamente no formato `Y-m-d H:i:s`.
- Campos opcionais vazios (`pastor`, `observacoes`, etc.) devem ser enviados como `null` no binding PDO.

---

## Usuário MySQL `seteban_site` (somente `INSERT`)

### Princípio de segurança

Um comprometimento eventual do site público **não** pode permitir a leitura (`SELECT`), alteração (`UPDATE`) ou remoção (`DELETE`) de dados pessoais (LGPD) dos candidatos, tampouco qualquer acesso às demais tabelas do banco compartilhado (`users`, `ministers`, `juban_reports`, etc.).

### 1. Ambiente de Staging / Local / MySQL gerenciado

SQL canônico (substituindo `<DB_DATABASE>`, `<HOST>` e `<SENHA_FORTE>`):

```sql
CREATE USER IF NOT EXISTS 'seteban_site'@'localhost' IDENTIFIED BY '<SENHA_FORTE>';
ALTER USER 'seteban_site'@'localhost' IDENTIFIED BY '<SENHA_FORTE>';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'seteban_site'@'localhost';
GRANT INSERT ON `<DB_DATABASE>`.`seteban_inscricoes` TO 'seteban_site'@'localhost';
FLUSH PRIVILEGES;
SHOW GRANTS FOR 'seteban_site'@'localhost';
```

> Em ambientes Docker ou com banco em host separado (ex.: TCP `127.0.0.1` ou rede privada), ajuste o host do `GRANT` (`'%'` ou IP específico do servidor web).

Também está disponível o script idempotente [`scripts/provision-seteban-site-user.sh`](../scripts/provision-seteban-site-user.sh), que lê as credenciais administrativas do `.env` sem expor senhas na linha de comando e suporta verificação automática (`--verify`):

```bash
SETEBAN_DB_PASSWORD='SENHA_FORTE_GERADA' \
SETEBAN_DB_USER='seteban_site' \
SETEBAN_DB_HOST='localhost' \
bash scripts/provision-seteban-site-user.sh --verify
```

### 2. Ambiente de Produção (Hostinger)

Na conta compartilhada da Hostinger (veja [deploy-producao.md](deploy-producao.md)):

- **Banco compartilhado:** `u579305537_cbngo` (`host = localhost`)
- **Prefixo obrigatório de usuário no hPanel:** `u579305537_` (ex.: `u579305537_seteban_site`)

Passos operacionais na Hostinger:

1. Garanta que a migration já rodou em produção (`php artisan migrate --force` via pipeline de deploy) e que a tabela `seteban_inscricoes` existe em `u579305537_cbngo`.
2. Crie o usuário MySQL `u579305537_seteban_site` no hPanel (Bancos de Dados → Gerenciamento) com uma senha forte gerada exclusivamente para este fim e associe-o ao banco `u579305537_cbngo`.
3. Restrinja os privilégios para **apenas `INSERT`**:
   - **Preferencial (nível de tabela via SQL, quando permitido pelo provedor):**
     ```sql
     REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'u579305537_seteban_site'@'localhost';
     GRANT INSERT ON `u579305537_cbngo`.`seteban_inscricoes` TO 'u579305537_seteban_site'@'localhost';
     FLUSH PRIVILEGES;
     ```
   - **Caso o hPanel não permita `GRANT` em nível de tabela via CLI:** no editor de permissões do hPanel, desmarque todas as permissões exceto **`INSERT`** (nunca conceda `SELECT`, `UPDATE`, `DELETE`, `DROP`, `ALTER` ou `CREATE`).
4. Configure o `.env` do site do SETEBAN-GO (nunca versionado):
   ```env
   ENROLLMENT_STORE_ENABLED=true
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=u579305537_cbngo
   DB_USERNAME=u579305537_seteban_site
   DB_PASSWORD=<SENHA_FORTE>
   ```
5. Valide manualmente as permissões conectando com o usuário do site antes de habilitar `ENROLLMENT_STORE_ENABLED=true`:
   ```bash
   # Deve mostrar apenas GRANT INSERT
   mysql -u u579305537_seteban_site -p -e "SHOW GRANTS FOR CURRENT_USER();"

   # Deve falhar com ERROR 1142 (42000): SELECT command denied
   mysql -u u579305537_seteban_site -p u579305537_cbngo -e "SELECT id FROM seteban_inscricoes LIMIT 1;"

   # Deve falhar com ERROR 1142 (42000): UPDATE command denied
   mysql -u u579305537_seteban_site -p u579305537_cbngo -e "UPDATE seteban_inscricoes SET nome = 'x' WHERE id = 1;"

   # Deve falhar com ERROR 1142 (42000): DELETE command denied
   mysql -u u579305537_seteban_site -p u579305537_cbngo -e "DELETE FROM seteban_inscricoes WHERE id = 1;"
   ```

---

## Verificação automatizada (CI)

O teste [`tests/Feature/Database/SetebanSiteMysqlPrivilegesTest.php`](../tests/Feature/Database/SetebanSiteMysqlPrivilegesTest.php) é executado automaticamente contra MySQL 8.0 no job `tests-mysql` do GitHub Actions e valida:

1. Provisionamento do usuário `seteban_site` com `GRANT INSERT ON <db>.seteban_inscricoes`.
2. Conexão PDO independente executando `INSERT` com prepared statement (deve persistir a linha).
3. Bloqueio explícito (MySQL error `1142`) para `SELECT`, `UPDATE` e `DELETE` em `seteban_inscricoes`, além de `SELECT` em `users`.

---

## LGPD, Controle de Acesso (RBAC) e Retenção de Dados

As pré-inscrições contêm dados pessoais de candidatos (nome, e-mail, WhatsApp, cidade/UF, igreja e pastor), coletados sob consentimento explícito (`lgpd_consentimento_em`) exclusivamente para atendimento e processo de matrícula no SETEBAN-GO.

### Controle de acesso (RBAC)
- **Permissão:** `seteban_inscricoes.view` (registrada em `AppServiceProvider` e aplicada pela `SetebanInscricaoPolicy` via `User::canViewSetebanInscricoes()`).
- **Quem pode acessar:**
  - **`Super Administrador`** (`UserRole::SUPER_ADMIN`), ativo;
  - **`Secretaria SETEBAN`** (`UserRole::SETEBAN_SECRETARY`, slug `seteban_secretary`), ativo — conta dedicada e isolada exclusivamente ao módulo `/admin/seteban/inscricoes`;
  - **Qualquer usuário ativo com a capacidade adicional `users.can_access_seteban_inscricoes = true`** (ex.: **Ministro Ormiban** que também atua na direção/secretaria do SETEBAN-GO, mantendo `users.role = minister`, acesso completo ao `/ormiban` e login por CPF).
- **Isolamento no `/admin`:** usuários sem `hasAdminPanelAccess()` (tanto `Secretaria SETEBAN` pura quanto `Ministro` + `can_access_seteban_inscricoes`) são protegidos pelo middleware `EnsureAdminPanelModuleAccess`, podendo acessar apenas `/admin/seteban/inscricoes*`; visitas a `/admin` redirecionam para o módulo e todas as demais rotas do `/admin` (inclusive igrejas, projetos sociais e estratégia) retornam `403`.
- **Demais perfis da CBN-GO (sem a capacidade):** não veem o módulo e recebem `403` em qualquer tentativa de acesso direto à lista ou à ficha.
- **Somente leitura na v1:** `SetebanInscricaoPolicy` nega `create`, `update`, `delete` e `deleteAny` para todos os perfis.
- **Atribuição:** apenas `Super Administrador` pode atribuir o perfil `Secretaria SETEBAN` ou marcar/desmarcar a capacidade `Acesso às Inscrições SETEBAN` em `/admin/users` (`UserPolicy::manageSetebanAccess`).

### Auditoria de acesso às fichas
- Toda abertura autorizada de uma ficha (`ViewSetebanInscricao::mount`) grava um registro imutável em `seteban_inscricao_access_logs` (`inscricao_id`, `user_id`, `ip`, `user_agent` e `accessed_at`).
- Tentativas negadas (`403`) são bloqueadas antes da abertura e não geram registros de leitura.

### Aviso de finalidade e prazo de retenção
- **Aviso no módulo:** exibido no topo da listagem e da ficha de cada pré-inscrição, reforçando o uso exclusivo para contato de matrícula e o registro dos acessos.
- **Prazo de retenção acordado:** **12 meses** a partir da data da pré-inscrição (`created_at`), cobrindo dois ciclos semestrais de matrícula. O valor é mantido em `config/seteban.php` (`lgpd.retention_months = 12`).
- **Exclusão / anonimização automatizada:** fora do escopo da v1; será implementada em uma próxima versão com comando agendado respeitando `config('seteban.lgpd.retention_months')`.

---

## Fundação do Conteúdo do Site (`SETEBAN — Site`, #145)

Além do módulo de pré-inscrições (`SETEBAN-GO`), o painel hospeda o módulo editorial **`SETEBAN — Site`**, base para os cadastros de unidades, horários, cursos, valores, contato e blog consumidos pelo site público (`cbn-go/site-seteban-go`).

### Convenção das tabelas `seteban_*` de conteúdo
- Todas as tabelas de conteúdo usam o prefixo `seteban_*` e possuem `created_at`, `updated_at` e `updated_by` (FK `users.id` com `ON DELETE SET NULL`).
- Todos os models de conteúdo utilizam a trait `App\Models\Concerns\TracksSetebanContent`, que automaticamente:
  1. Preenche `updated_by` com o usuário autenticado;
  2. Grava log imutável em `seteban_conteudo_audit_logs` (`recurso`, `registro_id`, `acao`, `user_id`, `valores_anteriores`, `valores_novos`, `ip`, `user_agent`, `created_at`);
  3. Incrementa atomicamente `seteban_conteudo_versao.versao` (linha singleton `id = 1`) para que o site público invalide seu cache consultando apenas `SELECT versao, updated_at FROM seteban_conteudo_versao WHERE id = 1`.

### Controle de acesso (`Editor do site SETEBAN`)
- **Perfil dedicado:** `UserRole::SETEBAN_SITE_EDITOR` (`seteban_site_editor`, rótulo **"Editor do site SETEBAN"**), isolado no `/admin` para as rotas `/admin/seteban/site/*`.
- **Separação de papéis:** a `Secretaria SETEBAN` (`seteban_secretary`) **não** recebe acesso ao conteúdo do site automaticamente, e o `Editor do site SETEBAN` **não** recebe acesso às pré-inscrições (`seteban_inscricoes`).
- **Acúmulo explícito (opcional):** somente `Super Administrador` pode atribuir o perfil `Editor do site SETEBAN` ou habilitar a capacidade adicional `users.can_access_seteban_site` em `/admin/users`.
- **Permissões granulares por recurso:** registradas em `App\Support\SetebanSitePermissions` como Gates `seteban_site.<recurso>.<acao>` (`view`, `create`, `update`, `delete`) e aplicadas via `App\Policies\SetebanSiteResourcePolicy`.

### Disco de imagens dedicado (`seteban`)
- Configurado em `config/filesystems.php` com visibilidade pública e URL estável:
  - Padrão: `storage/app/public/seteban` → `{APP_URL}/storage/seteban/...` (ex.: `https://painel.cbngo.org.br/storage/seteban/...`).
  - Sobrescrita opcional em produção via `.env`: `SETEBAN_MEDIA_ROOT` e `SETEBAN_MEDIA_URL`.
- Regras aplicadas por `App\Services\Seteban\SetebanImageService` e `App\Filament\Support\SetebanImageField`:
  - Formatos permitidos: **JPG, PNG e WebP** (validados por MIME e decodificação real GD);
  - Tamanho máximo: **5 MB** (`5120 KB`);
  - Dimensões mínimas: **400 × 300 px**;
  - **Texto alternativo obrigatório** (mínimo 5, máximo 255 caracteres);
  - Geração automática de versão redimensionada em WebP com lado máximo de **1600 px** sem ampliar imagens menores (`scaleDown`), persistindo `largura` e `altura` finais em `seteban_midias`.

### Usuário MySQL `seteban_site_leitura` (somente `SELECT` no conteúdo)

O site público utiliza um usuário MySQL **separado** de `seteban_site` (`INSERT`-only em inscrições), com `SELECT` restrito exclusivamente às tabelas listadas em `config('seteban.content_tables')`:

```sql
CREATE USER IF NOT EXISTS 'seteban_site_leitura'@'localhost' IDENTIFIED BY '<SENHA_FORTE>';
ALTER USER 'seteban_site_leitura'@'localhost' IDENTIFIED BY '<SENHA_FORTE>';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_conteudo_versao` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_midias` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_unidades` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_horarios` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_cursos` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_curso_unidade` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_disciplinas` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_valores` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_contato` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_categorias_blog` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_posts` TO 'seteban_site_leitura'@'localhost';
GRANT SELECT ON `<DB_DATABASE>`.`seteban_posts_redirecionamentos` TO 'seteban_site_leitura'@'localhost';
FLUSH PRIVILEGES;
SHOW GRANTS FOR 'seteban_site_leitura'@'localhost';
```

Script idempotente de provisionamento e verificação (`--verify`):

```bash
SETEBAN_READ_DB_PASSWORD='SENHA_FORTE_GERADA' \
SETEBAN_READ_DB_USER='seteban_site_leitura' \
SETEBAN_READ_DB_HOST='localhost' \
bash scripts/provision-seteban-site-leitura-user.sh --verify
```

- **Produção (Hostinger):** crie `u579305537_seteban_leitura` no banco `u579305537_cbngo` concedendo exclusivamente `SELECT` nas tabelas de `config('seteban.content_tables')` — **nunca** conceda acesso a `seteban_inscricoes`, `seteban_inscricao_access_logs`, `seteban_conteudo_audit_logs` nem às demais tabelas do painel.
- **Verificação automatizada (CI):** [`tests/Feature/Database/SetebanSiteLeituraMysqlPrivilegesTest.php`](../tests/Feature/Database/SetebanSiteLeituraMysqlPrivilegesTest.php) valida os `GRANT`s contra MySQL 8.0 no job `tests-mysql`.

### Cadastro de Unidades (`seteban_unidades`, #146)
- **Migration:** `database/migrations/2026_12_09_160000_create_seteban_unidades_table.php`
- **Seeder idempotente:** `Database\Seeders\SetebanUnidadeSeeder` (reproduz as 5 unidades atuais de `unidades.json` com os slugs `sede`, `renovo`, `filadelfia`, `anapolis` e `rio-verde`, sem sobrescrever edições futuras).
- **`slug` imutável:** garantido na interface Filament (`/admin/seteban/site/unidades`), na página de edição e no model `SetebanUnidade`.
- **Unidades inativas:** `ativa = false` remove a unidade de `SetebanUnidade::ativas()` / `opcoesAtivas()` (site e formulário de matrícula), preservando o nome legível em `SetebanInscricao::unidadeOptions()` / `unidadeLabel()` para pré-inscrições antigas.

### Horários por Unidade (`seteban_horarios`, #147)
- **Migration:** `database/migrations/2026_12_09_170000_create_seteban_horarios_table.php` (`unidade_id` com `ON DELETE CASCADE`, `tipo` em `aula`/`atendimento`, `dias_semana` JSON normalizado `seg`..`dom`, `hora_inicio`/`hora_fim` em `CHAR(5)` `HH:MM`, `observacao`, `ordem`, `updated_by`).
- **Gerenciamento integrado:** editado exclusivamente pelo `HorariosRelationManager` dentro de `SetebanUnidadeResource`, sem tela solta na navegação.
- **Regras de integridade (`SetebanHorarioValidator`):** `hora_fim > hora_inicio` e proibição de sobreposição para o mesmo dia da semana e mesmo `tipo` dentro da unidade (horários de tipos distintos, como `aula` e `atendimento` na Sede, podem coexistir).
- **Fallback sem horário:** unidades sem registros em `seteban_horarios` (ex.: Anápolis e Rio Verde) devem exibir no site `"Horário a confirmar com a secretaria"` (`SetebanHorario::MENSAGEM_SEM_HORARIO` / `SetebanUnidade::resumoHorarios()`).
- **Seeder idempotente:** `Database\Seeders\SetebanHorarioSeeder` reproduz os 7 horários atuais de `unidades.json` sem sobrescrever edições manuais.

### Cursos e Disciplinas (`seteban_cursos`, `seteban_curso_unidade`, `seteban_disciplinas`, #148)
- **Migrations:** `2026_12_09_180000_create_seteban_cursos_table.php` e `2026_12_09_180100_create_seteban_disciplinas_table.php`.
- **`slug` imutável e curso inativo:** `SetebanCurso` impede alteração de `slug` após criação; `ativo = false` remove o curso de `SetebanCurso::ativos()` / `opcoesAtivos()` (site e matrícula) preservando o rótulo em `SetebanInscricao::cursoOptions()` para inscrições antigas.
- **Carga horária:** `SetebanCurso::cargaHorariaCalculada()` soma as disciplinas como apoio no formulário, preservando `carga_horaria_total` manual independente.
- **Importação CSV com prévia (`SetebanGradeCsvImporter`):** compatível com `content/cursos/modelo-grade-coordenacao.csv` (UTF-8 com/sem BOM, `;` ou `,`, e bloco opcional `campo;valor`), exibindo prévia e erros por linha antes de gravar.
- **Seeder idempotente:** `Database\Seeders\SetebanCursoSeeder` reproduz o curso `bacharel-livre-em-teologia`, seu vínculo com as 5 unidades e as 37 entradas da grade de `cursos.json`.

### Valores e Condições de Pagamento (`seteban_valores`, #149)
- **Migrations:** `2026_12_09_190000_add_exibir_valores_site_to_seteban_cursos_table.php` e `2026_12_09_190100_create_seteban_valores_table.php`.
- **Valores em centavos:** `valor_centavos` (`BIGINT UNSIGNED`, `>= 0`), entrada em reais no formulário (`SetebanValorResource`) com recusa de negativos em dupla camada.
- **Vigência e precedência:** `SetebanCurso::valoresVigentesParaSite(?int $unidadeId, ?CarbonInterface $data)` exibe apenas valores vigentes na data e substitui o valor geral (`unidade_id IS NULL`) pelo específico da unidade quando possuem a mesma descrição.
- **Interruptor por curso:** `seteban_cursos.exibir_valores_site` (padrão `false`); quando desligado, o site continua exibindo `"Consulte a secretaria"` (`SetebanValor::MENSAGEM_CONSULTE_SECRETARIA`).

### Dados de Contato e Redes Sociais (`seteban_contato`, #150)
- **Migration:** `2026_12_09_200000_create_seteban_contato_table.php` (tabela singleton `id = 1`, gerenciada pela página `/admin/seteban/site/contato`).
- **Validações em dupla camada:** WhatsApp estrito em E.164 (`+5562981631570`), e-mails válidos (`email_secretaria`, `email_inscricoes`, `email_contato`) e URLs `https://` (`instagram_url`, `facebook_url`, `youtube_url`, `portal_aluno_url`).
- **Auditoria:** toda alteração nos dados de contato (incluindo e-mails de destino dos formulários) grava diff antes/depois em `seteban_conteudo_audit_logs` e incrementa `seteban_conteudo_versao`.
- **Seeder idempotente:** `Database\Seeders\SetebanContatoSeeder` reproduz os valores atuais do site sem sobrescrever edições manuais.

### Blog: Postagens, Categorias e Agendamento (`seteban_categorias_blog`, `seteban_posts`, `seteban_posts_redirecionamentos`, #151)
- **Migrations:** `2026_12_10_100000_create_seteban_categorias_blog_table.php`, `2026_12_10_100100_create_seteban_posts_table.php` e `2026_12_10_100200_create_seteban_posts_redirecionamentos_table.php`.
- **Telas no painel:** `/admin/seteban/site/blog` (`SetebanPostResource`) e `/admin/seteban/site/blog-categorias` (`SetebanCategoriaBlogResource`, com drag-and-drop auditado).
- **Regra de visibilidade no site público (`site-seteban-go#36`):**
  - Exibir apenas registros em que `status = 'publicado' OR (status = 'agendado' AND publicado_em <= NOW())` (`SetebanPost::scopeVisiveisNoSite()`).
  - Rascunhos e postagens agendadas para o futuro **nunca** aparecem na listagem nem em `/blog/{slug}` sem link assinado de pré-visualização.
- **Sanitização de HTML (`SetebanBlogHtmlSanitizer`):** remove `<script>`, `<style>`, atributos `on*`, URLs `javascript:`/`data:` e `<iframe>` arbitrários, preservando exclusivamente embeds HTTPS do YouTube (`https://www.youtube.com/embed/{id}` e `https://www.youtube-nocookie.com/embed/{id}`).
- **Imutabilidade de `slug` e redirecionamento:** o campo `slug` é bloqueado na edição após a primeira publicação (`primeira_publicacao_em`); eventuais alterações administrativas de slug em postagens já publicadas registram automaticamente o mapeamento em `seteban_posts_redirecionamentos` (`slug_antigo` → `post_id`) para redirecionamento HTTP 301 no site (`SetebanPost::resolverParaSite()`).
- **Pré-visualização assinada (HMAC-SHA256):** `SetebanPostPreviewSigner` gera `{SETEBAN_SITE_URL}/blog/{slug}?preview_id={id}&expires={unix_ts}&signature={hmac}`, onde `signature = hash_hmac('sha256', "{id}|{slug}|{expires}", SETEBAN_PREVIEW_SECRET)`. O site público valida expiração (`expires >= time()`) e assinatura com `hash_equals` usando o mesmo segredo compartilhado (`SETEBAN_PREVIEW_SECRET`).
- **Seeder idempotente:** `Database\Seeders\SetebanCategoriaBlogSeeder` cria as 4 categorias iniciais (`avisos`, `eventos`, `artigos`, `formaturas`) sem sobrescrever alterações futuras.


