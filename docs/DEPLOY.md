# Deploy — Prime Support

Layout de releases com symlink `current`, dados persistentes em `shared/`, backup/restore e rollback sem downtime de troca de código.

Os comandos abaixo são para execução **manual** no servidor Linux. Não os rode a partir deste documento de forma automática.

## 1. Layout no servidor

```text
/var/www/prime-life-support/          # DEPLOY_ROOT
├── current -> releases/v1.0.0-baseline
├── releases/
│   ├── v1.0.0-baseline/
│   └── v1.0.1/
├── shared/
│   ├── .env                          # credenciais (nunca no git)
│   ├── uploads/                      # -> current/public/uploads
│   ├── private/                      # -> current/storage/private
│   ├── logs/                         # -> current/storage/logs
│   └── backups/                      # dumps .tar.gz
└── repo/                             # clone git usado pelo deploy.sh (git archive)
```

- **Nginx/Apache document root:** `/var/www/prime-life-support/current/public`
- **Código versionado:** apenas sob `releases/<tag>/`
- **Estado persistente:** apenas sob `shared/`
- Variável opcional: `export DEPLOY_ROOT=/var/www/prime-life-support`

Scripts: `current/scripts/{backup,restore,deploy,rollback}.sh` (também presentes em cada release).

## 2. Nginx (root em `current/public`)

Exemplo mínimo (ajuste `server_name` e certificados):

```nginx
server {
    listen 443 ssl http2;
    server_name support.exemplo.com;

    root /var/www/prime-life-support/current/public;
    index index.php;

    location = /health {
        try_files /health.php =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/health.php;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    location ~ ^/uploads/ {
        # Anexos legados; preferir storage privado via file/download
        try_files $uri =404;
    }
}
```

Health esperado:

```bash
curl -fsS https://support.exemplo.com/health
# {"version":"1.0.0-baseline","db":"ok"}
```

## 3. Migrar do layout atual (git pull) SEM downtime

Cenário de partida típico:

```text
/var/www/prime-life-support   # checkout git com .env, uploads e código misturados
```

Execute **nesta ordem**, em janela de manutenção leve (tráfego continua no mesmo path até o reload final do Nginx).

### 3.1 Preparar árvore ao lado (sem cortar o site)

```bash
sudo mkdir -p /var/www/prime-life-support-new/{releases,shared/{uploads,private,logs,backups},repo}
sudo chown -R www-data:www-data /var/www/prime-life-support-new

# Clone bare/mirror ou clone completo para o deploy usar git archive
sudo -u www-data git clone --mirror git@SEU_REMOTE:ORG/prime-support.git /var/www/prime-life-support-new/repo
# OU, se preferir clone working tree:
# sudo -u www-data git clone git@SEU_REMOTE:ORG/prime-support.git /var/www/prime-life-support-new/repo
```

### 3.2 Copiar estado persistente (sem apagar o site antigo)

```bash
# .env
sudo cp -a /var/www/prime-life-support/.env /var/www/prime-life-support-new/shared/.env

# Uploads legados e anexos privados
if [ -d /var/www/prime-life-support/public/uploads ]; then
  sudo rsync -a /var/www/prime-life-support/public/uploads/ /var/www/prime-life-support-new/shared/uploads/
fi
if [ -d /var/www/prime-life-support/storage/private ]; then
  sudo rsync -a /var/www/prime-life-support/storage/private/ /var/www/prime-life-support-new/shared/private/
fi
if [ -d /var/www/prime-life-support/storage/logs ]; then
  sudo rsync -a /var/www/prime-life-support/storage/logs/ /var/www/prime-life-support-new/shared/logs/
fi
```

### 3.3 Publicar a tag baseline como primeira release

```bash
export DEPLOY_ROOT=/var/www/prime-life-support-new
export GIT_SOURCE=/var/www/prime-life-support-new/repo
export PHP_FPM_SERVICE=php8.2-fpm   # ajuste

# Use o script da própria tag após extrair uma vez, ou copie scripts do repo atual:
cd /var/www/prime-life-support
sudo -E bash scripts/deploy.sh v1.0.0-baseline
# Se deploy.sh ainda não existir no servidor antigo, extraia a tag manualmente:

cd /var/www/prime-life-support-new
sudo -u www-data mkdir -p releases/v1.0.0-baseline
sudo -u www-data bash -lc 'cd repo && git fetch --tags && git archive v1.0.0-baseline | tar -x -C ../releases/v1.0.0-baseline'
sudo ln -sfn /var/www/prime-life-support-new/shared/.env /var/www/prime-life-support-new/releases/v1.0.0-baseline/.env
sudo ln -sfn /var/www/prime-life-support-new/shared/uploads /var/www/prime-life-support-new/releases/v1.0.0-baseline/public/uploads
sudo mkdir -p /var/www/prime-life-support-new/releases/v1.0.0-baseline/storage
sudo ln -sfn /var/www/prime-life-support-new/shared/private /var/www/prime-life-support-new/releases/v1.0.0-baseline/storage/private
sudo ln -sfn /var/www/prime-life-support-new/shared/logs /var/www/prime-life-support-new/releases/v1.0.0-baseline/storage/logs
sudo ln -sfn /var/www/prime-life-support-new/releases/v1.0.0-baseline /var/www/prime-life-support-new/current

# Health da nova árvore (CLI, ainda sem Nginx apontar)
sudo -u www-data php /var/www/prime-life-support-new/current/public/health.php
```

### 3.4 Trocar o document root no Nginx (único instante sensível)

1. Altere `root` para `/var/www/prime-life-support-new/current/public`.
2. Valide e recarregue:

```bash
sudo nginx -t && sudo systemctl reload nginx
sudo systemctl reload php8.2-fpm
curl -fsS https://support.exemplo.com/health
```

3. Com health `db=ok`, renomeie diretórios se quiser o path histórico:

```bash
sudo mv /var/www/prime-life-support /var/www/prime-life-support.legacy
sudo mv /var/www/prime-life-support-new /var/www/prime-life-support
# Atualize root no Nginx de novo para /var/www/prime-life-support/current/public
sudo nginx -t && sudo systemctl reload nginx
```

Enquanto o Nginx antigo apontava para o checkout legado, o site permanecia no ar. A troca de `root` + reload é atômica do ponto de vista do worker (novas requests já usam `current/public`).

## 4. Operação contínua

### Backup

```bash
export DEPLOY_ROOT=/var/www/prime-life-support
/var/www/prime-life-support/current/scripts/backup.sh
# Gera: shared/backups/prime-support_<versão>_<timestamp>.tar.gz
# Retém os últimos 14 dias (BACKUP_KEEP_DAYS).
```

### Restore (destrutivo — pede `YES`)

```bash
/var/www/prime-life-support/current/scripts/restore.sh \
  /var/www/prime-life-support/shared/backups/prime-support_1.0.0-baseline_YYYYMMDD-HHMMSS.tar.gz
```

### Deploy de nova tag

```bash
export DEPLOY_ROOT=/var/www/prime-life-support
export GIT_SOURCE=/var/www/prime-life-support/repo
export PHP_FPM_SERVICE=php8.2-fpm
/var/www/prime-life-support/current/scripts/deploy.sh v1.0.1
```

Comportamento de segurança:

- Faz backup antes.
- Extrai a tag em `releases/<tag>`.
- Liga `shared`.
- Roda migrate **somente se** existir `scripts/migrate.php` (ou `bin/migrate` / `scripts/migrate.sh`).
- Executa `/health` **na nova release** (PHP CLI por padrão).
- **Só então** troca o symlink `current`.
- Mantém as últimas 5 releases (`KEEP_RELEASES`).
- Tag inválida ou health falho → `current` intacto + mensagem de recuperação.

### Rollback (não mexe no banco)

```bash
# Release anterior (mais recente distinta de current)
/var/www/prime-life-support/current/scripts/rollback.sh

# Ou tag explícita ainda presente em releases/
/var/www/prime-life-support/current/scripts/rollback.sh v1.0.0-baseline
```

Passos internos: confirmação `YES` → `ln -sfn` + `mv -Tf` do symlink → `systemctl reload` php-fpm. Meta: troca em menos de 5 segundos.

Se o schema do banco avançou e a release antiga for incompatível, restore de backup de dados é necessário à parte — o rollback de código sozinho não reverte migrations.

## 5. Variáveis de ambiente úteis aos scripts

| Variável | Função |
|---|---|
| `DEPLOY_ROOT` | Raiz com `releases/`, `current`, `shared/` |
| `GIT_SOURCE` | Clone/mirror usado por `git archive` |
| `GIT_REMOTE` | Remote para `git fetch` (default `origin`) |
| `HEALTH_URL` | URL HTTP opcional no lugar do health via CLI |
| `PHP_FPM_SERVICE` | Unidade systemd (ex.: `php8.2-fpm`) |
| `BACKUP_KEEP_DAYS` | Retenção de backups (default 14) |
| `KEEP_RELEASES` | Retenção de pastas em `releases/` (default 5) |

Credenciais `DB_*` vêm exclusivamente do `.env` (shared).

## 6. Checklist rápido pós-deploy

```bash
curl -fsS https://SEU_HOST/health
# Login equipe → rodapé deve mostrar a versão do arquivo VERSION
# Abrir/acompanhar um chamado de teste
ls -la /var/www/prime-life-support/current
ls -1 /var/www/prime-life-support/shared/backups | tail
```
