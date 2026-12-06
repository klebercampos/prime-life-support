# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
