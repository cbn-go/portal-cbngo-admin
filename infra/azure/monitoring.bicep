@description('Azure region (same as prd App Service).')
param location string = resourceGroup().location

@description('Production Web App name.')
param webAppName string = 'app-cbngo-admin-prd-wus2'

@description('Public URL for availability ping.')
param availabilityUrl string = 'https://painel.cbngo.org.br/up'

@description('Emails for operational alerts.')
param alertEmails array = [
  'fabiooliveira@cbngo.org.br'
  'CBN-GO@cbngobr.onmicrosoft.com'
]

@description('Log Analytics retention in days (cost control).')
param logRetentionDays int = 30

@description('Application Insights sampling percentage.')
param samplingPercentage int = 20

var lawName = 'law-cbngo-prd-wus2'
var appiName = 'appi-cbngo-admin-prd-wus2'
var actionGroupName = 'ag-cbngo-prd-ops'
var webTestName = 'webtest-painel-cbngo-up'
var diagName = 'diag-webapp-to-law'
var alertAvailName = 'alert-painel-availability'
var alert5xxName = 'alert-webapp-http5xx'

resource webApp 'Microsoft.Web/sites@2023-12-01' existing = {
  name: webAppName
}

resource law 'Microsoft.OperationalInsights/workspaces@2022-10-01' = {
  name: lawName
  location: location
  properties: {
    sku: {
      name: 'PerGB2018'
    }
    retentionInDays: logRetentionDays
    features: {
      enableLogAccessUsingOnlyResourcePermissions: true
    }
    publicNetworkAccessForIngestion: 'Enabled'
    publicNetworkAccessForQuery: 'Enabled'
  }
}

resource appi 'Microsoft.Insights/components@2020-02-02' = {
  name: appiName
  location: location
  kind: 'web'
  properties: {
    Application_Type: 'web'
    WorkspaceResourceId: law.id
    IngestionMode: 'LogAnalytics'
    publicNetworkAccessForIngestion: 'Enabled'
    publicNetworkAccessForQuery: 'Enabled'
    RetentionInDays: logRetentionDays
    SamplingPercentage: samplingPercentage
    DisableIpMasking: false
  }
}

resource actionGroup 'Microsoft.Insights/actionGroups@2023-01-01' = {
  name: actionGroupName
  location: 'Global'
  properties: {
    groupShortName: 'cbngo-ops'
    enabled: true
    emailReceivers: [for (email, i) in alertEmails: {
      name: 'email${i}'
      emailAddress: email
      useCommonAlertSchema: true
    }]
  }
}

// Standard URL ping hosted by App Insights (no Laravel SDK / PHP extension required).
resource webTest 'Microsoft.Insights/webtests@2022-06-15' = {
  name: webTestName
  location: location
  tags: {
    'hidden-link:${appi.id}': 'Resource'
  }
  kind: 'standard'
  properties: {
    SyntheticMonitorId: webTestName
    Name: 'painel-cbngo-up'
    Enabled: true
    Frequency: 300
    Timeout: 30
    Kind: 'standard'
    RetryEnabled: true
    Locations: [
      {
        Id: 'us-ca-sjc-azr'
      }
      {
        Id: 'us-tx-sn1-azr'
      }
      {
        Id: 'us-il-ch1-azr'
      }
    ]
    Request: {
      RequestUrl: availabilityUrl
      HttpVerb: 'GET'
      ParseDependentRequests: false
      FollowRedirects: true
    }
    ValidationRules: {
      ExpectedHttpStatusCode: 200
      SSLCheck: true
      SSLCertRemainingLifetimeCheck: 7
    }
  }
}

resource diag 'Microsoft.Insights/diagnosticSettings@2021-05-01-preview' = {
  name: diagName
  scope: webApp
  properties: {
    workspaceId: law.id
    logs: [
      {
        category: 'AppServiceHTTPLogs'
        enabled: true
      }
      {
        category: 'AppServiceConsoleLogs'
        enabled: true
      }
    ]
    metrics: [
      {
        category: 'AllMetrics'
        enabled: false
      }
    ]
  }
}

resource alertAvailability 'Microsoft.Insights/metricAlerts@2018-03-01' = {
  name: alertAvailName
  location: 'global'
  properties: {
    description: 'Painel CBN-GO availability ping failed (https://painel.cbngo.org.br/up).'
    severity: 1
    enabled: true
    scopes: [
      webTest.id
      appi.id
    ]
    evaluationFrequency: 'PT1M'
    windowSize: 'PT5M'
    criteria: {
      'odata.type': 'Microsoft.Azure.Monitor.WebtestLocationAvailabilityCriteria'
      webTestId: webTest.id
      componentId: appi.id
      failedLocationCount: 2
    }
    actions: [
      {
        actionGroupId: actionGroup.id
      }
    ]
  }
}

resource alertHttp5xx 'Microsoft.Insights/metricAlerts@2018-03-01' = {
  name: alert5xxName
  location: 'global'
  properties: {
    description: 'App Service prd Http5xx elevated.'
    severity: 2
    enabled: true
    scopes: [
      webApp.id
    ]
    evaluationFrequency: 'PT5M'
    windowSize: 'PT15M'
    criteria: {
      'odata.type': 'Microsoft.Azure.Monitor.SingleResourceMultipleMetricCriteria'
      allOf: [
        {
          name: 'Http5xx'
          metricName: 'Http5xx'
          metricNamespace: 'Microsoft.Web/sites'
          operator: 'GreaterThan'
          threshold: 10
          timeAggregation: 'Total'
          criterionType: 'StaticThresholdCriterion'
        }
      ]
    }
    actions: [
      {
        actionGroupId: actionGroup.id
      }
    ]
  }
}

output logAnalyticsWorkspaceId string = law.id
output appInsightsResourceId string = appi.id
output appInsightsConnectionString string = appi.properties.ConnectionString
output appInsightsInstrumentationKey string = appi.properties.InstrumentationKey
output actionGroupId string = actionGroup.id
output webTestId string = webTest.id
