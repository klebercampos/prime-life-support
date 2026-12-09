# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Suíte E2E Playwright ampliada: massa idempotente em `scripts/seed_e2e.php` (organizações, papéis combináveis, QR, chamados, duplicados e RMAs fictícios), specs `tests/e2e/01`–`05`, execução `--headed` com `slowMo` 400 ms, screenshot em falha, vídeo e trace, e relatório `reports/qa-report.html` (cards, rosca e barras). Sem mudança de regra de negócio.

- Documentação gerada e mantida (Prompt 15): `scripts/docs.php` regenera `docs/ARQUITETURA.md` (manifestos) e `docs/MODELO_DE_DADOS.md` (schema/migrations); `docs/RELEASE.md` (checklist com `docs.php`, testes, tag, deploy, `/health`, rollback); `docs/ACESSO_SEM_CONTA.md` (fluxos para a equipe); `docs/MODULOS.md` atualizado como guia para módulo novo; `docs/ESPECIFICACAO.md` alinhada (§7.2, §15) com seção 17 de divergências; placeholders no lugar de senhas/IP/e-mails pessoais em docs de histórico.

- Suíte de testes e QA (Prompt 14): PHPUnit (unitário + integração em MySQL `prime_support_test` com migrations), Playwright E2E (1280px / 390px) com axe, `docs/TESTES.md`, checklist manual `docs/QA_CHECKLIST.md`, fixtures fictícias (`@example.test`), runner `php scripts/run_tests.php` e pipeline GitHub Actions (`.github/workflows/tests.yml`) que falha o PR se a suíte falhar. Sem migration de schema.
- Cobertura mínima: máquina de estados, visibilidade, upload, CSRF, login/rate limit, papéis combináveis, RMA concorrente, migrations, homologação de e-mail, datas/idiomas, acesso sem conta, QR/equipamentos, mesclagem e fluxos E2E principais.

- Módulos Organizations e Users (Prompt 13): cadastro de organizações com tela própria de criação/edição, busca/filtros/paginação, desativação bloqueada com chamados abertos, contatos (e-mail principal obrigatório para distribuidor), tipos na mesma ordem (`prime`, `distributor`, `end_customer`) e Ativo como Sim/Não. Impossível criar segunda organização `prime`.
- Papéis combináveis via tabela `user_roles` (migration expand a partir de `users.role`): admin/agent/finance, tela rápida para atribuir/remover `finance` com `audit_log`, ativar/desativar, redefinir senha por e-mail, forçar troca de senha, último acesso; impede remover o último admin. Cabeçalho da equipe fixo com `Voltar` visível e `scroll-padding-top`.
- Migration `app/Modules/Users/migrations/202612082100_user_roles_expand`.
- Teste `tests/test_organizations_users.php`.

- Módulo Notifications (Prompt 12): homologação com **1 envio por destinatário real** (sem fanout), lista de teste em `settings` (fallback `app_settings`) mascarada na UI, status `skipped` para destinatário sem e-mail, e-mails de acesso prioritários (envio imediato, rate limit, sem token/código no histórico), RMA por evento, filtros/paginação/reenvio em lote, templates por idioma em `app/Modules/Notifications/templates/`.
- Transporte `MAIL_DRIVER=smtp` (SMTP autenticado + TLS) com `brevo` preservado como padrão compatível; guia `docs/EMAIL.md` (SPF/DKIM/DMARC, cron/systemd, teste de entrega).
- Migration `app/Modules/Notifications/migrations/202612082000_notifications_settings` (copia chaves de notificação para `settings`).
- Testes `tests/test_notifications_etapa5.php` (atualizado) e `tests/test_notifications_prompt12.php`.

- Detalhe do chamado em abas (conversa, detalhes, anexos, atividade, RMA e participantes), com resposta e nota interna em formulários separados. A nota interna não gera e-mail. Mesclar chamados duplicados move mensagens, anexos e participantes sem apagar nada; o admin pode desfazer. Migration `202612070400_merge_origin` (`origin_ticket_id` e índice em `merged_into_ticket_id`).
- Teste `tests/test_ticket_detail.php`.

- Painel da equipe com indicadores clicáveis (sem responsável, meus chamados, parados há N dias, RMA aguardando, novos, possíveis duplicados), filtros na URL, visões pessoais e lista paginada. Chamados `unverified` ficam fora das listas, buscas e indicadores. Quem tem papel `finance` ou `admin` vê os RMAs aguardando recebimento. Migration `202612070300_dashboard_queries` (índices e `dashboard_views`).
- Teste `tests/test_dashboard.php`.

- Portal público em três passos (contato, equipamento, problema): abertura sem endereço, fax ou conta, pré-preenchimento por QR editável, aviso de duplicidade sem dados do chamado, confirmação de e-mail e acompanhamento só por link. O chamado continua `unverified` até a confirmação.
- Teste `tests/test_portal.php`.

- Módulo Equipment: o equipamento vira entidade própria, com código público aleatório, QR local e histórico só da equipe. Migration `202612070200_equipment_entity` copia produtos e chamados existentes sem apagar colunas, liga tickets e RMAs e registra séries repetidas ou ausentes em `equipment_import_conflicts`.
- Rota pública `/abrir?e=` (também `/?route=abrir`) entrega só nome, marca, modelo, item e série ao formulário mínimo, com limite por IP. Código revogado ou regenerado deixa de resolver na hora. A flag `feature.qr_prefill` nasce ligada fora de produção.
- Etiquetas em PDF (QR gerado no PHP, sem serviço externo), busca parcial de série e vínculo manual com organização. Ao abrir chamado do mesmo equipamento, `possible_duplicate_of` aponta o chamado aberto mais antigo; o visitante só vê que existe chamado em aberto.
- Teste `tests/test_equipment.php`.

- Módulo Access: chamado público nasce `unverified` e só entra na fila depois da confirmação do e-mail (link ou código de 6 dígitos). Link mágico de uso único, participantes por e-mail e sessão isolada da equipe. Sem conta nem senha para cliente externo.
- Tabelas `email_verifications` e `participant_sessions`; colunas de participante (`email`, `name`, `status`, `verified_at`) e de chamado (`verified_at`, `urgency`, `category`, `possible_duplicate_of`, `merged_into_ticket_id`); `access_tokens.ip`. Migration `202612070100_access_without_account`.
- `scripts/purge_unverified.php` remove chamados `unverified` além de `access.purge_hours` (padrão 48), com anexos, e registra só contagens. Cron em `docs/SEGURANCA.md`.
- Teste `tests/test_access.php`.

- Códigos de status do chamado (`status_code`, `close_reason`) e máquina `TicketStatusMachine`. A coluna antiga `status` permanece, com leitura compatível.
- Visibilidade de mensagens reduzida a `internal` e `all`. Papéis, tipos de organização, eventos do histórico, datas (`Format::date`) e telefones passam a sair traduzidos. O campo Fax sai das telas; a coluna fica no banco.
- Carregador de módulos (`App\Core\Kernel`, `Router`, `Container`, `EventDispatcher`, `FeatureFlags`, `Lang`, `ModuleLoader`, `Menu`). Cada capacidade em `app/Modules/<Nome>/` declara rotas, menu, eventos e feature flag no `module.php`. Contrato e como acrescentar um módulo em `docs/MODULOS.md`.
- Eventos de domínio entre Tickets, Portal, RMA e Notifications: `ticket.created`, `ticket.status_changed`, `ticket.assigned`, `message.created`, `attachment.added`, `participant.invited`, `rma.issued`, `rma.status_changed`.
- Services públicos para gravação entre módulos: `OrganizationsService`, `ParticipantsService`, `EquipmentService`.
- Smoke dos fluxos atuais em `tests/smoke_flows.php` e contrato do carregador em `tests/test_core_modules.php` (inclui a prova do módulo Hello, removido ao final).
- Endurecimento de segurança (seção 10): `App\Core\RateLimiter`, `App\Core\AuditLog`, `App\Core\SecurityHeaders`, recuperação de senha, troca obrigatória da senha padrão de seed, migration `202612062100_security_hardening` (`rate_limits`, `audit_log`, `must_change_password`, migração de anexos legados).
- Documentação operacional de segurança em `docs/SEGURANCA.md` (código vs. infraestrutura).
- Teste automatizado `tests/test_security_hardening.php`.
- Migrations versionadas (`php scripts/migrate.php up|down|status`, opção `--pretend`) com tabela `schema_migrations`. A baseline é carimbada em bancos já existentes, sem recriar tabelas. `down` desfaz só o último lote; a baseline não é reversível e não apaga dados.
- Tabela `settings` (`key`, `value`, `updated_at`) e helper `App\Core\Settings::get/set` para configurações e feature flags.
- Snapshot somente leitura `database/schema.snapshot.sql`, gerado por `scripts/schema_snapshot.php`.

### Changed

- Relatório executivo de QA (`reports/qa-report.html`): card e fatia **Pulados (Skipped)**. A taxa de sucesso é aprovados / (aprovados + falhos); aprovados + falhos + pulados fecham com o total.
- Seed E2E grava código e link mágico com `TokenFactory::hash()` e a validade real de `email_verifications` e `access_tokens`. O chamado de assumir nasce `open` e sem responsável. Os testes de verificação, assumir, login do painel e status acompanham a tela real. `maxFailures: 0` deixa a suíte Playwright seguir até o fim.
- Homologação de e-mail: um item na fila por destinatário real, entregue à lista de teste em um único envio; `requeue`/`manualResend` zera `attempts`.
- O smoke do detalhe aceita a aba Atividade (`tickets.tab.activity`) no lugar da seção antiga de histórico.
- A nota interna deixa de enfileirar e-mail para a equipe. A resposta pública não tem seletor de visibilidade: vai para todos os participantes, e a tela lista os destinatários antes do envio.
- O front controller passa a despachar pelo manifesto dos módulos. As URLs `/?route=` e o HTML das telas permanecem. O menu sai dos manifestos, com os mesmos rótulos e `data-i18n`. Classes antigas em `src/` seguem como `class_alias`. Nenhuma migration.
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
