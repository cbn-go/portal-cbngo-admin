# Azure IaC (Cenário 1)

Bicep para staging (#169) e produção (#172) do portal CBN-GO (épico [#160](https://github.com/cbn-go/portal-cbngo-admin/issues/160)).

## Recursos

| Recurso | Staging | Produção |
|---|---|---|
| Resource group | `rg-cbngo-stg-wus2` | `rg-cbngo-prd-wus2` |
| App Service Plan | `asp-cbngo-stg-wus2` (Linux B1) | `asp-cbngo-prd-wus2` |
| Web App | `app-cbngo-admin-stg-wus2` | `app-cbngo-admin-prd-wus2` |
| MySQL Flexible | `mysql-cbngo-stg-wus2` | `mysql-cbngo-prd-wus2` |
| Storage + container | `stcbngo…` + `media` | `stcbngo…` + `media` |
| Front Door (mídia) | — | `afd-cbngo-prd` |
| Budget (subscription) | `budget-cbngo-annual` (US$ 2.000 / ano) | (mesmo) |
| Log Analytics / Insights / alerts | — | `law-cbngo-prd-wus2` · `appi-cbngo-admin-prd-wus2` · `ag-cbngo-prd-ops` (#173) |

Região: **West US 2** (a subscription retornou `ProvisionNotSupportedForRegion` para MySQL Flexible em East US; preços US comparáveis).

## Pré-requisitos

```powershell
az login
az account set --subscription "Azure subscription 1"
az bicep install
```

Providers necessários: `Microsoft.Web`, `Microsoft.DBforMySQL`, `Microsoft.Storage`, `Microsoft.Consumption`, `Microsoft.Insights`, `Microsoft.OperationalInsights`.

## Deploy staging / produção

```powershell
.\scripts\azure-provision-stg.ps1
.\scripts\azure-provision-prd.ps1   # #172
.\scripts\azure-prd-cdn.ps1         # Front Door Standard → Blob media
.\scripts\azure-prd-monitoring.ps1  # #173 LA + Insights + availability + budget contacts
```

Params: `main.bicepparam` (stg) · `main.prd.bicepparam` (prd) · `monitoring.bicep` (prd). Cutover: [docs/azure-cutover-production.md](../../docs/azure-cutover-production.md). Runbook: [docs/azure-runbook.md](../../docs/azure-runbook.md).

Ou manualmente:

```powershell
$rg = "rg-cbngo-stg-wus2"
az group create --name $rg --location westus2

# Gere a senha fora do git; não imprima em logs compartilhados.
$pwd = -join ((48..57 + 65..90 + 97..122 + 33,35,36,37,38,42,43,45,61) | Get-Random -Count 24 | ForEach-Object { [char]$_ })

az deployment group create `
  --resource-group $rg `
  --template-file infra/azure/main.bicep `
  --parameters infra/azure/main.bicepparam `
  --parameters mysqlAdminPassword=$pwd
```

Budget (subscription):

```powershell
az deployment sub create `
  --location westus2 `
  --template-file infra/azure/budget.bicep
```

## Secrets

- A senha do MySQL **não** entra no git (`main.bicepparam` não a define).
- No deploy, a senha vai para App Setting `DB_PASSWORD` do Web App.
- Guarde a senha no gerenciador de senhas da CBN-GO após o primeiro provisionamento.
- Rotação: altere no MySQL Flexible e atualize `DB_PASSWORD` no App Service.

## Monitoramento (#173)

- Template: [`monitoring.bicep`](monitoring.bicep) — LAW 30d, App Insights sampling 20%, action group, diagnostics HTTP/console, availability `painel…/up`, alerta Http5xx.
- Budget contacts: [`budget.bicep`](budget.bicep) inclui `fabiooliveira@cbngo.org.br`.
- Ops: [azure-runbook.md](../../docs/azure-runbook.md).

Documentação: [azure-provisioning.md](../../docs/azure-provisioning.md) · [azure-cutover-production.md](../../docs/azure-cutover-production.md) · [azure-runbook.md](../../docs/azure-runbook.md).
