# Release — passo a passo

Checklist operacional para publicar uma versão do Prime Life Support Desk. Detalhes de layout no servidor: `docs/DEPLOY.md`.

## 1. Preparar a versão

1. Atualize o arquivo `VERSION` na raiz (SemVer: `MAJOR.MINOR.PATCH`).
2. Em `CHANGELOG.md`, mova os itens de `[Unreleased]` para uma seção `[X.Y.Z] — AAAA-MM-DD`.
3. Deixe `[Unreleased]` vazia (ou só com o próximo trabalho).
4. Regenere a documentação gerada e confirme que não há diff inesperado:

```bash
php scripts/docs.php
```

5. Se o schema mudou, atualize o snapshot de consulta (opcional, leitura):

```bash
php scripts/schema_snapshot.php
php scripts/docs.php
```

## 2. Testes

```bash
php scripts/run_tests.php
```

Em homologação, percorra `docs/QA_CHECKLIST.md`. Confirme modo de e-mail de homologação (`docs/EMAIL.md`).

## 3. Tag Git

Na branch de release (após merge revisado):

```bash
git tag -a vX.Y.Z -m "Release vX.Y.Z"
git push origin vX.Y.Z
```

Não faça `git push --force` em `main`/`master`.

## 4. Deploy

No servidor (comandos manuais — ver `docs/DEPLOY.md`):

```bash
export DEPLOY_ROOT=/var/www/prime-life-support
export GIT_SOURCE=/var/www/prime-life-support/repo
export PHP_FPM_SERVICE=php8.2-fpm
/var/www/prime-life-support/current/scripts/deploy.sh vX.Y.Z
```

O `deploy.sh` faz backup, extrai a tag, liga `shared/`, roda migrations, checa saúde e **só então** troca o symlink `current`.

## 5. Verificação pós-deploy

```bash
curl -fsS https://SEU_HOST/health
# Esperado: {"version":"X.Y.Z","db":"ok"}
```

Smoke manual mínimo:

- Login da equipe — rodapé mostra a versão de `VERSION`
- Abrir chamado de teste (e-mail de homologação)
- Acompanhar por link mágico
- Abrir um ticket no painel e conferir abas

Opcional: smoke automatizado da suíte (`php scripts/run_tests.php --e2e-only` em ambiente preparado).

## 6. Rollback

Se a verificação falhar **depois** da troca de `current`:

```bash
/var/www/prime-life-support/current/scripts/rollback.sh
# ou tag explícita:
/var/www/prime-life-support/current/scripts/rollback.sh vX.Y.Z-anterior
```

O rollback **não reverte o banco**. Se uma migration quebrou dados, use `scripts/restore.sh` com o backup gerado no deploy (confirmação explícita).

## Checklist compacto

- [ ] `VERSION` e `CHANGELOG.md` atualizados
- [ ] `php scripts/docs.php` (sem diff indesejado)
- [ ] `php scripts/run_tests.php` verde
- [ ] QA manual / homologação
- [ ] Tag `vX.Y.Z` criada e enviada
- [ ] `deploy.sh vX.Y.Z`
- [ ] `/health` ok + smoke
- [ ] Se falhar: `rollback.sh` (+ restore de banco só se necessário)
