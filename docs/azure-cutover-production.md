# Cutover de produção Hostinger → Azure (#172)

Aponta `painel.cbngo.org.br` e `media.cbngo.org.br` para a stack Azure **prd**. O portal público `cbngo.org.br` permanece na Hostinger com `MEDIA_URL=https://media.cbngo.org.br`.

Staging: [azure-migration-staging.md](azure-migration-staging.md) · Provisioning: [azure-provisioning.md](azure-provisioning.md).

## Destino (produção)

| Item | Valor |
|---|---|
| Resource group | `rg-cbngo-prd-wus2` |
| Web App | `app-cbngo-admin-prd-wus2` |
| Default hostname | `https://app-cbngo-admin-prd-wus2.azurewebsites.net` |
| Custom | `https://painel.cbngo.org.br` |
| MySQL | `mysql-cbngo-prd-wus2` / `cbngo` |
| Blob | storage prd / container `media` |
| Front Door | `afd-cbngo-prd` / endpoint `media-cbngo-prd` → `https://media.cbngo.org.br` (Standard_AzureFrontDoor; CDN classic Microsoft não aceita novos perfis) |
| Storage prd | `stcbngoprdwus27zcglbfvtw` / container `media` |

## Pré-requisitos

```powershell
az login
.\scripts\azure-provision-prd.ps1
.\scripts\azure-prd-cdn.ps1
```

GitHub secrets:

| Secret | Uso |
|---|---|
| `AZURE_CREDENTIALS` | SP com Contributor no RG **prd** (e stg) |
| `AZURE_WEBAPP_PUBLISH_PROFILE_PRD` | Publish profile do Web App prd |

Deploy: workflow [`deploy-azure-prd.yml`](../.github/workflows/deploy-azure-prd.yml) (`workflow_dispatch` ou tag `azure-prd-*`). Pós-deploy: **somente** `migrate --force` (sem seed / sem `migrate:fresh`).

Scheduler: [`azure-prd-scheduler.yml`](../.github/workflows/azure-prd-scheduler.yml).  
Queue worker (push #183): [`azure-prd-queue.yml`](../.github/workflows/azure-prd-queue.yml). App Settings `PUSH_*` / `FCM_*` iguais ao [staging](azure-deploy-staging.md) com `PUSH_DRIVER=fcm` quando as credenciais Firebase estiverem no prd.

## DNS (MCP Hostinger)

Pré-condição: nameservers de `cbngo.org.br` na Hostinger (`domains_getDomainDetailsV1`).

Ferramentas MCP `user-hostinger-dns`:

1. `DNS_getDNSRecordsV1` — snapshot; guardar valores atuais de `painel` e `media` (rollback).
2. Baixar TTL (ex.: 300) em `painel`/`media` com antecedência.
3. `DNS_validateDNSRecordsV1` → `DNS_updateDNSRecordsV1` **sem** `overwrite` da zona inteira — só names afetados.
4. Não alterar apex `@`, MX nem mail.

Registros típicos no flip:

| Name | Type | Content |
|---|---|---|
| `asuid.painel` | TXT | `customDomainVerificationId` do App Service |
| `painel` | CNAME | `app-cbngo-admin-prd-wus2.azurewebsites.net` |
| `media` | CNAME | `<endpoint>.azurefd.net` (saída de `azure-prd-cdn.ps1` / AFD) |
| (opcional) | TXT | validação AFD, se pedida |

Nota: hoje `painel` e `media` na zona Hostinger são **ALIAS** → `*.cdn.hstgr.net`. No flip, remover o ALIAS (`DNS_deleteDNSRecordsV1`) e criar **CNAME** para Azure.

Scripts auxiliares:

- [`scripts/azure-prd-bind-painel-domain.ps1`](../scripts/azure-prd-bind-painel-domain.ps1) `-Phase verify|bind`
- [`scripts/azure-prd-cdn.ps1`](../scripts/azure-prd-cdn.ps1) (custom domain HTTPS após CNAME)

## Janela de cutover

1. **Freeze Hostinger painel**: maintenance / pausar cron de escrita; registrar horário.
2. Dump + contagens: `./scripts/azure-stg-db-export-hostinger.sh`
3. Import + verify no MySQL **prd** (`AZURE_RESOURCE_GROUP=rg-cbngo-prd-wus2` etc.).
4. Upload mídia → Blob **prd** (`AZURE_STORAGE_ACCOUNT` do prd).
5. Sync `storage/app/private` se houver conteúdo.
6. Smoke pré-DNS: `https://app-cbngo-admin-prd-wus2.azurewebsites.net/up` + blob/CDN de teste.
7. Bind hostname/cert painel + custom domain CDN (após TXT/CNAME MCP).
8. **Flip DNS via MCP** (`painel` + `media`).
9. Smoke pós-DNS (checklist abaixo).
10. Portal Hostinger: `MEDIA_URL` já é `https://media.cbngo.org.br` — validar imagem; `optimize:clear` só se necessário.
11. Observação 48–72h; Hostinger painel/mídia read-only; depois desligar painel/cron na Hostinger (portal permanece).

## Rollback

| Fase | Ação |
|---|---|
| Pré-DNS | Não atualizar MCP; corrigir prd |
| Pós-DNS | MCP: restaurar CNAME `painel`/`media` (valores pré-flip) ou snapshot DNS |
| Dados | Reimport dump; re-upload Blob |
| Portal | Sem mudança de `MEDIA_URL` se `media` voltar à Hostinger |

## Checklist pós-cutover

- [ ] `DNS_getDNSRecordsV1` + `dig` → App Service / CDN
- [ ] `curl -I https://painel.cbngo.org.br/up` → 200 + cert válido
- [ ] `curl -I https://media.cbngo.org.br/<path>` → 200
- [ ] Login admin com usuário do dump
- [ ] Upload gera URL em `media.cbngo.org.br`
- [ ] Portal Hostinger exibe imagem
- [ ] Spot-check Filament (igrejas, JUBAN, SETEBAN)

## App Settings prd (resumo)

| Setting | Valor |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://painel.cbngo.org.br` |
| `MEDIA_DISK_DRIVER` | `s3` |
| `MEDIA_URL` | `https://media.cbngo.org.br` |
| `FILESYSTEM_DISK` | `local` |
| `AWS_*` / `AWS_ENDPOINT` | storage account prd |

## Relação com Hostinger deploy

Enquanto o cutover não estiver estável, o job `deploy` (Hostinger) em `ci.yml` ainda pode rodar em `main`. Após observação, desative o deploy Hostinger do painel e use só `deploy-azure-prd`.

## Pós-cutover — monitoramento (#173)

Após o painel estável em Azure: `.\scripts\azure-prd-monitoring.ps1` e runbook [azure-runbook.md](azure-runbook.md) (contatos, escala B1→B2, incidente `/up`, budget).
