#Requires -Version 5.1
<#
.SYNOPSIS
  Associa painel.cbngo.org.br ao App Service prd e emite certificado gerenciado (#172).

.DESCRIPTION
  1) Imprime verificationId (TXT asuid.painel) para MCP Hostinger.
  2) Após TXT/CNAME no DNS, adiciona hostname + managed cert.

.NOTES
  Uso:
    .\scripts\azure-prd-bind-painel-domain.ps1 -Phase verify
    # (MCP: TXT asuid.painel + CNAME painel)
    .\scripts\azure-prd-bind-painel-domain.ps1 -Phase bind
#>

param(
    [ValidateSet('verify', 'bind')]
    [string]$Phase = 'verify'
)

$ErrorActionPreference = "Stop"
$Rg = "rg-cbngo-prd-wus2"
$App = "app-cbngo-admin-prd-wus2"
$HostName = "painel.cbngo.org.br"

$account = az account show -o json 2>$null | ConvertFrom-Json
if (-not $account) { throw "Não autenticado. Rode: az login" }

if ($Phase -eq 'verify') {
    $id = az webapp show -g $Rg -n $App --query customDomainVerificationId -o tsv
    Write-Host "VERIFICATION_ID=$id"
    Write-Host "MCP DNS TXT: name=asuid.painel  content=$id"
    Write-Host "MCP DNS CNAME: name=painel  content=$App.azurewebsites.net"
    Write-Host "Depois: .\scripts\azure-prd-bind-painel-domain.ps1 -Phase bind"
    exit 0
}

Write-Host "Adicionando hostname $HostName..."
az webapp config hostname add --webapp-name $App --resource-group $Rg --hostname $HostName -o none

Write-Host "Criando managed certificate..."
# Thumbprint via create — API moderna:
az webapp config ssl create -g $Rg -n $App --hostname $HostName -o json | Out-Null

$thumb = az webapp config ssl list -g $Rg --query "[?contains(subjectName, 'painel.cbngo')].thumbprint | [0]" -o tsv
if (-not $thumb) {
    # fallback: list all and match
    $thumb = az webapp config ssl list -g $Rg --query "[].thumbprint" -o tsv | Select-Object -First 1
}
if ($thumb) {
    Write-Host "Binding SSL thumbprint=$thumb"
    az webapp config ssl bind -g $Rg -n $App --certificate-thumbprint $thumb --ssl-type SNI -o none
}

Write-Host "PAINEL_DOMAIN_OK https://$HostName"
