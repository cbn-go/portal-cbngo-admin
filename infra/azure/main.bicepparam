using 'main.bicep'

param location = 'westus2'
param envName = 'stg'
param appServiceSkuName = 'B1'
param mysqlAdminLogin = 'cbngo_app'
param mysqlDatabaseName = 'cbngo'
param nameSuffix = ''
// Override at deploy: set env CBNGO_MYSQL_STG_PASSWORD or pass --parameters mysqlAdminPassword=...
param mysqlAdminPassword = readEnvironmentVariable('CBNGO_MYSQL_STG_PASSWORD')
