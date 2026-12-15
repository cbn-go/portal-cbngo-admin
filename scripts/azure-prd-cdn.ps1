#Requires -Version 5.1
<#
.SYNOPSIS
  Provisiona Azure Front Door Standard na frente do Blob media (produção / #172).

.DESCRIPTION
  Standard_Microsoft CDN classic não aceita novos perfis (BadRequest 2024+).
  Usa Front Door Standard (Cenário 1: Premium fora de escopo) para HTTPS em
  media.cbngo.org.br apontando ao container media do storage prd.

.NOTES
  Requer: az login; RG já provisionado (azure-provision-prd.ps1).
#>

$ErrorActionPreference = "Continue"

$RgName = "rg-cbngo-prd-wus2"
$ProfileName = "afd-cbngo-prd"
$EndpointName = "media-cbngo-prd"
$OriginGroup = "og-blob-media"
$OriginName = "blob-media"
$RouteName = "route-media"
$CustomDomain = "media.cbngo.org.br"
$CustomDomainResource = "media-cbngo-org-br"

$account = az account show -o json 2>$null | ConvertFrom-Json
if (-not $account) { throw "Não autenticado. Rode: az login" }

$storage = az storage account list -g $RgName --query "[0].name" -o tsv
if (-not $storage) { throw "Storage account não encontrado em $RgName" }

Write-Host "Storage=$storage"
$key = (az storage account keys list -g $RgName -n $storage --query "[0].value" -o tsv).Trim()

Write-Host "Habilitando public blob access..."
az storage account update -g $RgName -n $storage --allow-blob-public-access true -o none
$ok = $false
for ($i = 1; $i -le 8; $i++) {
    Start-Sleep -Seconds 5
    az storage container set-permission --account-name $storage --account-key $key --name media --public-access blob -o none 2>$null
    if ($LASTEXITCODE -eq 0) { $ok = $true; break }
    Write-Host "PublicAccess propagando (tentativa $i)..."
}
if (-not $ok) { throw "Não foi possível setar public-access blob" }

$originHost = "$storage.blob.core.windows.net"

Write-Host "Criando AFD profile $ProfileName (Standard_AzureFrontDoor)..."
az afd profile show -g $RgName -n $ProfileName -o none 2>$null
if ($LASTEXITCODE -ne 0) {
    az afd profile create -g $RgName -n $ProfileName --sku Standard_AzureFrontDoor -o none
    if ($LASTEXITCODE -ne 0) { throw "Falha ao criar AFD profile" }
}

Write-Host "Endpoint $EndpointName..."
az afd endpoint show -g $RgName --profile-name $ProfileName -n $EndpointName -o none 2>$null
if ($LASTEXITCODE -ne 0) {
    az afd endpoint create -g $RgName --profile-name $ProfileName -n $EndpointName --enabled-state Enabled -o none
}

Write-Host "Origin group + origin..."
az afd origin-group show -g $RgName --profile-name $ProfileName -n $OriginGroup -o none 2>$null
if ($LASTEXITCODE -ne 0) {
    az afd origin-group create -g $RgName --profile-name $ProfileName -n $OriginGroup `
        --probe-request-type GET --probe-protocol Http --probe-interval-in-seconds 120 `
        --sample-size 4 --successful-samples-required 3 `
        --additional-latency-in-milliseconds 50 -o none
}

az afd origin show -g $RgName --profile-name $ProfileName --origin-group-name $OriginGroup -n $OriginName -o none 2>$null
if ($LASTEXITCODE -ne 0) {
    az afd origin create -g $RgName --profile-name $ProfileName --origin-group-name $OriginGroup -n $OriginName `
        --host-name $originHost `
        --origin-host-header $originHost `
        --http-port 80 --https-port 443 `
        --priority 1 --weight 1000 `
        --enabled-state Enabled `
        --enforce-certificate-name-check false -o none
}

Write-Host "Route $RouteName (patterns /* → origin /media)..."
az afd route show -g $RgName --profile-name $ProfileName --endpoint-name $EndpointName -n $RouteName -o none 2>$null
if ($LASTEXITCODE -ne 0) {
    az afd route create -g $RgName --profile-name $ProfileName --endpoint-name $EndpointName -n $RouteName `
        --origin-group $OriginGroup `
        --supported-protocols Http Https `
        --https-redirect Enabled `
        --forwarding-protocol HttpsOnly `
        --link-to-default-domain Enabled `
        --patterns-to-match "/*" `
        --origin-path /media `
        -o none
}

$afdHost = az afd endpoint show -g $RgName --profile-name $ProfileName -n $EndpointName --query "hostName" -o tsv
Write-Host "AFD hostname: $afdHost"

Write-Host "Custom domain $CustomDomain (após CNAME media → $afdHost)..."
az afd custom-domain show -g $RgName --profile-name $ProfileName -n $CustomDomainResource -o none 2>$null
if ($LASTEXITCODE -ne 0) {
    Write-Host "Custom domain ainda nao criado. Apos MCP CNAME media -> ${afdHost}"
    Write-Host "  az afd custom-domain create -g $RgName --profile-name $ProfileName -n $CustomDomainResource --host-name $CustomDomain --certificate-type ManagedCertificate --minimum-tls-version TLS12"
    Write-Host "  az afd route update -g $RgName --profile-name $ProfileName --endpoint-name $EndpointName -n $RouteName --custom-domains $CustomDomainResource"
} else {
    Write-Host "Custom domain já existe."
}

Write-Host "CDN_OK profile=$ProfileName endpoint=$EndpointName host=$afdHost"
Write-Host "MEDIA_CDN_CNAME_TARGET=$afdHost"
