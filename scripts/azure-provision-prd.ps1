#Requires -Version 5.1
<#
.SYNOPSIS
  Provisiona a produção Azure (Cenário 1 / issue #172).

.DESCRIPTION
  Cria rg-cbngo-prd-wus2, deploy do main.bicep (envName=prd: App Service Linux B1,
  MySQL Flexible B1ms, Blob media) e aplica App Settings de produção.
  A senha do MySQL é gerada localmente — nunca commitada.
  Budget anual já existe (não reprovisiona).

.NOTES
  Requer: az login, Bicep CLI (az bicep install).
#>

$ErrorActionPreference = "Stop"

$RepoRoot = Split-Path -Parent $PSScriptRoot
$RgName = "rg-cbngo-prd-wus2"
$Location = "westus2"
$Template = Join-Path $RepoRoot "infra\azure\main.bicep"
$Params = Join-Path $RepoRoot "infra\azure\main.prd.bicepparam"
$PasswordFile = Join-Path $env:TEMP "cbngo-mysql-prd-password.txt"

function Assert-AzLogin {
    $account = az account show -o json 2>$null | ConvertFrom-Json
    if (-not $account) {
        throw "Não autenticado. Rode: az login"
    }
    Write-Host "Subscription: $($account.name) ($($account.id))"
}

function New-MysqlPassword {
    # Evitar # e $ (quebram my.cnf / shells no cutover)
    $chars = @(
        (48..57) + (65..90) + (97..122) + @(33, 37, 42, 43, 45, 61, 63, 64)
    ) | ForEach-Object { $_ }
    $pwd = -join (1..32 | ForEach-Object { [char]($chars | Get-Random) })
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
if (-not (Test-Path $Params)) {
    throw "Params não encontrados: $Params"
}

Write-Host "Criando resource group $RgName em $Location..."
az group create --name $RgName --location $Location --output none

$mysqlPassword = New-MysqlPassword
[System.IO.File]::WriteAllText($PasswordFile, $mysqlPassword)
$env:CBNGO_MYSQL_PRD_PASSWORD = $mysqlPassword
Write-Host "Senha MySQL gerada em $PasswordFile (não versionar; guardar no password manager)."

$deploymentName = "cbngo-prd-$(Get-Date -Format 'yyyyMMddHHmmss')"
Write-Host "Deploy main.bicep envName=prd (MySQL Flexible pode levar vários minutos)..."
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
$webApp = $outputs.webAppName.value
$hostname = $outputs.webAppDefaultHostname.value
$mysqlFqdn = $outputs.mysqlFullyQualifiedDomainName.value
$storage = $outputs.storageAccountName.value
$container = $outputs.mediaContainerName.value

Write-Host ""
Write-Host "=== Outputs ==="
Write-Host "Web App:      $webApp"
Write-Host "Hostname:     $hostname"
Write-Host "MySQL:        $mysqlFqdn"
Write-Host "Database:     $($outputs.mysqlDatabaseName.value)"
Write-Host "Storage:      $storage"
Write-Host "Container:    $container"
Write-Host ""

# APP_KEY Laravel (base64:...)
$bytes = New-Object byte[] 32
[System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$appKey = "base64:" + [Convert]::ToBase64String($bytes)

$key = (az storage account keys list -g $RgName -n $storage --query "[0].value" -o tsv).Trim()
$conn = (az storage account show-connection-string -g $RgName -n $storage --query connectionString -o tsv).Trim()
$endpoint = "https://$storage.blob.core.windows.net"
$mediaUrl = "https://media.cbngo.org.br"

Write-Host "Aplicando App Settings de produção..."
az webapp config appsettings set -g $RgName -n $webApp --settings `
  APP_ENV=production `
  APP_DEBUG=false `
  APP_URL=https://painel.cbngo.org.br `
  APP_KEY=$appKey `
  FILESYSTEM_DISK=local `
  MEDIA_DISK_DRIVER=s3 `
  MEDIA_URL=$mediaUrl `
  SETEBAN_DISK_DRIVER=s3 `
  SETEBAN_MEDIA_URL="$mediaUrl/seteban" `
  AWS_ACCESS_KEY_ID=$storage `
  AWS_SECRET_ACCESS_KEY=$key `
  AWS_DEFAULT_REGION=westus2 `
  AWS_BUCKET=$container `
  AWS_URL=$mediaUrl `
  AWS_ENDPOINT=$endpoint `
  AWS_USE_PATH_STYLE_ENDPOINT=true `
  AZURE_STORAGE_ACCOUNT_NAME=$storage `
  AZURE_STORAGE_CONTAINER=$container `
  AZURE_STORAGE_CONNECTION_STRING=$conn `
  MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt `
  SESSION_DRIVER=database `
  CACHE_STORE=database `
  QUEUE_CONNECTION=database `
  SCM_DO_BUILD_DURING_DEPLOYMENT=false `
  -o none

# Startup nginx → public/
$startup = "/home/site/wwwroot/deploy/azure/startup.sh"
az webapp config set -g $RgName -n $webApp --startup-file $startup -o none

Write-Host "Provisioning produção concluído."
Write-Host "Próximo: CDN media + custom domains (#172) e deploy Laravel."
Write-Host "APP_KEY e senha MySQL estão só em App Settings / $PasswordFile — guardar no password manager."
