# Azure provisioning (Cenário 1)

Issues [#169](https://github.com/cbn-go/portal-cbngo-admin/issues/169) (stg) · [#172](https://github.com/cbn-go/portal-cbngo-admin/issues/172) (prd) · Épico [#160](https://github.com/cbn-go/portal-cbngo-admin/issues/160).

IaC: [`infra/azure/`](../infra/azure/) · Scripts: [`azure-provision-stg.ps1`](../scripts/azure-provision-stg.ps1), [`azure-provision-prd.ps1`](../scripts/azure-provision-prd.ps1).

## Premissas

- Staging: `rg-cbngo-stg-wus2`. Produção: `rg-cbngo-prd-wus2` (cutover #172).
- **West US 2** — a subscription retornou `ProvisionNotSupportedForRegion` para MySQL Flexible em East US; SKU Burstable B1ms disponível em `westus2` com preço US comparável.
- Linux + PHP 8.3 + MySQL 8.0 Flexible Burstable (sem Windows, Front Door Premium, Notification Hubs Standard, DB General Purpose).
- Secrets em **App Settings** (Key Vault fora deste card).

## Naming

| Recurso | Staging | Produção (#172) |
|---|---|---|
| Resource group | `rg-cbngo-stg-wus2` | `rg-cbngo-prd-wus2` |
| App Service Plan | `asp-cbngo-stg-wus2` | `asp-cbngo-prd-wus2` |
| Web App | `app-cbngo-admin-stg-wus2` | `app-cbngo-admin-prd-wus2` |
| Custom domain | — | `painel.cbngo.org.br` |
| MySQL Flexible | `mysql-cbngo-stg-wus2` | `mysql-cbngo-prd-wus2` |
| Database / user | `cbngo` / `cbngo_app` | idem |
| Storage | `stcbngostgwus2kdtdefk6al` | `stcbngoprdwus27zcglbfvtw` |
| Blob / Front Door | container `media` | `media` + `afd-cbngo-prd` → `media.cbngo.org.br` |
| Budget | `budget-cbngo-annual` (US$ 2.000 / ano) | (mesmo) |

## Custo esperado

Ordem de grandeza do estudo de viabilidade (Cenário 1): ~US$ 30–50/mês para App Service B1 + MySQL B1ms + Blob + egress leve. Staging ligado 24/7 gera cobrança contínua até desligar o plano/servidor.

## Secrets

1. No primeiro `.\scripts\azure-provision-stg.ps1`, a senha MySQL é gerada e gravada em `%TEMP%\cbngo-mysql-stg-password.txt` **e** em App Setting `DB_PASSWORD` do Web App.
2. Copie a senha para o password manager da CBN-GO e apague o arquivo local.
3. **Nunca** commitar senha, connection string ou `.parameters.json` com secrets.
4. Rotação: altere a senha no MySQL Flexible Server e atualize `DB_PASSWORD` em Configuration → Application settings do Web App.

App Settings relevantes (já provisionadas):

- `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `AZURE_STORAGE_ACCOUNT_NAME`, `AZURE_STORAGE_CONTAINER`, `AZURE_STORAGE_CONNECTION_STRING`
- `FILESYSTEM_DISK=azure`

## Como reprovisionar / atualizar

```powershell
az login
az account set --subscription "Azure subscription 1"
.\scripts\azure-provision-stg.ps1
```

Ver detalhes em [`infra/azure/README.md`](../infra/azure/README.md).

## Critérios de aceite (#169)

| Critério | Status |
|---|---|
| Resource group e naming documentados | OK (este doc + `infra/azure/README.md`) |
| App Service Linux PHP 8.3 | OK (`PHP\|8.3`, kind `app,linux`, plan B1) |
| MySQL Burstable B1ms + 32 GB + backup LRS 7 dias | OK (`Standard_B1ms`, retention 7, geo backup Disabled) |
| Blob container `media` | OK |
| Budget anual US$ 2.000 com alertas 50/80/100% | OK (`budget-cbngo-annual`) |
| Sem Windows / Front Door Premium / Hubs Standard / DB GP | OK |

## Próximos cards

| Issue | Escopo |
|---|---|
| #170 | Deploy do Laravel no App Service (staging) — ver [azure-deploy-staging.md](azure-deploy-staging.md) |
| #171 | Migração de dados/arquivos Hostinger → Azure — ver [azure-migration-staging.md](azure-migration-staging.md) |
| #172 | DNS, TLS e cutover de produção |
| #173 | Monitoramento, alertas e runbook — ver [azure-runbook.md](azure-runbook.md) · `.\scripts\azure-prd-monitoring.ps1` |

Produção: [azure-cutover-production.md](azure-cutover-production.md). Ops: [azure-runbook.md](azure-runbook.md).

> **Nota:** `FILESYSTEM_DISK` no staging permanece `local` (privados). Mídia pública usa `MEDIA_DISK_DRIVER=s3` + Blob (`AZURE_STORAGE_*` / `AWS_*`) conforme #171.
