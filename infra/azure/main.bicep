@description('Azure region for all staging resources. westus2: MySQL Flexible available for this subscription (eastus returned ProvisionNotSupportedForRegion).')
param location string = 'westus2'

@description('Environment short code (stg | prd).')
@allowed(['stg', 'prd'])
param envName string = 'stg'

@description('App Service Plan SKU name (Basic B1 for Scenario 1).')
param appServiceSkuName string = 'B1'

@description('MySQL Flexible Server administrator login.')
param mysqlAdminLogin string

@description('MySQL Flexible Server administrator password.')
@secure()
param mysqlAdminPassword string

@description('Application database name.')
param mysqlDatabaseName string = 'cbngo'

@description('Optional compact suffix when a global name (MySQL/storage) is taken.')
param nameSuffix string = ''

var suffix = empty(nameSuffix) ? '' : '-${nameSuffix}'
var suffixCompact = empty(nameSuffix) ? '' : nameSuffix

var regionShort = location == 'westus2' ? 'wus2' : (location == 'eastus' ? 'eus' : take(replace(location, ' ', ''), 4))
var appServicePlanName = 'asp-cbngo-${envName}-${regionShort}${suffix}'
var webAppName = 'app-cbngo-admin-${envName}-${regionShort}${suffix}'
var mysqlServerName = 'mysql-cbngo-${envName}-${regionShort}${suffix}'
// Storage account: 3-24 lowercase alphanumeric only
var storageAccountName = take('stcbngo${envName}${regionShort}${suffixCompact}${uniqueString(resourceGroup().id)}', 24)

resource appServicePlan 'Microsoft.Web/serverfarms@2023-12-01' = {
  name: appServicePlanName
  location: location
  sku: {
    name: appServiceSkuName
    tier: 'Basic'
    capacity: 1
  }
  kind: 'linux'
  properties: {
    reserved: true
  }
}

resource webApp 'Microsoft.Web/sites@2023-12-01' = {
  name: webAppName
  location: location
  kind: 'app,linux'
  properties: {
    serverFarmId: appServicePlan.id
    httpsOnly: true
    reserved: true
    siteConfig: {
      linuxFxVersion: 'PHP|8.3'
      alwaysOn: false
      ftpsState: 'Disabled'
      minTlsVersion: '1.2'
    }
  }
}

resource mysqlServer 'Microsoft.DBforMySQL/flexibleServers@2023-12-30' = {
  name: mysqlServerName
  location: location
  sku: {
    name: 'Standard_B1ms'
    tier: 'Burstable'
  }
  properties: {
    version: '8.0.21'
    administratorLogin: mysqlAdminLogin
    administratorLoginPassword: mysqlAdminPassword
    storage: {
      storageSizeGB: 32
      iops: 360
      autoGrow: 'Enabled'
    }
    backup: {
      backupRetentionDays: 7
      geoRedundantBackup: 'Disabled'
    }
    highAvailability: {
      mode: 'Disabled'
    }
  }
}

resource mysqlFirewallAzure 'Microsoft.DBforMySQL/flexibleServers/firewallRules@2023-12-30' = {
  parent: mysqlServer
  name: 'AllowAllAzureServicesAndResourcesWithinAzureIps'
  properties: {
    startIpAddress: '0.0.0.0'
    endIpAddress: '0.0.0.0'
  }
}

resource mysqlDatabase 'Microsoft.DBforMySQL/flexibleServers/databases@2023-12-30' = {
  parent: mysqlServer
  name: mysqlDatabaseName
  properties: {
    charset: 'utf8mb4'
    collation: 'utf8mb4_unicode_ci'
  }
}

resource storageAccount 'Microsoft.Storage/storageAccounts@2023-05-01' = {
  name: storageAccountName
  location: location
  sku: {
    name: 'Standard_LRS'
  }
  kind: 'StorageV2'
  properties: {
    allowBlobPublicAccess: false
    minimumTlsVersion: 'TLS1_2'
    supportsHttpsTrafficOnly: true
    accessTier: 'Hot'
  }
}

resource blobService 'Microsoft.Storage/storageAccounts/blobServices@2023-05-01' = {
  parent: storageAccount
  name: 'default'
}

resource mediaContainer 'Microsoft.Storage/storageAccounts/blobServices/containers@2023-05-01' = {
  parent: blobService
  name: 'media'
  properties: {
    publicAccess: 'None'
  }
}

resource webAppSettings 'Microsoft.Web/sites/config@2023-12-01' = {
  parent: webApp
  name: 'appsettings'
  properties: {
    DB_CONNECTION: 'mysql'
    DB_PORT: '3306'
    DB_DATABASE: mysqlDatabaseName
    DB_USERNAME: mysqlAdminLogin
    DB_PASSWORD: mysqlAdminPassword
    DB_HOST: mysqlServer.properties.fullyQualifiedDomainName
    WEBSITE_HTTPLOGGING_RETENTION_DAYS: '3'
    FILESYSTEM_DISK: 'azure'
    AZURE_STORAGE_CONTAINER: 'media'
    AZURE_STORAGE_ACCOUNT_NAME: storageAccount.name
    AZURE_STORAGE_CONNECTION_STRING: 'DefaultEndpointsProtocol=https;AccountName=${storageAccount.name};AccountKey=${storageAccount.listKeys().keys[0].value};EndpointSuffix=${az.environment().suffixes.storage}'
  }
  dependsOn: [
    mediaContainer
    mysqlDatabase
    mysqlFirewallAzure
  ]
}

output resourceGroupName string = resourceGroup().name
output location string = location
output appServicePlanName string = appServicePlan.name
output webAppName string = webApp.name
output webAppDefaultHostname string = webApp.properties.defaultHostName
output mysqlServerName string = mysqlServer.name
output mysqlFullyQualifiedDomainName string = mysqlServer.properties.fullyQualifiedDomainName
output mysqlDatabaseName string = mysqlDatabaseName
output storageAccountName string = storageAccount.name
output mediaContainerName string = mediaContainer.name
