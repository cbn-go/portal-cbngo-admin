targetScope = 'subscription'

@description('Budget display name.')
param budgetName string = 'budget-cbngo-annual'

@description('Annual cost ceiling in USD (Scenario 1 teto).')
param amount int = 2000

@description('Email addresses for budget alerts (ops primary + shared mailbox).')
param contactEmails array = [
  'fabiooliveira@cbngo.org.br'
  'CBN-GO@cbngobr.onmicrosoft.com'
]

@description('Budget period start (first day of month, UTC).')
param startDate string = '2026-12-01'

@description('Budget period end (exclusive upper bound for long-lived annual budget).')
param endDate string = '2031-12-01'

resource budget 'Microsoft.Consumption/budgets@2023-11-01' = {
  name: budgetName
  properties: {
    category: 'Cost'
    amount: amount
    timeGrain: 'Annually'
    timePeriod: {
      startDate: startDate
      endDate: endDate
    }
    notifications: {
      Actual_GreaterThan_50_Percent: {
        enabled: true
        operator: 'GreaterThan'
        threshold: 50
        thresholdType: 'Actual'
        contactEmails: contactEmails
      }
      Actual_GreaterThan_80_Percent: {
        enabled: true
        operator: 'GreaterThan'
        threshold: 80
        thresholdType: 'Actual'
        contactEmails: contactEmails
      }
      Actual_GreaterThan_100_Percent: {
        enabled: true
        operator: 'GreaterThan'
        threshold: 100
        thresholdType: 'Actual'
        contactEmails: contactEmails
      }
    }
  }
}

output budgetName string = budget.name
output budgetAmount int = amount
