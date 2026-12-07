# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Endurecimento de segurança (seção 10): `App\Core\RateLimiter`, `App\Core\AuditLog`, `App\Core\SecurityHeaders`, recuperação de senha, troca obrigatória da senha padrão `Prime123`, migration `202612062100_security_hardening` (`rate_limits`, `audit_log`, `must_change_password`, migração de anexos legados).
- Documentação operacional de segurança em `docs/SEGURANCA.md` (código vs. infraestrutura).
- Teste automatizado `tests/test_security_hardening.php`.
- Migrations versionadas (`php scripts/migrate.php up|down|status`, opção `--pretend`) com tabela `schema_migrations`. A baseline é carimbada em bancos já existentes, sem recriar tabelas. `down` desfaz só o último lote; a baseline não é reversível e não apaga dados.
- Tabela `settings` (`key`, `value`, `updated_at`) e helper `App\Core\Settings::get/set` para configurações e feature flags.
- Snapshot somente leitura `database/schema.snapshot.sql`, gerado por `scripts/schema_snapshot.php`.

### Changed

- Sessão com cookie Secure só em HTTPS/`X-Forwarded-Proto` ou `SESSION_SECURE`; logout invalida a sessão (POST+CSRF); login com Argon2id/bcrypt+rehash, rate limit e erro genérico.
- Upload rejeita `.php` e extensão dupla; anexos só em `storage/private` e download autenticado.
- Menu público sem “Login”; “Acesso da equipe” no rodapé; headers CSP / X-Frame-Options / Referrer-Policy / nosniff.
- O banco passa a ser somente MySQL 8. Suporte a SQLite removido de configuração, conexão, scripts de backup/restore e documentação operacional.
- Colunas ENUM são alargadas para `VARCHAR(64)` na migration de expand, sem apagar colunas nem linhas. Os valores permitidos ficam em `App\Core\ValueSet` e são validados na gravação.
- `schema.sql` deixa de ser a fonte de verdade do schema.
- `APP_DEBUG` passa a default `false` no `.env.example`.

## [1.0.0-baseline] — 2026-12-06

Baseline de segurança operacional (versionamento, health check, backup/deploy/rollback) sem alteração de regras de negócio.

### Estado do sistema neste baseline

Aplicação monolítica PHP MVC (front controller `public/index.php`) + MySQL, bilíngue via `public/js/i18n.js` (pt-BR / en-US).

#### Áreas / capacidades existentes

- **Portal público:** home, abertura de chamado, comprovante, acompanhamento (protocolo+e-mail ou token de convite), mensagens e anexos do participante.
- **Autenticação da equipe:** login/logout, usuários internos (admin / agent / distributor no código atual).
- **Painel da equipe:** dashboard (filas, filtros, indicadores), detalhe do chamado (status, atribuição/assumir, respostas, notas, participantes, convites), histórico por equipamento, exportação CSV.
- **Organizações:** listagem/detalhe, contatos, vínculo de usuários.
- **Notificações:** fila/outbox, SMTP/log local, homologação, histórico e reenvio no painel.
- **RMA REV-01:** emissão, impressão, ciclo de vida, revisão/versão (ação opcional do ticket).
- **Arquivos:** download autorizado de anexos privados.

#### Telas / rotas principais

| Área | Rotas / telas |
|---|---|
| Público | `/`, `ticket/create`, `ticket/receipt`, `ticket/track` |
| Auth | `auth/login`, `auth/logout` |
| Admin | `admin`, `admin/ticket`, `admin/equipment`, `admin/export`, `admin/notifications`, `admin/users`, `admin/organizations` |
| RMA | `rma/create`, `rma/print` |
| Sistema | `file/download`, `health` (a partir deste baseline) |

#### Observação

A especificação alvo em `docs/ESPECIFICACAO.md` descreve a arquitetura modular futura (`app/Modules/...`). Este baseline documenta o **código em produção/local atual**, ainda no layout legado `src/` + `views/`.
