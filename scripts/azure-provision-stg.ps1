#Requires -Version 5.1
<#
.SYNOPSIS
  Provisiona o staging Azure (Cenário 1 / issue #169).

.DESCRIPTION
  Cria rg-cbngo-stg-eus, faz deploy do main.bicep (App Service Linux B1,
  MySQL Flexible B1ms, Blob media) e do budget anual na subscription.
  A senha do MySQL é gerada localmente, aplicada no deploy e gravada em
  App Settings — nunca commitada.

.NOTES
  Requer: az login, Bicep CLI (az bicep install).
#>

$ErrorActionPreference = "Stop"

$RepoRoot = Split-Path -Parent $PSScriptRoot
$RgName = "rg-cbngo-stg-wus2"
$Location = "westus2"
$Template = Join-Path $RepoRoot "infra\azure\main.bicep"
$Params = Join-Path $RepoRoot "infra\azure\main.bicepparam"
$BudgetTemplate = Join-Path $RepoRoot "infra\azure\budget.bicep"
$PasswordFile = Join-Path $env:TEMP "cbngo-mysql-stg-password.txt"

function Assert-AzLogin {
    $account = az account show -o json 2>$null | ConvertFrom-Json
    if (-not $account) {
        throw "Não autenticado. Rode: az login"
    }
    Write-Host "Subscription: $($account.name) ($($account.id))"
}

function New-MysqlPassword {
    # Azure MySQL: 8–128 chars, categories complexity
    $chars = @(
        (48..57) + (65..90) + (97..122) + @(33, 35, 36, 37, 42, 43, 45, 61, 63, 64)
    ) | ForEach-Object { $_ }
    $pwd = -join (1..32 | ForEach-Object { [char]($chars | Get-Random) })
    # Ensure at least one of each required class
    if ($pwd -notmatch '[A-Z]') { $pwd = "A" + $pwd.Substring(1) }
    if ($pwd -notmatch '[a-z]') { $pwd = "a" + $pwd.Substring(1) }
    if ($pwd -notmatch '[0-9]') { $pwd = "1" + $pwd.Substring(1) }
    if ($pwd -notmatch '[^a-zA-Z0-9]') { $pwd = "@" + $pwd.Substring(1) }
    return $pwd
}

Assert-AzLogin

if (-not (Test-Path $Template)) {
    throw "Template não encontrado: $Template"
}

Write-Host "Criando resource group $RgName em $Location..."
az group create --name $RgName --location $Location --output none

$mysqlPassword = New-MysqlPassword
[System.IO.File]::WriteAllText($PasswordFile, $mysqlPassword)
$env:CBNGO_MYSQL_STG_PASSWORD = $mysqlPassword
Write-Host "Senha MySQL gerada em $PasswordFile (não versionar; guardar no password manager)."

$deploymentName = "cbngo-stg-$(Get-Date -Format 'yyyyMMddHHmmss')"
Write-Host "Deploy main.bicep (pode levar vários minutos por causa do MySQL Flexible)..."
az deployment group create `
    --resource-group $RgName `
    --name $deploymentName `
    --template-file $Template `
    --parameters $Params `
    --output none
if ($LASTEXITCODE -ne 0) {
    throw "Deploy main.bicep falhou (exit $LASTEXITCODE)."
}

$outputsJson = az deployment group show --resource-group $RgName --name $deploymentName --query properties.outputs -o json
$outputs = $outputsJson | ConvertFrom-Json
Write-Host ""
Write-Host "=== Outputs ==="
Write-Host "Web App:      $($outputs.webAppName.value)"
Write-Host "Hostname:     $($outputs.webAppDefaultHostname.value)"
Write-Host "MySQL:        $($outputs.mysqlFullyQualifiedDomainName.value)"
Write-Host "Database:     $($outputs.mysqlDatabaseName.value)"
Write-Host "Storage:      $($outputs.storageAccountName.value)"
Write-Host "Container:    $($outputs.mediaContainerName.value)"
Write-Host ""

Write-Host "Deploy budget anual (subscription)..."
az deployment sub create `
    --location $Location `
    --name "cbngo-budget-$(Get-Date -Format 'yyyyMMddHHmmss')" `
    --template-file $BudgetTemplate `
    --output none
if ($LASTEXITCODE -ne 0) {
    throw "Deploy budget.bicep falhou (exit $LASTEXITCODE)."
}

Write-Host "Provisioning staging concluído."
Write-Host "Próximo: issue #170 (deploy Laravel)."
