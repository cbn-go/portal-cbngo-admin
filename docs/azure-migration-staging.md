# Migração Hostinger → Azure staging (#171)

Popula e valida o staging Azure com dump MySQL e mídia da Hostinger. **Produção Hostinger permanece a fonte da verdade** e no ar. Cutover de DNS/TLS e reapontamento do portal público são [#172](https://github.com/cbn-go/portal-cbngo-admin/issues/172).

Dependências: [#169](https://github.com/cbn-go/portal-cbngo-admin/issues/169) (provisioning) + [#170](https://github.com/cbn-go/portal-cbngo-admin/issues/170) (deploy).

## Destino

| Item | Valor |
|---|---|
| Resource group | `rg-cbngo-stg-wus2` |
| MySQL | `mysql-cbngo-stg-wus2` / database `cbngo` |
| Blob | `stcbngostgwus2kdtdefk6al` / container `media` |
| App Service | `app-cbngo-admin-stg-wus2` |
| Staging URL | https://app-cbngo-admin-stg-wus2.azurewebsites.net |

## Origem (Hostinger)

| Item | Valor |
|---|---|
| SSH | `cbn-go` ([deploy-producao.md](deploy-producao.md)) |
| MySQL | `u579305537_cbngo` |
| Mídia | `MEDIA_ROOT=/home/u579305537/domains/media.cbngo.org.br/public_html` |
| Privados | `storage/app/private` (disco `local` / JUBAN) |

## Janela

- Operação **off-peak**; Hostinger em leitura normal — **sem freeze** obrigatório nesta issue (é cópia para staging).
- Registrar horário do dump (`STAMP` nos artefatos `db-*.sql.gz` / `counts-exact-*.txt`).
- Dump e connection strings ficam **fora do git** (`%TEMP%/cbngo-azure-migration` ou equivalente).

## Fluxo (checklist)

### 1. Banco

```bash
./scripts/azure-stg-db-export-hostinger.sh
# → DUMP=.../db-STAMP.sql.gz  COUNTS=.../counts-exact-STAMP.txt

./scripts/azure-stg-db-import.sh "$DUMP"
./scripts/azure-stg-db-verify.sh "$COUNTS"
```

Notas:

- Import abre firewall temporário no MySQL Flexible (padrão de `azure-stg-db-task.sh`).
- Credenciais via App Settings; senha com `#`/`$` vai em `my.cnf` **entre aspas**.
- Cliente MariaDB (jump Hostinger) usa `--ssl`; MySQL 8 usa `--ssl-mode=REQUIRED`.
- Após o import **não** rode `migrate:fresh --seed` (destrói o dump).

### 2. Mídia → Blob

```bash
./scripts/azure-stg-media-upload.sh
```

- Mede/empacota `MEDIA_ROOT`, sobe com `az storage blob upload-batch` preservando caminhos.
- Habilita leitura pública do container (`allow-blob-public-access` + ACL `blob`) para smoke de staging.
- Base pública: `https://stcbngostgwus2kdtdefk6al.blob.core.windows.net/media/...`

### 3. Wiring Laravel (só staging via env)

Disco `media` (e `seteban`) em [`config/filesystems.php`](../config/filesystems.php): driver `s3` quando `MEDIA_DISK_DRIVER=s3` (default `local` na Hostinger).

App Settings staging:

| Setting | Valor |
|---|---|
| `MEDIA_DISK_DRIVER` | `s3` |
| `MEDIA_URL` | `https://<account>.blob.core.windows.net/media` |
| `SETEBAN_DISK_DRIVER` | `s3` (opcional; herda `MEDIA_DISK_DRIVER`) |
| `AWS_ACCESS_KEY_ID` | nome da storage account |
| `AWS_SECRET_ACCESS_KEY` | key da storage account |
| `AWS_DEFAULT_REGION` | `westus2` |
| `AWS_BUCKET` | `media` |
| `AWS_ENDPOINT` | `https://<account>.blob.core.windows.net` |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `true` |
| `FILESYSTEM_DISK` | `local` (privados) |

Pacote: `league/flysystem-aws-s3-v3` (API S3-compatible do Azure Blob).

**Fallback** se o endpoint S3 falhar nos testes: adapter Flysystem Azure Blob nativo, ou SAS de leitura no container; documentar a troca no próximo PR sem alterar Hostinger.

Portal público (`cbngo.org.br`) **não** muda `MEDIA_URL` nesta issue.

### 4. Privados (App Service)

```bash
./scripts/azure-stg-private-sync.sh
```

Copia `storage/app/private` da Hostinger para `/home/site/wwwroot/storage/app/private` via Kudu. Se o volume for desprezível (só `livewire-tmp`), o script faz **skip**. Blob privado fica fora deste card.

### 5. Smoke

| Check | Comando / expectativa |
|---|---|
| Contagens | `azure-stg-db-verify.sh` → `VERIFY_OK` |
| Health | `curl -sI https://app-cbngo-admin-stg-wus2.azurewebsites.net/up` → 200 |
| Login | `GET /admin/login` → 200 |
| Login real | usuário do dump (sem reseed) |
| Mídia | URL Blob de igreja/banner → 200; tela Filament com imagem |
| Spot-check | igrejas, Ormiban, JUBAN, SETEBAN |

## Rollback

| Escopo | Ação |
|---|---|
| Staging DB | Reimportar dump anterior **ou** `migrate:fresh --seed` (como #170) |
| Staging Blob | `az storage blob delete-batch --source media --account-name ...` (ou apagar prefixo) |
| Staging App Settings | Remover `MEDIA_DISK_DRIVER` / `AWS_*` para voltar disco local |
| Produção Hostinger | **N/A** — produção não muda nesta issue |

Cutover real (DNS, portal `MEDIA_URL`, freeze de escrita): **#172**.

## Scripts

| Script | Função |
|---|---|
| [`azure-stg-db-export-hostinger.sh`](../scripts/azure-stg-db-export-hostinger.sh) | Dump + contagens via SSH |
| [`azure-stg-db-export-remote.sh`](../scripts/azure-stg-db-export-remote.sh) | Helper remoto (mysqldump) |
| [`azure-stg-db-import.sh`](../scripts/azure-stg-db-import.sh) | Wipe + import Azure |
| [`azure-stg-db-verify.sh`](../scripts/azure-stg-db-verify.sh) | Origem vs Azure |
| [`azure-stg-media-upload.sh`](../scripts/azure-stg-media-upload.sh) | Mídia → Blob |
| [`azure-stg-private-sync.sh`](../scripts/azure-stg-private-sync.sh) | Privados → App Service |

## Critérios de aceite (#171)

| Critério | Verify |
|---|---|
| Dump/restore + checklist tabelas | script verify origem ≈ Azure |
| Mídia no Blob + disco `media` staging | blobs + URL 200; `MEDIA_DISK_DRIVER=s3` |
| Contagens + smoke | tabelas + `/up` + login + 1 tela com mídia |
| Janela/rollback documentados | este arquivo |
