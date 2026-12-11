# Azure IaC (Cenário 1)

Bicep para o staging do portal CBN-GO (issue [#169](https://github.com/cbn-go/portal-cbngo-admin/issues/169), épico [#160](https://github.com/cbn-go/portal-cbngo-admin/issues/160)).

## Recursos

| Recurso | Nome padrão |
|---|---|
| Resource group | `rg-cbngo-stg-wus2` |
| App Service Plan | `asp-cbngo-stg-wus2` (Linux B1) |
| Web App | `app-cbngo-admin-stg-wus2` (PHP 8.3) |
| MySQL Flexible | `mysql-cbngo-stg-wus2` (Burstable B1ms, 32 GB, backup LRS 7 dias) |
| Storage + container | `stcbngo…` + `media` |
| Budget (subscription) | `budget-cbngo-annual` (US$ 2.000 / ano) |

Região: **West US 2** (a subscription retornou `ProvisionNotSupportedForRegion` para MySQL Flexible em East US; preços US comparáveis).

## Pré-requisitos

```powershell
az login
az account set --subscription "Azure subscription 1"
az bicep install
```

Providers necessários: `Microsoft.Web`, `Microsoft.DBforMySQL`, `Microsoft.Storage`, `Microsoft.Consumption`.

## Deploy staging

Na raiz do repositório (PowerShell):

```powershell
.\scripts\azure-provision-stg.ps1
```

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

## Fora deste pacote

Deploy do Laravel (#170), migração Hostinger (#171), DNS (#172), Insights/runbook (#173).

Documentação operacional: [docs/azure-provisioning.md](../../docs/azure-provisioning.md).
