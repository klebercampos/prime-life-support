# Prime Life Science Support 2.0 — Resumo completo para Gemini.AI

**Data do resumo:** 1º de dezembro de 2026  
**Período coberto:** ~últimas 24 horas (30/11/2026 → 01/12/2026)  
**Projeto:** `c:\laragon\www\prime-support`  
**Branch:** `cursor/phase1-security-access`  
**Base:** `main`  
**Repositório:** https://github.com/klebercampos/prime-life-support  

**Objetivo deste arquivo:** dar ao Gemini.AI o contexto integral do que foi implementado e de como o sistema ficou após a última atualização, para continuidade, auditoria ou evolução.

---

## 1. Contexto executivo

Não foi um projeto do zero. A aplicação **já existia** (portal de suporte + RMA REV-01 v1.0, tema visual alinhado a `www.primelifescience.com`).

Nas últimas 24 horas foi concluída a evolução **Support 2.0**, guiada pela especificação `Prime_Life_Support_2_Especificacao_Cursor.md`, **uma fase por vez**, com testes e preservação do tema.

### Commits principais (branch)

| Hash | Mensagem |
|------|----------|
| `4f08f41` | Add Phase 1 staff authentication and private attachment access. |
| `9eabc97` | Add Support 2.0 org model and shared ticket opening/tracking. |
| `5fd2a34` | Add Support 2.0 RMA REV-01 lifecycle and admin panel metrics. |

### Status de entrega

- **FASE 0** — Auditoria: feita e aprovada  
- **FASE 1** — Segurança/acesso: feita, testada, commitada  
- **FASE 2** — Organizações/contatos/participantes: feita, testada, commitada  
- **FASE 3** — Abertura e acompanhamento compartilhado: feita, testada, commitada  
- **FASE 4** — RMA REV-01 + ciclo troca/devolução: feita, testada, commitada  
- **FASE 5** — Painel e indicadores: feita, testada, commitada  

Roteiro Support 2.0 (fases 0–5) **encerrado**. Qualquer evolução posterior depende de nova aprovação.

---

## 2. Stack e arquitetura (como está hoje)

- **PHP 8** MVC simples (sem framework pesado)  
- **PDO + MySQL** (Laragon)  
- Front controller: `public/index.php`  
- Views PHP em `views/`  
- Models em `src/Models/`  
- Controllers em `src/Controllers/`  
- Helpers em `src/Helpers/`  
- Config: `config/config.php` + `.env`  
- Tema visual: `public/assets/css/brand.css`, `public/css/app.css`, logo oficial  
- i18n: `public/js/i18n.js` (pt-BR / en-US)  

### Regra de preservação

- Não redesenhar a interface  
- Não alterar paleta/tipografia/logo sem necessidade  
- Novas telas devem parecer parte natural do portal atual  
- Dados legados (tickets, clientes, RMAs, protocolos `PLS-YYYY-NNNN`) permanecem consultáveis  

---

## 3. Como rodar

1. Laragon: Apache + MySQL ligados  
2. URL típica: `http://prime-support.test` (ou `APP_URL` do `.env`)  
3. Migrações incrementais (podem ser reexecutadas):

```powershell
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe migrations/migrate_phase1.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe migrations/migrate_phase2.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe migrations/migrate_phase3.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe migrations/migrate_phase4.php
```

### Login administrativo (seed Fase 1)

- URL: `/?route=auth/login`  
- E-mail: `admin@primelifescience.com`  
- Senha: `ChangeMe-Prime-2026!`  
- Trocar a senha após o primeiro uso  

---

## 4. FASE 0 — Auditoria e preparação (resumo)

- Mapeamento do código existente vs especificação 2.0  
- Identificação de gaps: users/auth, orgs, participantes, tokens, visibility, events, multi-item RMA, métricas  
- Decisão: evolução incremental sobre o sistema atual  
- Nota conhecida: CSS de impressão escondia `header` genérico (corrigido na Fase 4)  

---

## 5. FASE 1 — Segurança e controle de acesso

### O que passou a existir

- Tabela `users` (roles: `admin`, `agent`; depois `distributor` na Fase 3)  
- `login_attempts` (rate limit)  
- `access_tokens` (hash SHA-256, purpose, expires, revoke, used)  
- Sessão autenticada + CSRF  
- Anexos privados em `storage/private/attachments/` (não públicos em `public/uploads`)  
- Download protegido: `/?route=file/download&id=...`  

### Arquivos-chave

- `migrations/migrate_phase1.php`, `migrations/001_phase1_security.sql`  
- `src/Helpers/Auth.php`, `src/Helpers/FileStorage.php`  
- `src/Models/User.php`, `src/Models/AccessToken.php`  
- `src/Controllers/AuthController.php`, `src/Controllers/FileController.php`  
- `views/auth/login.php`, `views/admin/users.php`  
- `tests/test_phase1_security.php`  

### Comportamento

- Admin/agent acessam painel e RMA  
- Cliente acompanha por protocolo+e-mail (e depois por token/convite na Fase 3)  
- Tokens nunca armazenados em texto claro (só hash)  

---

## 6. FASE 2 — Organizações, contatos e participantes

### Modelo de negócio

Cenários cobertos:

1. Distribuidor (Nikon) abre chamado para cliente final  
2. Outro distribuidor abre para outro cliente  
3. Cliente abre direto com a Prime (venda direta)  
4. Sem hardcode de Nikon no fluxo — Nikon é **seed**, não regra fixa  

### Tabelas

- `organizations` (`prime`, `distributor`, `end_customer`)  
- `contacts`  
- `organization_users`  
- `ticket_participants`  
- Campos em `tickets`: `requester_contact_id`, `requester_organization_id`, `end_customer_organization_id`, `distributor_organization_id`, `sales_channel`  

### Sync legado

`TicketOrganizationSync` espelha `customers` legados em organizações/contatos/participantes ao abrir chamado, sem quebrar `customer_id`.

### UI admin

- `/?route=admin/organizations`  
- Detalhe da org, contatos, vínculo de usuários  
- Participantes no detalhe do ticket  

### Seeds

- Organização **Prime Life Science Corp.**  
- Distribuidor **Nikon** (primeiro cadastrado)  

### Testes

- `tests/test_phase2_organizations.php`  

---

## 7. FASE 3 — Abertura e acompanhamento compartilhado

### Protocolo público

- Novo formato **aleatório não sequencial**: `PLS-` + 10 chars (`A-Z` sem ambíguos + dígitos)  
- Ex.: `PLS-TZ7MDJGTMZ`  
- Protocolos legados `PLS-2026-1001` continuam válidos  

### Canal de abertura

Campo `tickets.opened_by_channel`:

- `end_customer`  
- `distributor`  
- `prime`  

### Visibilidade (mensagens, anexos, eventos)

Valores:

- `PRIVATE_INTERNAL` — só equipe Prime  
- `DISTRIBUTOR` — Prime + distribuidor  
- `END_CUSTOMER` — Prime + cliente final  
- `ALL_PARTICIPANTS` — todos autorizados  

Helper: `src/Helpers/Visibility.php`

### Tokens / convites

- Purpose `invite` em `access_tokens`  
- Coluna `viewer_role` (`end_customer` | `distributor` | `prime`)  
- Acompanhamento por `/?route=ticket/track&token=...` **sem e-mail na URL**  
- Convite revogável  
- Lookup legado protocolo+e-mail preservado  

### Contas de distribuidor

- Role `distributor`  
- Vínculo via `organization_users`  
- Portal lista **somente** chamados da(s) organização(ões) do usuário  
- Não acessa RMA emit/users/orgs admin  

### Histórico

Tabela `ticket_events` (abertura, status, mensagens, anexos, convites, RMA, etc.)

### Arquivos-chave

- `migrations/migrate_phase3.php`  
- `src/Models/TicketEvent.php`  
- `src/Helpers/Visibility.php`  
- Atualizações em `TicketController`, `AdminController`, `FileController`, `Mailer`  
- `tests/test_phase3_shared.php`  

### Critérios validados nos testes

- Nikon e cliente no mesmo chamado  
- Outro distribuidor não vê chamado alheio  
- Mensagem interna oculta externamente  
- Mensagem DISTRIBUTOR oculta ao cliente  
- Anexo restrito respeitado  
- Convite revogado perde acesso  
- Legado consultável  

---

## 8. FASE 4 — RMA REV-01 e ciclo troca/devolução

### Evolução do RMA

Antes: 1 item “achatado” no `rma_records`, Company Name sempre do cliente do ticket.

Agora:

1. **Company Name selecionável** por RMA (org do ticket, Nikon, outra)  
2. **Snapshot JSON** dos dados impressos no momento da emissão  
3. **Múltiplos itens** em `rma_items` (qty, item number, description, PO, serial, reason, action, replacement serial)  
4. Comentários separados: `special_comments` vs `financial_comments`  
5. Datas/responsáveis de crédito separados (`credit_date_issued`, `credit_issued_by`)  
6. **Versões/revisões** (`version`, `parent_rma_id`, `revision_reason`) — não sobrescreve silenciosamente  
7. Ciclo de vida: status, tracking, recebimento, avaliação, substituição, crédito  
8. RMA **não encerra** o chamado automaticamente  

### Status de RMA (referência)

`draft`, `issued`, `awaiting_shipment`, `in_transit`, `received`, `under_evaluation`, `replacement_approved`, `credit_approved`, `returned_repaired`, `closed`, `cancelled`

### Ações oficiais (mantidas)

`Credit`, `Replace`, `Repair`  
Reason codes 1–9 oficiais REV-01 preservados.

### Impressão

- Layout REV-01 preservado (logo, cabeçalho, office use, tabela, return address Boca Raton)  
- Correção crítica de CSS: `@media print` agora esconde `.site-header`, **não** o `<header class="rma-doc__header">`  

### Rotas

- `rma/create`, `rma/store`, `rma/print`  
- `rma/lifecycle`  
- `rma/revise`  

### Arquivos-chave

- `migrations/migrate_phase4.php`  
- `src/Models/Rma.php`, `src/Models/RmaItem.php`  
- `src/Controllers/RmaController.php`  
- `views/rma/create_rma.php`, `views/rma/print_rma.php`  
- `tests/test_phase4_rev01.php` (+ regressão `tests/test_phase4.php`)  

---

## 9. FASE 5 — Painel e indicadores

### Filas e filtros no dashboard (`/?route=admin`)

- Filas: novos, sem atualização (N dias), RMA  
- Contadores por status  
- Filtros: distribuidor, cliente final, técnico (incl. não atribuído)  
- Busca: protocolo, empresa, e-mail, série, **número de RMA**  

### Indicadores (`DashboardMetrics`)

Critérios documentados no código e na UI:

1. **Stale** — abertos sem update há > N dias (`updated_at`)  
2. **1ª resposta** — média de horas até a 1ª mensagem `AGENT`  
3. **Conclusão** — média de horas até `Concluído` (evento `status_changed` ou `updated_at`)  
4. **Por distribuidor / cliente final** — contagens por organização  
5. **Fila RMA** — status `Aguardando Envio RMA` ou com RMA emitido  

### Histórico por equipamento

`/?route=admin/equipment&serial=...`  
Lista tickets + RMAs do número de série.

### Exportação

`/?route=admin/export` → CSV (UTF-8 BOM, `;`)  
Somente `admin` / `agent` (distribuidor sem acesso).

### Arquivos-chave

- `src/Helpers/DashboardMetrics.php`  
- `views/admin/dashboard.php`, `views/admin/equipment.php`  
- `tests/test_phase5_panel.php`  

---

## 10. Mapa de rotas principais (estado atual)

### Público / cliente

| Rota | Função |
|------|--------|
| `/` | Home |
| `ticket/create` | Abrir chamado (3 canais) |
| `ticket/store` | Salvar chamado |
| `ticket/receipt` | Comprovante + link token |
| `ticket/track` | Acompanhar (protocolo+e-mail ou token) |
| `ticket/lookup` | POST busca |
| `ticket/message` | Nova mensagem do participante |
| `file/download` | Download autorizado |

### Auth / admin

| Rota | Função |
|------|--------|
| `auth/login` | Login |
| `auth/logout` | Logout |
| `admin` | Dashboard + filas/filtros/métricas |
| `admin/ticket` | Detalhe (mensagens, participantes, convites, RMA) |
| `admin/status` | Alterar status |
| `admin/reply` | Resposta/nota com visibility |
| `admin/invite`, `admin/invite/revoke` | Convites |
| `admin/participant/add|remove` | Participantes |
| `admin/organizations*` | CRUD orgs/contatos/membros |
| `admin/users*` | Usuários (admin) |
| `admin/equipment` | Histórico por série |
| `admin/export` | CSV |

### RMA

| Rota | Função |
|------|--------|
| `rma/create` | Formulário emissão |
| `rma/store` | Emitir |
| `rma/print` | Impressão/PDF + ciclo + revisão |
| `rma/lifecycle` | Atualizar ciclo |
| `rma/revise` | Nova versão |

---

## 11. Modelo de dados (visão consolidada Support 2.0)

### Legado preservado

- `customers`, `products`, `tickets`, `ticket_messages`, `ticket_attachments`, `rma_records`  

### Novos / expandidos

- `users`, `login_attempts`, `access_tokens`  
- `organizations`, `contacts`, `organization_users`, `ticket_participants`  
- `ticket_events`  
- `rma_items`  
- Campos extras em `tickets`, `ticket_messages`, `ticket_attachments`, `rma_records`  

### Relacionamentos importantes

- 1 chamado → N participantes (orgs/papéis)  
- 1 chamado → N RMAs  
- 1 RMA → N itens  
- 1 RMA → N versões (cadeia `parent_rma_id`)  
- Acesso externo por token/convite ou conta distributor  

---

## 12. Papéis e permissões (matriz prática)

| Operação | Prime (admin/agent) | Distribuidor | Cliente / convite |
|----------|---------------------|--------------|-------------------|
| Abrir chamado | Sim | Sim (form público/canal) | Sim |
| Ver chamado autorizado | Sim | Só da sua org | Só o seu / convite |
| Mensagem | Sim | Sim (visib. limitada) | Sim |
| Nota interna | Sim | Não | Não |
| Emitir/revisar RMA | Sim | Não | Não |
| Alterar status operacional | Sim | Não | Não |
| Ver métricas/export | Sim | Não | Não |
| Gerir orgs/users | Admin (users); admin/agent (orgs) | Não | Não |

---

## 13. Testes automatizados relevantes

Executar com PHP Laragon, por exemplo:

```powershell
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase1_security.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase2_organizations.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase3_shared.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase4_rev01.php
C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase5_panel.php
```

Resultados da última validação (sessão de implementação):

- Fase 3 shared: **41/41**  
- Fase 4 REV-01: **48/48** (+ regressão v1 **90/90**)  
- Fase 5: **39/39**  
- Regressões de fases anteriores: OK  

---

## 14. O que NÃO foi feito / pendências externas

- Draft PR no GitHub: branch já pushada; `gh` CLI não estava instalado na máquina → usar compare:  
  https://github.com/klebercampos/prime-life-support/compare/main...cursor/phase1-security-access?expand=1  
- Merge em `main` ainda depende de revisão/aprovação humana  
- SMTP pode estar vazio → e-mails vão para `storage/mail_log/`  
- Não há “Fase 6” no roteiro 2.0; evoluções futuras precisam de nova especificação/aprovação  

---

## 15. Como o sistema “parece” para o usuário final (estado atual)

1. **Cliente/distribuidor/Prime** abre chamado no portal (escolhe canal).  
2. Recebe protocolo aleatório + e-mail de confirmação + convite com link token.  
3. Acompanha timeline filtrada por visibilidade; pode responder/anexar.  
4. Equipe Prime gerencia no painel: status, respostas, notas internas, participantes, convites.  
5. Distribuidor logado vê só seus chamados.  
6. Prime emite RMA REV-01 com company escolhida, 1..N itens, imprime/PDF, atualiza ciclo e revisa versões.  
7. Painel mostra filas, filtros, indicadores e export CSV; série abre histórico do equipamento.  

Tema visual institucional (Prime Life Science) **preservado**.

---

## 16. Instruções ao Gemini.AI (para próximas interações)

Ao continuar neste projeto:

1. Tratar como **aplicação existente funcional**, não greenfield.  
2. Executar **uma fase/escopo por vez** e aguardar aprovação explícita.  
3. Preservar tema visual e dados legados.  
4. Preferir migrações incrementais (`migrate_phaseN.php`) sem “reset” de produção.  
5. Cobrir mudanças com testes em `tests/`.  
6. Não expor segredos (`.env`) em commits/relatórios.  
7. Antes de alterar RMA/print, respeitar reason codes oficiais e layout REV-01.  

---

## 17. Árvore útil de arquivos Support 2.0

```
migrations/
  migrate_phase1.php … migrate_phase4.php
  001_phase1_security.sql
  002_phase2_organizations.sql
src/
  Controllers/ Auth, Admin, Ticket, File, Organization, Rma
  Models/ User, AccessToken, Organization, Contact, OrganizationUser,
          TicketParticipant, TicketEvent, Ticket, Rma, RmaItem, …
  Helpers/ Auth, FileStorage, Visibility, TicketOrganizationSync,
           Mailer, DashboardMetrics
views/
  auth/login.php
  admin/dashboard.php, ticket_detail.php, organizations*.php,
        users.php, equipment.php
  client/create_ticket.php, track_ticket.php, ticket_receipt.php
  rma/create_rma.php, print_rma.php
tests/
  test_phase1_security.php
  test_phase2_organizations.php
  test_phase3_shared.php
  test_phase4_rev01.php
  test_phase5_panel.php
docs/
  RESUMO_SUPPORT_2_ULTIMAS_24H.md  ← este arquivo
```

---

**Fim do resumo.**  
Sistema Support 2.0 (fases 0–5) implementado, testado e disponível para uso local em Laragon na branch `cursor/phase1-security-access`.
