# Testes — Prime Life Support Desk

Suíte automatizada do Prompt 14: PHPUnit (unidade + integração MySQL isolado) e Playwright (E2E + axe).

## Pré-requisitos

- PHP 8.2+
- MySQL 8 (Laragon ou serviço CI)
- Composer (`C:\laragon\bin\composer\composer.bat` ou `composer` no PATH)
- Node.js 20+ (para E2E)
- Arquivo `.env` com credenciais MySQL da **aplicação** (o suite cria `prime_support_test` sozinho)

## Um comando

```bash
php scripts/run_tests.php
```

Isso:

1. Instala dependências PHP se necessário (`composer install`)
2. Garante o banco `prime_support_test` e aplica migrations
3. Roda PHPUnit (Unit + Integration)
4. Semeia fixtures fictícias
5. Sobe `php -S` apontando para `public/`
6. Roda Playwright (desktop 1280px e mobile 390px), incluindo axe

Variantes:

```bash
php scripts/run_tests.php --php-only
php scripts/run_tests.php --e2e-only
composer test
```

## PHPUnit

- Config: `phpunit.xml`
- Bootstrap: `tests/bootstrap.php` (força `DB_DATABASE=prime_support_test`)
- Unitários: `tests/Unit/`
- Integração: `tests/Integration/` (MySQL isolado; `TRUNCATE` entre testes; `settings` preservado)

```bash
vendor/bin/phpunit
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
```

Cobertura mínima (mapeada nos testes):

| Área | Onde |
|---|---|
| Máquina de estados do ticket | `TicketStatusMachineTest`, `TicketStatusIntegrationTest` |
| Visibilidade / destinatários | `VisibilityTest`, `MessageVisibilityTest` |
| Upload (tipos/limites) | `UploadValidationTest` |
| CSRF | `CsrfTest` |
| Login + limite de tentativas | `LoginRateLimitTest` |
| Papéis combináveis | `RolesPermissionsTest` |
| Numeração RMA | `RmaNumberConcurrencyTest` |
| Migrations up/down | `MigrationsTest` |
| Notificações homologação | `NotificationHomologationUnitTest`, `NotificationsHomologationTest` |
| Datas / idiomas | `FormatDateLangTest` |
| Acesso sem conta | `AccessWithoutAccountTest` |
| QR / equipamentos | `EquipmentQrTest` |
| Mesclagem | `TicketMergeTest` |

## Playwright (E2E)

- Config: `playwright.config.ts`
- Specs: `tests/e2e/`
- Credenciais geradas: `storage/e2e-credentials.json` (gitignored; só `*.example.test`)

```bash
npm install
npx playwright install chromium
php scripts/seed_e2e.php
E2E_BASE_URL=http://127.0.0.1:8765 npx playwright test
```

Fluxos cobertos: home/abertura (3 passos + anexo + colega), acompanhar, login equipe, painel, assumir/responder/nota/status, mesclar, RMA preview, finance, idioma, layouts 390/1280, QR mobile, axe nas telas principais.

Homologação: aponte `E2E_BASE_URL` para o ambiente de homologação em vez do servidor embutido.

## Fixtures

Apenas dados fictícios (`@example.test`). Nunca e-mails pessoais nem dados reais de clientes.

## Checklist manual

Ver `docs/QA_CHECKLIST.md`.

## CI

GitHub Actions (`.github/workflows/tests.yml`) roda a suíte em todo PR e falha o job se qualquer teste falhar (bloqueia merge com branch protection exigindo o check).
