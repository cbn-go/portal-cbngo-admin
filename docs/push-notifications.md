# Push notifications (#183 / #185)

Device tokens + envio assíncrono via **FCM HTTP v1** (iOS via APNs no console Firebase).  
**Não** usa Azure Notification Hubs Standard.

## API

Autenticado (`auth:sanctum` + `api.active`):

| Método | Rota | Body |
|--------|------|------|
| `POST` | `/api/push-devices` | `token`, `platform` (`ios`\|`android`), `device_key?` |
| `DELETE` | `/api/push-devices` | `token` **ou** `device_key` |
| `POST` | `/api/events` | draft (audiência opcional) — roles `super_admin` / `convention_editor` |
| `POST` | `/api/events/{id}/publish` | publica o draft e dispara o job de push |

Upsert por `device_key` (ou `token_hash`); limpa `invalidated_at`.

## Fluxo

1. `POST /api/events/{id}/publish` → `EventAnnouncementPublished`
2. Listener enfileira `SendEventAnnouncementPushJob` se `PUSH_ENABLED=true`
3. Job resolve audiência (`matchesAudience`), envia por token válido, grava `push_delivery_logs`
4. Erros permanentes FCM (`UNREGISTERED`, `NOT_FOUND`, etc.) → `invalidated_at` (`markInvalidated`)

**Audiência vazia** (`audience_roles` / `audience_departments` vazios ou `null`): `matchesAudience` retorna `true` para todo usuário ativo (= todos).

## Config

| Var | Local | Staging/prd |
|-----|--------|-------------|
| `PUSH_ENABLED` | `false` | `true` quando FCM pronto |
| `PUSH_DRIVER` | `log` | `fcm` |
| `FCM_CREDENTIALS` | — | JSON service account (base64 ok) |
| `FCM_PROJECT_ID` | — | se não vier no JSON |
| `PUSH_DEEP_LINK_BASE` | `cbngo://eventos` | idem |

Worker: workflows `azure-stg-queue.yml` / `azure-prd-queue.yml` (cron ~5 min ou `workflow_dispatch`).

O script [`scripts/azure-stg-db-task.sh`](../scripts/azure-stg-db-task.sh) exporta `PUSH_*` e `FCM_*` a partir dos App Settings do Azure antes de `php artisan queue:work`. Sem isso o runner herda `.env.example` (`PUSH_ENABLED=false`) e o job sai sem enviar.

## E2E manual (staging) — #185

1. App mobile (dev-client) apontando para API staging; login como `super_admin` ou `convention_editor`.
2. Em **Notificações**: conceder permissão OS e **Registrar este aparelho no servidor** (Alert de sucesso).
3. Opcional: confirmar linha ativa em `device_push_tokens` para o usuário.
4. Publicar:
   - **UI no app:** Home / Inbox → **Novo comunicado** → Salvar e publicar (audiência vazia = todos); ou
   - **Script:** [`scripts/e2e-publish-push-stg.ps1`](../scripts/e2e-publish-push-stg.ps1).
5. Disparar o worker se necessário: Actions → *Azure staging queue worker* → Run workflow.
6. Esperar a bandeja Android/iOS (FCM) e o item no inbox do app.
7. Conferir `push_delivery_logs` com `status=sent` (e `provider=fcm`).

## Testes automatizados (API)

- `tests/Feature/Api/EventAnnouncementPushJobTest.php` — audiência no envio; `invalidateToken` → `invalidated_at`; filtro por preferências.
- `tests/Feature/Api/EventAnnouncementApiTest.php` — validação de audiência; lista/`[]` = geral.
- `tests/Feature/Api/DevicePushTokenApiTest.php` — registro reativa token invalidado.

Cliente (permissão OS, registro, inbox, compose no app): issues **#184** / **#185**.
