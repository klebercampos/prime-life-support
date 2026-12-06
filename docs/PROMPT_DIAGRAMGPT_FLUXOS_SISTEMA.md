# Prompt para DiagramGPT — Fluxos do Prime Life Science Support & RMA

**Como usar:** copie o bloco entre `BEGIN_PROMPT` e `END_PROMPT` e cole no DiagramGPT (ou ferramenta similar).  
Peça **um diagrama por vez** se a ferramenta limitar o tamanho: primeiro o System Flow Chart, depois o BPMN, depois o Mind Map.

---

BEGIN_PROMPT

You are an expert in systems analysis, BPMN 2.0, and information architecture.

Create professional diagrams for the real system below: **Prime Life Science Support & RMA Portal** (support tickets + RMA REV-01 + email notifications).

Generate **three separate deliverables**, clearly labeled:

1. **System Flow Chart** (end-to-end system flowchart)
2. **Complete BPMN 2.0** (business process model with pools/lanes)
3. **Mind Map** (attendance / support journey map)

Use clear English labels in the diagrams (or bilingual PT/EN if the tool allows). Prefer clean, readable layouts. Do not invent modules that are not described here.

---

## SYSTEM CONTEXT

**Product:** Prime Life Science Support & RMA Portal  
**Company:** Prime Life Science Corp.  
**Purpose:** Open, track, assign, communicate on support tickets; optionally issue RMA REV-01 for return/repair/credit/replace; notify participants by email.

**Tech (for system chart only):** PHP 8 MVC, MySQL, Laragon, front controller `public/index.php`, private file storage, SMTP/outbox email queue, i18n pt-BR / en-US.

---

## ACTORS / ROLES

1. **End Customer (Cliente final)** — opens/tracks tickets via public portal (protocol or invite token).
2. **Distributor (Distribuidor)** — may open tickets for end customers; can log in to a limited portal and see only their org’s tickets; can reply with DISTRIBUTOR visibility.
3. **Prime Agent (Atendente / agent)** — internal staff; handles tickets, replies, status, RMA, claims tickets.
4. **Prime Admin (Administrador)** — everything agent can do + manage users + notification settings.
5. **System** — generates protocol, stores history/events, queues emails, enforces visibility and claim concurrency.

---

## MAIN OBJECTS

- **Ticket (Chamado)** with public protocol `PLS-` + 10 random chars (legacy `PLS-YYYY-NNNN` still valid)
- **Organizations:** Prime / Distributor / End Customer
- **Contacts / Participants** on a ticket
- **Messages** and **Attachments** with visibility
- **Access invites** (token links, revocable)
- **Assignment:** `assigned_to_user_id` + name; claim is atomic if unassigned
- **RMA REV-01:** multi-item, snapshot, versions/revisions, lifecycle statuses; closing a ticket does **NOT** auto-close an open RMA
- **Notifications:** outbox queue + attempts; homologation/test mode can redirect emails to allowlist

### Ticket statuses
- Aberto
- Em Análise
- Aguardando Informações
- Aguardando Envio RMA
- Concluído
- Cancelado

Closed statuses: Concluído, Cancelado (store closed_at / closed_by).

### Visibility levels (messages / attachments / events)
- PRIVATE_INTERNAL — Prime staff only (never email content to customer/distributor)
- DISTRIBUTOR — Prime + distributor
- END_CUSTOMER — Prime + end customer
- ALL_PARTICIPANTS — all authorized participants

### Ticket opening channels
- end_customer
- distributor
- prime

---

## END-TO-END ATTENDANCE FLOW (core process)

### A) Ticket opening
1. Actor opens ticket on public form (`ticket/create`), chooses channel.
2. System creates customer + product + ticket (status=Aberto, unassigned, is_notified=0).
3. System generates protocol, initial message, optional attachments, org/participant sync, ticket event `opened`, invite token for end customer.
4. After DB commit, NotificationService enqueues:
   - confirmation email to requester
   - invite/access link email
   - internal “new ticket” email to all active admin/agent users
5. Ticket appears in admin **New queue** until opened by staff (`is_notified` cleared when agent views).
6. Receipt page shown to requester.

### B) Tracking / external communication
1. Participant tracks via protocol+email **or** invite token (`ticket/track`).
2. Sees timeline filtered by visibility.
3. May send message + attachments (visibility ALL_PARTICIPANTS or DISTRIBUTOR depending on viewer).
4. System records message/event, sets ticket back to “new” badge (`is_notified=0`), notifies recipients by visibility (assigned agent preferred; else staff; plus customer/distributor invites/participants as allowed).
5. External-visible attachments trigger attachment notifications; PRIVATE_INTERNAL attachments never notify externals.

### C) Internal handling (admin/agent)
1. Login (`auth/login`) → dashboard with queues/filters/metrics.
2. Open ticket detail.
3. **Assign** responsible user (admin/agent selects staff) → history event + email only to assignee (no unnecessary external spam).
4. Or **Claim** unassigned ticket (atomic; second concurrent claim fails) → confirmation email to claimer.
5. Reassignment notifies previous assignee (transfer) + new assignee.
6. Reply with visibility / internal note:
   - PRIVATE_INTERNAL → staff only
   - other visibilities → notify matching participants
   - first external reply by agent may auto-claim if unassigned
7. Change status → notify participants; special templates for:
   - Aguardando Informações (information request)
   - Concluído / Cancelado (closure; record closer + datetime)
8. Manage participants and invites (create/revoke invite emails).

### D) Distributor portal
1. Distributor user logs in (role=distributor), linked to distributor organization(s).
2. Sees only tickets of their org / participation.
3. Can reply (forced DISTRIBUTOR visibility); cannot manage users/RMA emit/admin notification settings.

### E) RMA branch (optional parallel process)
1. From ticket, Prime staff creates RMA (`rma/create` → store).
2. Choose company name org, multiple items, snapshot at issue time.
3. Print/PDF REV-01 layout.
4. Update lifecycle (shipment, receive, evaluation, replacement/credit, close/cancel RMA).
5. Revise to new version (does not silently overwrite).
6. Ticket may move to “Aguardando Envio RMA”; ticket closure does not force RMA closure.

### F) Notifications / homologation (cross-cutting)
1. Events enqueue to `notification_outbox` (dedupe, retries, attempts log).
2. Worker/CLI or process-after-enqueue delivers via SMTP or local log fallback.
3. Admin UI `admin/notifications`: enable/disable, homologation mode + allowlist, history, failures, manual resend, process queue.
4. In homologation: redirect to test emails, mark `[TESTE]`, keep original recipient recorded; never accidentally send to real customers.

### G) Support ops extras
- Equipment history by serial
- CSV export (admin/agent)
- Organizations/contacts/users admin
- Private attachment download with authorization

---

## DIAGRAM 1 — SYSTEM FLOW CHART REQUIREMENTS

Create a **System Flow Chart** covering:

- Entry points: Home, Create Ticket, Track Ticket, Login
- Opening path → DB commit → notifications → receipt
- Track/message path with visibility gate
- Auth gate → Admin Dashboard vs Distributor Portal
- Ticket detail operations: assign, claim, reply, status, invites, participants
- Decision diamonds for: authenticated?, role?, unassigned?, visibility internal?, status closed?, RMA needed?
- Side process: RMA create → print → lifecycle → revise
- Side process: Notification outbox → SMTP/log → homologation redirect
- End states: Ticket Concluído / Cancelado; RMA closed/cancelled independently

Style: top-to-bottom or left-to-right swim-free flowchart; numbered main steps; dashed lines for async email.

---

## DIAGRAM 2 — COMPLETE BPMN 2.0 REQUIREMENTS

Create a **BPMN 2.0 collaboration diagram** with pools/lanes:

**Pools / Lanes:**
- Pool: End Customer
- Pool: Distributor
- Pool: Prime Life Science (lanes: Agent, Admin, System)
- Optionally a black-box or lane for Email/SMTP Service

Include:
- Start events for “Open ticket”, “Track ticket”, “Staff login”
- User tasks, service tasks (generate protocol, enqueue email, claim lock)
- Exclusive gateways (channel, role, claim success/fail, visibility, close vs continue, create RMA?)
- Parallel gateway where useful (e.g., after open: confirm requester AND notify internal staff)
- Message flows for emails and portal replies
- Intermediate events for status changes / information requested
- End events: Completed, Cancelled, Waiting customer info, Waiting RMA shipment
- Error/exception path: claim conflict (ticket already taken)
- Annotation that closing ticket ≠ closing RMA

Keep BPMN notation correct (pools, message flows between pools, sequence flows inside pools).

---

## DIAGRAM 3 — MIND MAP REQUIREMENTS

Create a **Mind Map** titled: **“Fluxo de Atendimento — Prime Life Support”**

Central node: **Atendimento de Chamado**

Main branches:
1. Abertura
2. Acompanhamento
3. Triagem e Atribuição
4. Comunicação
5. Status e Encerramento
6. RMA
7. Notificações
8. Papéis e Permissões
9. Visibilidade da Informação
10. Painel Operacional

Expand each branch with concrete system concepts from this prompt (protocol, queues, claim, templates, homologation, organizations Nikon-as-seed-not-hardcoded, etc.).

---

## OUTPUT INSTRUCTIONS FOR DIAGRAMGPT

- Produce each diagram separately with a clear title.
- Prefer Mermaid / standard flowchart / BPMN shapes supported by DiagramGPT.
- If one prompt is too large: acknowledge and generate Diagram 1 first, then wait for “continue” for Diagram 2 and 3.
- Do not omit claim concurrency, visibility rules, or notification homologation — they are critical.
- Do not invent CRM, billing, or chatbot modules.

END_PROMPT

---

## Variações curtas (opcional)

Se o DiagramGPT reclamar do tamanho, use estes pedidos curtos **depois** de colar o prompt principal:

1. `Generate only DIAGRAM 1 — System Flow Chart.`
2. `Generate only DIAGRAM 2 — Complete BPMN 2.0 with pools/lanes.`
3. `Generate only DIAGRAM 3 — Mind Map of the attendance flow.`

Para versão em português nos rótulos:

`Redraw the previous diagram with Portuguese labels, keeping the same structure.`

---

## Checklist rápido do que o diagrama deve mostrar

- [ ] Abertura com canal cliente/distribuidor/Prime  
- [ ] Protocolo + fila de novos  
- [ ] Atribuição admin vs Assumir (claim atômico)  
- [ ] Mensagens com visibility (interno nunca vaza)  
- [ ] Status incluindo Aguardando Informações / Concluído / Cancelado  
- [ ] RMA paralelo sem fechar junto com o chamado  
- [ ] E-mails via fila + modo homologação  
- [ ] Papéis: cliente, distribuidor, agent, admin  

---

**Arquivo gerado para uso no DiagramGPT.**  
Sistema de referência: Prime Life Science Support & RMA Portal (Support 2.0 + notificações por e-mail).
