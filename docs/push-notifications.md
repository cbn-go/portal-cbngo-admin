# Push notifications (#183)

Device tokens + envio assíncrono via **FCM HTTP v1** (iOS via APNs no console Firebase).  
**Não** usa Azure Notification Hubs Standard.

## API

Autenticado (`auth:sanctum` + `api.active`):

| Método | Rota | Body |
|--------|------|------|
| `POST` | `/api/push-devices` | `token`, `platform` (`ios`\|`android`), `device_key?` |
| `DELETE` | `/api/push-devices` | `token` **ou** `device_key` |

Upsert por `device_key` (ou `token_hash`); limpa `invalidated_at`.

## Fluxo

1. `POST /api/events/{id}/publish` → `EventAnnouncementPublished`
2. Listener enfileira `SendEventAnnouncementPushJob` se `PUSH_ENABLED=true`
3. Job resolve audiência (`matchesAudience`), envia por token válido, grava `push_delivery_logs`
4. Erros permanentes FCM → `invalidated_at`

## Config

| Var | Local | Staging/prd |
|-----|--------|-------------|
| `PUSH_ENABLED` | `false` | `true` quando FCM pronto |
| `PUSH_DRIVER` | `log` | `fcm` |
| `FCM_CREDENTIALS` | — | JSON service account (base64 ok) |
| `FCM_PROJECT_ID` | — | se não vier no JSON |
| `PUSH_DEEP_LINK_BASE` | `cbngo://eventos` | idem |

Worker: workflows `azure-stg-queue.yml` / `azure-prd-queue.yml` (cron 5 min).

Cliente (permissão OS, registro, inbox): issue **#184**.
