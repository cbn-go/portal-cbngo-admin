#Requires -Version 5.1
<#
.SYNOPSIS
  Deploy observabilidade mínima em produção (#173): LA, App Insights, action group,
  diagnostics HTTP/console, availability ping e patch de contactos do budget.

.DESCRIPTION
  - Deploy group: infra/azure/monitoring.bicep → rg-cbngo-prd-wus2
  - Merge App Settings APPLICATIONINSIGHTS_* no Web App (sem extensão PHP agent)
  - Redeploy subscription budget com fabiooliveira@cbngo.org.br nos contactEmails

.NOTES
  Requer: az login; Web App prd já provisionado (#172).
  Telemetria: availability + platform logs; SDK Laravel / PHP Insights extension fora do MVP.
#>

$ErrorActionPreference = "Stop"

$RgName = "rg-cbngo-prd-wus2"
$WebAppName = "app-cbngo-admin-prd-wus2"
$Location = "westus2"
$AvailabilityUrl = "https://painel.cbngo.org.br/up"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$MonitoringBicep = Join-Path $RepoRoot "infra\azure\monitoring.bicep"
$BudgetBicep = Join-Path $RepoRoot "infra\azure\budget.bicep"

$account = az account show -o json 2>$null | ConvertFrom-Json
if (-not $account) { throw "Não autenticado. Rode: az login" }

if (-not (Test-Path $MonitoringBicep)) { throw "Template não encontrado: $MonitoringBicep" }

Write-Host "Deploy monitoring → $RgName ..."
$dep = az deployment group create `
  --resource-group $RgName `
  --name "monitoring-$(Get-Date -Format 'yyyyMMddHHmmss')" `
  --template-file $MonitoringBicep `
  --parameters webAppName=$WebAppName availabilityUrl=$AvailabilityUrl location=$Location `
  -o json | ConvertFrom-Json

if ($LASTEXITCODE -ne 0) { throw "Falha no deployment group monitoring" }

$conn = $dep.properties.outputs.appInsightsConnectionString.value
$key = $dep.properties.outputs.appInsightsInstrumentationKey.value
if (-not $conn) { throw "Output appInsightsConnectionString vazio" }

Write-Host "Atualizando App Settings Insights (merge; sem agent PHP)..."
az webapp config appsettings set `
  --resource-group $RgName `
  --name $WebAppName `
  --settings `
    "APPLICATIONINSIGHTS_CONNECTION_STRING=$conn" `
    "APPINSIGHTS_INSTRUMENTATIONKEY=$key" `
  -o none
if ($LASTEXITCODE -ne 0) { throw "Falha ao setar App Settings Insights" }

Write-Host "Patch budget contactEmails (idempotente)..."
# PowerShell strips quotes from JSON arrays; pass as a single --parameters string.
$budgetParams = "contactEmails=['fabiooliveira@cbngo.org.br','CBN-GO@cbngobr.onmicrosoft.com']"
az deployment sub create `
  --location $Location `
  --name "budget-contacts-$(Get-Date -Format 'yyyyMMddHHmmss')" `
  --template-file $BudgetBicep `
  --parameters $budgetParams `
  -o none
if ($LASTEXITCODE -ne 0) { throw "Falha no deployment subscription budget" }

Write-Host ""
Write-Host "OK — monitoring + budget contacts."
Write-Host "  Availability: $AvailabilityUrl"
Write-Host "  Action group: ag-cbngo-prd-ops"
Write-Host "  LAW: law-cbngo-prd-wus2 (30d) · App Insights sampling 20%"
Write-Host "  Budget emails: fabiooliveira@cbngo.org.br + CBN-GO@cbngobr.onmicrosoft.com"
