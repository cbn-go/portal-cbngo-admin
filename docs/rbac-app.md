# Matriz RBAC do App CBN-GO

Documento de referência da issue [#179](https://github.com/cbn-go/portal-cbngo-admin/issues/179) (épico [#162](https://github.com/cbn-go/portal-cbngo-admin/issues/162)).

A **API Laravel é a única autoridade de autorização**: o shell do App CBN-GO (`app-cbngo`, Web + iOS + Android) usa `abilities` retornadas por `POST /api/auth/login` e `GET /api/me` apenas para ocultar módulos e rotas sem permissão na interface (UX), **nunca** substituindo o enforcement no servidor via Policies, Gates e middleware.

---

## 1. Matriz Papel × Módulo do Shell

Os 6 módulos de alto nível do app são definidos em `App\Enums\AppModule` (espelhando `APP_MODULES` em `app-cbngo/packages/app-core`).

| Papel (`App\Enums\UserRole`) | `financeiro` | `eventos` | `igrejas` | `pastores` | `site` | `documentos` | Escopo / Observações |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | --- |
| `super_admin` | Sim | Sim | Sim | Sim | Sim | Sim | Acesso total a todos os módulos, painéis e Policies |
| `convention_editor` | Sim | Sim | Sim | Sim | Sim | Não | `DocumentPolicy` restrita a `super_admin`; na JUBAN não pode deletar transações |
| `juban_treasurer` | Sim | Não | Não | Não | Não | Não | `JubanTransactionPolicy` (view/create/update/delete/export) + `JubanReportPolicy` (view/create) |
| `juban_president` | Sim | Não | Não | Não | Não | Não | Somente leitura/exportação em `JubanTransactionPolicy` e `JubanReportPolicy` |
| `fiscal_council` | Sim | Não | Não | Não | Não | Não | `JubanReportPolicy` (visualização/parecer conforme status); sem acesso a transações |
| `minister` | Não | Não | Sim | Não | Não | Não | `ChurchPolicy` restrita à própria igreja (`contentChurchId()`) e missões vinculadas; possui `strategy:view` |
| `author` | Não | Não | Não | Não | Sim | Não | `ArticlePolicy` restrita aos próprios artigos (`article.user_id === user.id`) |
| `church_representative` | Não | Não | Não | Não | Condicional | Não | `NewsPolicy` ativa somente quando `church_id !== null`, restrita à própria igreja |
| `seteban_site_editor` | Não | Não | Não | Não | Sim | Não | `SetebanSiteResourcePolicy` (`seteban:site.manage`) |
| `seteban_secretary` | Não | Não | Não | Não | Não | Não | Possui `seteban:inscricoes.view` (módulo específico futuro); vê estado vazio nos 6 módulos atuais |

### Modificadores de conta

- **`can_access_seteban_site = true`:** adiciona `seteban:site.manage` e libera `module:site` para qualquer usuário ativo.
- **`can_access_seteban_inscricoes = true`:** adiciona `seteban:inscricoes.view` para qualquer usuário ativo.
- **`is_active = false`:** revoga todas as abilities (`[]`) e bloqueia o acesso à API com `403` (`code: "account_inactive"`), inclusive para tokens já emitidos.

---

## 2. Mapeamento Módulos ↔ Policies & Ações (`allowed_actions`)

`App\Support\AppAbilities::forUser(User $user)` e `App\Enums\AppModule::allowedActionsFor(User $user)` consultam diretamente as Laravel Policies via `Gate::forUser($user)`, garantindo paridade 1:1 entre o que `/api/me` informa e o que a API autoriza.

| Módulo (`id`) | Ability (`Gate`) | Policies Laravel avaliadas | Ações expostas em `allowed_actions` |
| --- | --- | --- | --- |
| `financeiro` | `module:financeiro` | `JubanTransactionPolicy`, `JubanReportPolicy` | `transactions.view`, `transactions.create`, `transactions.export`, `reports.view`, `reports.create` |
| `eventos` | `module:eventos` | `UserRole::hasAdminPanelAccess()` *(base inicial até o épico de Eventos)* | `events.view` |
| `igrejas` | `module:igrejas` | `ChurchPolicy` | `churches.view`, `churches.create` |
| `pastores` | `module:pastores` | `MinisterPolicy` | `ministers.view`, `ministers.create` |
| `site` | `module:site` | `ArticlePolicy`, `NewsPolicy`, `NoticePolicy`, `SetebanSitePermissions` | `articles.view`, `articles.create`, `news.view`, `news.create`, `notices.view`, `notices.create`, `seteban_site.manage` |
| `documentos` | `module:documentos` | `DocumentPolicy` | `documents.view`, `documents.create` |

---

## 3. Enforcement na API

### Endpoints de módulos

- `GET /api/modules` (`auth:sanctum`, `api.active`, `throttle:api`): retorna somente os módulos autorizados para o usuário autenticado, cada um com `id`, `label`, `ability` e `allowed_actions`.
- `GET /api/modules/{module}` (`auth:sanctum`, `api.active`, `throttle:api`): resolve `{module}` via `App\Enums\AppModule` (`404` se inexistente) e valida `Gate::forUser($user)->authorize($module->ability())` (`403` se negado).

### Middleware e Gates reutilizáveis para próximos módulos

- **Gates nomeados:** todas as abilities de `App\Support\AppAbilities::ALL` são registradas em `AppServiceProvider::boot()` via `AppAbilities::registerGates()`.
- **Middleware `api.ability`:** `App\Http\Middleware\EnsureApiAbility` aceita uma ou mais abilities separadas por `|` (semântica `OR`), ex.: `middleware('api.ability:juban:treasury.manage')` ou `middleware('api.ability:seteban:inscricoes.view|seteban:site.manage')`.
- **Policies de recurso:** controladores de recursos devem continuar chamando `Gate::authorize('update', $model)` / `can:` para aplicar regras de escopo/tenant (`church_id`, `user_id`, travas de fechamento trimestral, etc.).

### Contrato de erros de autorização sob `/api/*`

| HTTP | `code` | Origem | Significado |
| :---: | --- | --- | --- |
| `401` | — | `auth:sanctum` | Token ausente, inválido, expirado ou revogado |
| `403` | `account_inactive` | `EnsureApiUserIsActive` / `AuthController::login` | Conta desativada (`is_active = false`) |
| `403` | `forbidden` | `AccessDeniedHttpException` (`Gate::authorize`, `can:`, `api.ability`) | Usuário ativo sem permissão na Policy/Gate |
| `404` | — | Route model binding (`AppModule` / Eloquent) | Módulo ou recurso inexistente |

---

## 4. Testes de Cobertura

- `tests/Unit/Support/AppAbilitiesTest.php` — cálculo de abilities por papel e flags.
- `tests/Feature/Api/RbacApiEnforcementTest.php` — matriz completa 10 papéis × 6 módulos em `GET /api/modules` e `GET /api/modules/{module}`, flags SETEBAN, atualização imediata após mudança de papel, middleware `api.ability` e rejeição `403` em Policies reais com isolamento por tenant.
