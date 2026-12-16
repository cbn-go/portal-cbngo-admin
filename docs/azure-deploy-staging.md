# Deploy Azure staging (App Service)

Issue [#170](https://github.com/cbn-go/portal-cbngo-admin/issues/170) · Épico [#160](https://github.com/cbn-go/portal-cbngo-admin/issues/160).

Provisioning: [azure-provisioning.md](azure-provisioning.md).

## Alvo

| Item | Valor |
|---|---|
| Web App | `app-cbngo-admin-stg-wus2` |
| URL | https://app-cbngo-admin-stg-wus2.azurewebsites.net |
| Health | https://app-cbngo-admin-stg-wus2.azurewebsites.net/up |
| Admin login | https://app-cbngo-admin-stg-wus2.azurewebsites.net/admin/login |
| RG | `rg-cbngo-stg-wus2` (West US 2) |

Produção Hostinger **não** é alterada por este fluxo ([deploy-producao.md](deploy-producao.md)).

## Pipeline

Job `deploy-azure-stg` em [`.github/workflows/ci.yml`](../.github/workflows/ci.yml):

1. CI `quality` + `tests-mysql`
2. `azure/login` (`AZURE_CREDENTIALS`)
3. `composer install --no-dev` + `npm run build`
4. Zip (com `vendor/` e `public/build/`) → `azure/webapps-deploy` (`AZURE_WEBAPP_PUBLISH_PROFILE`)
5. Migrate/seed no **runner** via [`scripts/azure-stg-db-task.sh`](../scripts/azure-stg-db-task.sh) (abre firewall MySQL no IP do runner; Kudu não tem `php` neste stack)
6. `az webapp restart`
7. Smoke `GET /up` → 200

Disparo: push/`workflow_dispatch` em `main`.

### Scheduler (B1 sem Always On)

[`.github/workflows/azure-stg-scheduler.yml`](../.github/workflows/azure-stg-scheduler.yml) — cron horário → `php artisan schedule:run` no runner (mesma estratégia de firewall).

**Queue worker:** [`.github/workflows/azure-stg-queue.yml`](../.github/workflows/azure-stg-queue.yml) — cron a cada 5 min → `php artisan queue:work --stop-when-empty --max-time=240` (jobs `ShouldQueue`, ex.: push #183).

## Secrets GitHub

| Secret | Origem |
|---|---|
| `AZURE_WEBAPP_PUBLISH_PROFILE` | `az webapp deployment list-publishing-profiles ... --xml` |
| `AZURE_CREDENTIALS` | Service principal `cbngo-github-actions-stg` (Contributor no RG staging), JSON estilo sdk-auth |

```powershell
# Publish profile
az webapp deployment list-publishing-profiles `
  -g rg-cbngo-stg-wus2 -n app-cbngo-admin-stg-wus2 --xml |
  Out-File -Encoding utf8 $env:TEMP\cbngo-stg-publish-profile.xml
Get-Content -Raw $env:TEMP\cbngo-stg-publish-profile.xml |
  gh secret set AZURE_WEBAPP_PUBLISH_PROFILE --repo cbn-go/portal-cbngo-admin
```

## App Settings (staging)

Além de `DB_*` (#169):

| Setting | Valor |
|---|---|
| `APP_ENV` | `staging` |
| `APP_DEBUG` | `true` |
| `APP_URL` | `https://app-cbngo-admin-stg-wus2.azurewebsites.net` |
| `APP_KEY` | gerado (password manager + App Setting) |
| `FILESYSTEM_DISK` | `local` (PDFs/privados) |
| `MEDIA_DISK_DRIVER` | `s3` (Blob; ver [azure-migration-staging.md](azure-migration-staging.md)) |
| `MEDIA_URL` | `https://stcbngostgwus2kdtdefk6al.blob.core.windows.net/media` |
| `AWS_*` / `AWS_ENDPOINT` | credenciais + endpoint S3-compatible do Storage Account |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` |
| `PUSH_ENABLED` | `true` em staging quando FCM estiver pronto; senão `false` |
| `PUSH_DRIVER` | `log` (dev) ou `fcm` |
| `FCM_CREDENTIALS` | JSON da service account Firebase (preferir base64) ou path |
| `FCM_PROJECT_ID` | ID do projeto Firebase (se não vier no JSON) |
| `PUSH_DEEP_LINK_BASE` | `cbngo://eventos` |
| `SCM_DO_BUILD_DURING_DEPLOYMENT` | `false` |

Startup: `/home/site/wwwroot/deploy/azure/startup.sh` (nginx → `public/`).  
Trusted proxies: `bootstrap/app.php` → `trustProxies(at: '*')`.

Migração de dados/mídia Hostinger → staging: [azure-migration-staging.md](azure-migration-staging.md) (#171).  
Cutover produção: [azure-cutover-production.md](azure-cutover-production.md) (#172).

## Hostinger vs Azure

| | Hostinger | Azure staging |
|---|---|---|
| Sync | rsync + SSH | zip + publish profile |
| Docroot | `public_html/` | `public/` via nginx |
| Pós-deploy PHP | `post-deploy.sh` no servidor | Artisan no runner (`azure-stg-db-task.sh`) |
| Cron | hPanel | GitHub Actions hourly |

## Critérios de aceite (#170)

| Critério | Status |
|---|---|
| Deploy código staging (GitHub Actions) | Job `deploy-azure-stg` |
| App Settings DB / APP_KEY / filesystem | Configurados no Web App |
| migrate + caches/seed | Runner + restart; seeders idempotentes |
| Scheduler documentado/ativo | `azure-stg-scheduler.yml` |
| Queue worker | `azure-stg-queue.yml` (push #183) |
| `/up` 200 | Smoke no job + URL acima |
