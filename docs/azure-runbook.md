# Runbook Azure — produção CBN-GO (#173)

Operação do painel em Azure (Cenário 1 / teto US$ 2.000/ano). Cutover: [azure-cutover-production.md](azure-cutover-production.md) · Provisioning: [azure-provisioning.md](azure-provisioning.md).

## Contatos

| Papel | Contato |
|---|---|
| Primário (incidente + escala SKU) | `fabiooliveira@cbngo.org.br` |
| Budget / mailbox compartilhada | `CBN-GO@cbngobr.onmicrosoft.com` |

Action group: `ag-cbngo-prd-ops` (e-mails acima). Budget anual: `budget-cbngo-annual` (50 / 80 / 100%).

## Inventário prd

| Recurso | Nome |
|---|---|
| Resource group | `rg-cbngo-prd-wus2` (West US 2) |
| App Service Plan | `asp-cbngo-prd-wus2` (Linux B1) |
| Web App | `app-cbngo-admin-prd-wus2` |
| URL painel | `https://painel.cbngo.org.br` · health `https://painel.cbngo.org.br/up` |
| MySQL Flexible | `mysql-cbngo-prd-wus2` / DB `cbngo` |
| Storage | `stcbngoprdwus27zcglbfvtw` / container `media` |
| Front Door | `afd-cbngo-prd` → `https://media.cbngo.org.br` |
| Log Analytics | `law-cbngo-prd-wus2` (retenção 30 dias) |
| Application Insights | `appi-cbngo-admin-prd-wus2` (sampling ~20%, workspace-based) |

Staging (`rg-cbngo-stg-wus2`) usa só HTTP logs curtos; stack Insights **não** é obrigatória fora de prd.

Observabilidade MVP: availability ping + App Service HTTP/console → LA. Sem SDK Laravel / extensão PHP App Insights (pode ser instável no Linux PHP); não ligar Analytics Logs sem filtro nem diagnostic “tudo ligado”.

MySQL / AFD métricas detalhadas ficam fora do MVP — use Portal Azure se precisar investigar latência de DB ou CDN.

## Escala B1 → B2 (custo)

Só o contato primário escala. Impacto: App Service B2 ≈ 2× B1; MySQL Burstable B2ms sobe proporcionalmente — confirme no Cost Management antes.

```powershell
# App Service Plan
az appservice plan update -g rg-cbngo-prd-wus2 -n asp-cbngo-prd-wus2 --sku B2

# MySQL Flexible (exemplo B2ms — confirme SKU disponível em westus2)
az mysql flexible-server update -g rg-cbngo-prd-wus2 -n mysql-cbngo-prd-wus2 --sku-name Standard_B2ms
```

Voltar a B1 / B1ms quando a pressão passar. Preferir escala temporária a deixar B2 permanente sob o teto anual.

## Incidente — disponibilidade

1. Abrir `https://painel.cbngo.org.br/up` (esperado HTTP 200).
2. Portal → Web App → Overview (estado / reinícios) e Availability no App Insights (`webtest-painel-cbngo-up`).
3. Restart: `az webapp restart -g rg-cbngo-prd-wus2 -n app-cbngo-admin-prd-wus2`
4. Logs: Log Analytics `law-cbngo-prd-wus2` (AppServiceHTTPLogs / AppServiceConsoleLogs) ou Log stream do Web App.
5. Se DNS/cutover suspeito: seguir rollback em [azure-cutover-production.md](azure-cutover-production.md).

Alerta: métrica de availability (2 locais falhando / 5 min) → action group ops. Alerta auxiliar: `Http5xx` no App Service.

## Deploy falhou

1. Re-run workflow `deploy-azure-prd` (Actions) ou tag `azure-prd-*`.
2. Migrate-only no slot/app: `php artisan migrate --force` (nunca `migrate:fresh` / seed em prd).
3. Smoke: `GET /up` e login painel.

## Custo / budget

Resposta aos e-mails 50% / 80% / 100% do `budget-cbngo-annual`:

- Cost Management + alerts → o que cresceu (App Service, MySQL, AFD, egress, Insights).
- Se staging ainda ligado 24/7: parar App Service Plan / MySQL stg ou deletar RG stg quando não precisar.
- Sampling Insights 20% + retenção LA 30d — não ampliar retenção nem categorias de diagnostic sem revisão de custo.

## Scheduler (jobs atrasados)

Não há alerta automático do GitHub Actions neste MVP. Se jobs Laravel atrasarem:

1. Actions → workflow `azure-prd-scheduler` — runs recentes / falhas.
2. Re-run manual do workflow se for falha transitória.
3. Confirmar `schedule:run` / cron no app se a falha for recorrente.

## Redeploy monitoring

```powershell
az login
.\scripts\azure-prd-monitoring.ps1
```

IaC: [`infra/azure/monitoring.bicep`](../infra/azure/monitoring.bicep) · budget: [`infra/azure/budget.bicep`](../infra/azure/budget.bicep).
