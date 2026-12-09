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
- Relatório: `reports/qa-report.html` (gerado ao final da suíte; gitignored)

Specs por domínio:

| Arquivo | Cobertura |
|---|---|
| `01-portal-publico.spec.ts` | Abertura em 3 passos, anexo válido/inválido e acima de 5 MB, colega, código de 6 dígitos, link mágico, resposta genérica do acompanhar, pt-BR/en-US |
| `02-qr-mobile.spec.ts` | Viewport 390×844, `/abrir?e=`, duplicidade sem histórico, código inválido/revogado, etiqueta PDF |
| `03-painel-atendimento.spec.ts` | Filtros, indicadores, assumir, resposta pública e nota interna, transferência, mesclar e desfazer |
| `04-rma-financeiro.spec.ts` | Pré-visualização REV-01, emissão, transição de status, aprovação de crédito por `finance` |
| `05-rbac-seguranca-a11y.spec.ts` | Rotas sem login, `distributor` e `finance`, XSS/SQLi, notificações, axe-core |

Cada caso leva anotações `Módulo` e `Técnica de Teste` (Transição de Estado, Valor Limite, RBAC/Segurança, E2E, Acessibilidade). O reporter usa essas anotações nos gráficos. O axe cobre WCAG 2 A/AA; a regra `color-contrast` fica de fora porque as cores vêm dos tokens de marca e não são alteradas por esta suíte. O projeto `mobile-390` usa Chromium com viewport 390×844.

A massa `php scripts/seed_e2e.php` é idempotente e fictícia: organizações cliente direto e distribuidor, papéis combináveis (admin, agent, finance, distributor), equipamentos com código público, chamados `unverified`, `open`, `in_progress`, `closed` e a fila de RMA aguardando (`in_progress` + RMA `issued`, porque `waiting_rma` não é status de ticket), duplicados para mesclagem e RMAs em `draft`, `issued`, `in_transit`, `received`, `completed` e `cancelled`. Rode o seed de novo antes de repetir a suíte: código, link mágico e mesclagem são de uso único.

```bash
npm install
npx playwright install chromium
php scripts/seed_e2e.php
```

Servidor apontando para o banco de teste (outro terminal):

```bash
APP_ENV=testing DB_DATABASE=prime_support_test MAIL_DRIVER=log php -S 127.0.0.1:8765 -t public
```

No PowerShell:

```powershell
$env:APP_ENV='testing'; $env:DB_DATABASE='prime_support_test'; $env:MAIL_DRIVER='log'; php -S 127.0.0.1:8765 -t public
```

Suíte:

```bash
E2E_BASE_URL=http://127.0.0.1:8765 npx playwright test
```

Visual, com `slowMo` de 400 ms, vídeo e trace retidos em falha e screenshot automático:

```bash
E2E_BASE_URL=http://127.0.0.1:8765 npx playwright test --headed
```

```powershell
$env:E2E_BASE_URL='http://127.0.0.1:8765'; npx playwright test --headed
```

O HTML executivo fica em `reports/qa-report.html` (cards, rosca, barras por módulo e por técnica, tabela com filtro e links de screenshot/vídeo/trace).

Homologação: aponte `E2E_BASE_URL` para o ambiente de homologação em vez do servidor embutido. Semeeie só o banco de teste, nunca o de produção.

## Fixtures

Apenas dados fictícios (`@example.test`). Nunca e-mails pessoais nem dados reais de clientes.

## Checklist manual

Ver `docs/QA_CHECKLIST.md`.

## CI

GitHub Actions (`.github/workflows/tests.yml`) roda a suíte em todo PR e falha o job se qualquer teste falhar (bloqueia merge com branch protection exigindo o check).
