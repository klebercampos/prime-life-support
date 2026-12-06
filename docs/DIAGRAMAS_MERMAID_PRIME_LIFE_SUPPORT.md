# Prime Life Science Support & RMA Portal — Diagramas Mermaid

Cole cada bloco em https://mermaid.live (ou em qualquer renderizador Mermaid: GitHub, Notion, Obsidian, VS Code).
Linhas tracejadas = e-mails/processos assíncronos.

---

## Diagrama 1 — System Flow Chart

```mermaid
flowchart TD
  classDef decision fill:#fff3cd,stroke:#b8860b,color:#000
  classDef async fill:#e8f0fe,stroke:#4a6fa5,color:#000
  classDef endst fill:#d4edda,stroke:#2e7d32,color:#000
  classDef err fill:#f8d7da,stroke:#c62828,color:#000
  classDef side fill:#f3e5f5,stroke:#7b1fa2,color:#000

  HOME(["Home - Entry points"])
  HOME --> CREATE["ticket/create"]
  HOME --> TRACK["ticket/track"]
  HOME --> LOGIN["auth/login"]

  %% ---------- A) ABERTURA ----------
  subgraph OPEN["A. Ticket opening"]
    CREATE --> CH{"Channel?"}:::decision
    CH -->|end_customer| O1
    CH -->|distributor| O1
    CH -->|prime| O1
    O1["1. Create customer + product + ticket<br/>status = Aberto, unassigned, is_notified = 0"]
    O1 --> O2["2. Generate protocol PLS- + 10 random chars<br/>initial message, attachments, org/participant sync,<br/>event 'opened', invite token for end customer"]
    O2 --> O3["3. DB commit"]
    O3 --> O4["4. Receipt page to requester"]
    O3 --> O5["Ticket appears in admin NEW queue"]
  end

  O3 -.->|after commit| ENQ

  %% ---------- B) ACOMPANHAMENTO ----------
  subgraph TRK["B. Tracking and external communication"]
    TRACK --> T1["Protocol + email OR invite token"]
    T1 --> T2{"Access valid?"}:::decision
    T2 -->|no| T2E["Access denied"]:::err
    T2 -->|yes| T3["Timeline filtered by visibility"]
    T3 --> T4{"Send message?"}:::decision
    T4 -->|no| T3
    T4 -->|yes| T5["Message + attachments<br/>ALL_PARTICIPANTS or DISTRIBUTOR by viewer"]
    T5 --> T6["Record message/event<br/>is_notified = 0 (back to NEW badge)"]
  end
  T6 -.->|notify by visibility| ENQ

  %% ---------- AUTH ----------
  LOGIN --> AU{"Authenticated?"}:::decision
  AU -->|no| LOGIN
  AU -->|yes| RL{"Role?"}:::decision
  RL -->|admin / agent| DASH["Admin Dashboard<br/>queues, filters, metrics"]
  RL -->|distributor| DP["Distributor Portal<br/>only own org tickets"]

  %% ---------- D) DISTRIBUIDOR ----------
  subgraph DIST["D. Distributor portal"]
    DP --> D1["Open ticket from own org"]
    D1 --> D2["Reply - forced DISTRIBUTOR visibility"]
    D2 --> D3["No access to users, RMA emit, notification settings"]
  end
  D2 -.-> ENQ

  %% ---------- C) ATENDIMENTO INTERNO ----------
  subgraph INT["C. Internal handling - admin / agent"]
    DASH --> TD1["Open ticket detail<br/>(is_notified cleared)"]
    TD1 --> UN{"Unassigned?"}:::decision
    UN -->|yes| CL["Claim ticket"]
    UN -->|no| AS["Assign / Reassign (admin or agent)"]
    UN -->|yes, via admin| AS
    CL --> CLK{"Atomic claim succeeded?"}:::decision
    CLK -->|yes| CLOK["assigned_to_user_id set<br/>confirmation email to claimer"]
    CLK -->|no - concurrent| CLERR["Conflict: ticket already taken"]:::err
    AS --> ASOK["History event<br/>email only to assignee<br/>previous assignee notified on transfer"]
    CLOK --> OPS
    ASOK --> OPS
    OPS["Ticket operations"]
    OPS --> RP["Reply"]
    OPS --> ST["Change status"]
    OPS --> IV["Invites: create / revoke"]
    OPS --> PT["Manage participants"]
    OPS --> RM{"RMA needed?"}:::decision

    RP --> VI{"Visibility internal?"}:::decision
    VI -->|"yes - PRIVATE_INTERNAL"| VI1["Staff only - never emailed to externals"]
    VI -->|"no"| VI2["Notify matching participants"]
    VI2 --> VI3{"Unassigned + first external reply?"}:::decision
    VI3 -->|yes| VI4["Auto-claim"]
    VI3 -->|no| VI5["Keep assignee"]

    ST --> SC{"Status closed?"}:::decision
    SC -->|"no"| SN["Em Analise / Aguardando Informacoes /<br/>Aguardando Envio RMA"]
    SN --> SN1["Notify participants<br/>template: information request when Aguardando Informacoes"]
    SC -->|"yes"| SC1["Concluido / Cancelado<br/>store closed_at + closed_by"]
    SC1 --> SC2["Closure notification"]
    SC1 --> ENDT(["END: Ticket Concluido / Cancelado"]):::endst
  end
  VI2 -.-> ENQ
  SN1 -.-> ENQ
  SC2 -.-> ENQ
  CLOK -.-> ENQ
  ASOK -.-> ENQ
  IV -.->|invite emails| ENQ

  %% ---------- E) RMA ----------
  subgraph RMA["E. RMA REV-01 - parallel side process"]
    RM -->|yes| R1["rma/create -> store<br/>company org, multiple items,<br/>snapshot at issue time"]:::side
    R1 --> R2["Print / PDF REV-01"]:::side
    R2 --> R3["Lifecycle: shipment, receive, evaluation,<br/>replacement / credit"]:::side
    R3 --> R4{"Revise?"}:::decision
    R4 -->|yes| R5["New version / revision<br/>(no silent overwrite)"]:::side
    R5 --> R3
    R4 -->|no| R6{"Close or cancel RMA"}:::decision
    R6 --> R7(["END: RMA closed / cancelled<br/>independent of ticket"]):::endst
  end
  RM -->|no| OPS
  R1 -.->|ticket may move to| SN
  SC1 -.->|does NOT auto-close open RMA| R7

  %% ---------- F) NOTIFICACOES ----------
  subgraph NOTIF["F. Notifications and homologation"]
    ENQ["NotificationService enqueue"]:::async
    ENQ --> OB[("notification_outbox<br/>dedupe + attempts log")]:::async
    OB --> WK["Worker/CLI or process-after-enqueue"]:::async
    WK --> HM{"Homologation mode?"}:::decision
    HM -->|yes| HM1["Redirect to test allowlist<br/>mark [TESTE]<br/>keep original recipient recorded"]:::async
    HM -->|no| SM
    HM1 --> SM{"SMTP available?"}:::decision
    SM -->|yes| SMTP["Send via SMTP"]:::async
    SM -->|no| LG["Local log fallback"]:::async
    SMTP --> RS{"Delivered?"}:::decision
    RS -->|no| RT["Retry / failure recorded"]:::err
    RT --> WK
    RS -->|yes| OK["Status sent"]:::async
    AD["admin/notifications: enable/disable, allowlist,<br/>history, failures, manual resend, process queue"] -.-> OB
  end
```

---

## Diagrama 2 — BPMN 2.0 (colaboração com pools/lanes)

> Mermaid não tem BPMN nativo. A notação foi aproximada: círculos = eventos, `{X}`/`{+}` = gateways exclusivo/paralelo, linhas sólidas = sequence flows, tracejadas = message flows.

```mermaid
flowchart LR
  classDef gw fill:#fff3cd,stroke:#b8860b,color:#000
  classDef ev fill:#fff,stroke:#333,color:#000
  classDef endev fill:#d4edda,stroke:#2e7d32,stroke-width:3px,color:#000
  classDef err fill:#f8d7da,stroke:#c62828,color:#000
  classDef note fill:#fffde7,stroke:#999,stroke-dasharray:4 3,color:#000

  %% ================= POOL: END CUSTOMER =================
  subgraph P1["Pool: End Customer"]
    direction TB
    C1((Start: Open ticket)):::ev
    C2["User task: Fill public form<br/>channel = end_customer"]
    C3["User task: View receipt"]
    C4((Start: Track ticket)):::ev
    C5["User task: Access via protocol+email or invite token"]
    C6["User task: Send message + attachment"]
    C7(("Msg event: Information requested")):::ev
    C8["User task: Provide requested info"]
    C1 --> C2 --> C3
    C4 --> C5 --> C6
    C7 --> C8
  end

  %% ================= POOL: DISTRIBUTOR =================
  subgraph P2["Pool: Distributor"]
    direction TB
    D1((Start: Open ticket for end customer)):::ev
    D2["User task: Fill form<br/>channel = distributor"]
    D3((Start: Login)):::ev
    D4["User task: See only own org tickets"]
    D5["User task: Reply - DISTRIBUTOR visibility"]
    D1 --> D2
    D3 --> D4 --> D5
  end

  %% ================= POOL: PRIME =================
  subgraph P3["Pool: Prime Life Science"]
    direction TB

    subgraph L3["Lane: System"]
      direction LR
      S0{"X Channel?"}:::gw
      S1["Service task: Create customer + product + ticket<br/>Aberto, unassigned, is_notified = 0"]
      S2["Service task: Generate protocol PLS- + 10 chars"]
      S3["Service task: Store message, attachments,<br/>event opened, invite token"]
      S4{"+ Parallel split"}:::gw
      S5["Service task: Enqueue confirmation + invite emails"]
      S6["Service task: Enqueue internal new-ticket email<br/>to all active admin/agent"]
      S7{"+ Parallel join"}:::gw
      S8["Service task: Ticket in NEW queue"]
      S9["Service task: Record message/event<br/>is_notified = 0"]
      S10{"X Visibility?"}:::gw
      S11["Service task: Enqueue emails to matching participants<br/>(PRIVATE_INTERNAL never to externals)"]
      S12["Service task: Atomic claim lock"]
      S13{"X Claim succeeded?"}:::gw
      S14["Service task: Set assigned_to_user_id<br/>enqueue claimer confirmation"]
      S15(("Error: ticket already taken")):::err
      S16["Service task: Record assignment event<br/>notify assignee and previous assignee"]
      S17["Service task: Notify participants of status<br/>record closed_at / closed_by if closed"]
    end

    subgraph L1["Lane: Agent"]
      direction LR
      A0((Start: Staff login)):::ev
      A1["User task: Open ticket detail"]
      A2{"X Unassigned?"}:::gw
      A3["User task: Claim ticket"]
      A4["User task: Reply / internal note"]
      A5["User task: Change status"]
      A6{"X Close or continue?"}:::gw
      A7{"X Create RMA?"}:::gw
      A8["User task: Create RMA REV-01<br/>multi-item, snapshot"]
      A9["User task: Update RMA lifecycle / revise version"]
      A10((Intermediate: Status = Aguardando Informacoes)):::ev
      A11((Intermediate: Status = Aguardando Envio RMA)):::ev
      A0 --> A1 --> A2
      A2 -->|yes| A3
      A2 -->|no| A4
      A4 --> A5 --> A6
      A6 -->|continue: info needed| A10
      A6 -->|continue: RMA needed| A7
      A7 -->|yes| A8 --> A9
      A8 --> A11
      A7 -->|no| A4
    end

    subgraph L2["Lane: Admin"]
      direction LR
      AD1["User task: Assign / reassign responsible"]
      AD2["User task: Manage users"]
      AD3["User task: Notification settings + homologation allowlist"]
    end

    E1(((End: Completed))):::endev
    E2(((End: Cancelled))):::endev
    E3(((End: Waiting customer info))):::endev
    E4(((End: Waiting RMA shipment))):::endev
    E5(((End: RMA closed / cancelled independently))):::endev

    NOTE>"Closing the ticket does NOT close an open RMA"]:::note
  end

  %% ================= POOL: EMAIL / SMTP =================
  subgraph P4["Pool: Email / SMTP Service (black box)"]
    direction TB
    M1["Deliver email via SMTP or local log fallback<br/>Homologation: redirect to allowlist, mark [TESTE]"]
  end

  %% ---------- SEQUENCE FLOWS (inside Prime) ----------
  S0 -->|end_customer / distributor / prime| S1 --> S2 --> S3 --> S4
  S4 --> S5 --> S7
  S4 --> S6 --> S7
  S7 --> S8
  S9 --> S10
  S10 -->|internal| S9E["Stay internal - staff only"]
  S10 -->|external| S11
  S12 --> S13
  S13 -->|yes| S14
  S13 -->|no| S15
  A3 --> S12
  AD1 --> S16
  A6 -->|close| S17
  S17 -->|Concluido| E1
  S17 -->|Cancelado| E2
  A10 --> E3
  A11 --> E4
  A9 --> E5
  A6 -.- NOTE

  %% ---------- MESSAGE FLOWS (between pools) ----------
  C2 -.->|message: ticket form| S0
  D2 -.->|message: ticket form| S0
  S8 -.->|message: new ticket| A1
  S5 -.->|email: confirmation + invite| M1
  S6 -.->|email: new ticket| M1
  M1 -.->|email received| C3
  C6 -.->|message: portal reply| S9
  D5 -.->|message: portal reply DISTRIBUTOR| S9
  D4 -.->|org-scoped access| S9
  S11 -.->|email: reply notification| M1
  A4 -.->|reply with visibility| S10
  A5 -.->|status change| S17
  S17 -.->|email: status / closure| M1
  A10 -.->|information request email| C7
  S14 -.->|email: claim confirmation| M1
  S16 -.->|email: assignment| M1
  S15 -.->|conflict notice| A1
  AD3 -.->|configure| M1
  AD2 -.- AD1
```

---

## Diagrama 3 — Mind Map

```mermaid
---
title: Fluxo de Atendimento — Prime Life Support
---
mindmap
  root((Atendimento de Chamado))
    Abertura
      Canais
        end_customer
        distributor
        prime
      Formulario publico ticket/create
      Cria cliente + produto + chamado
      Status inicial Aberto
      Sem responsavel
      Protocolo PLS- + 10 caracteres
      Protocolo legado PLS-AAAA-NNNN
      Mensagem inicial + anexos
      Evento opened
      Token de convite do cliente final
      Pagina de recibo
    Acompanhamento
      ticket/track
      Protocolo + e-mail
      Link de convite
      Timeline filtrada por visibilidade
      Envio de mensagem + anexos
      Volta para badge de novo
    Triagem e Atribuicao
      Fila de Novos
      is_notified
      Atribuir
        Admin ou agent escolhe atendente
        E-mail so para o responsavel
      Assumir
        Claim atomico
        Segundo claim concorrente falha
        E-mail de confirmacao
      Reatribuicao
        Avisa responsavel anterior
        Avisa novo responsavel
      Auto-claim na primeira resposta externa
    Comunicacao
      Resposta com visibilidade
      Nota interna
        PRIVATE_INTERNAL
        Nunca vai por e-mail
      Notifica participantes conforme visibilidade
      Responsavel preferencial
      Anexos externos geram notificacao
      Convites revogaveis
      Participantes do chamado
    Status e Encerramento
      Aberto
      Em Analise
      Aguardando Informacoes
        Template de solicitacao de informacao
      Aguardando Envio RMA
      Concluido
      Cancelado
      Registro de closed_at e closed_by
      Fechar chamado nao fecha RMA
    RMA
      REV-01
      Criacao a partir do chamado
      Varios itens
      Snapshot na emissao
      Impressao e PDF
      Ciclo de vida
        Envio
        Recebimento
        Avaliacao
        Troca ou credito
        Fechar ou cancelar
      Revisoes e versoes
      Ciclo independente do chamado
    Notificacoes
      Fila notification_outbox
      Deduplicacao
      Tentativas e retries
      SMTP ou log local
      Worker CLI
      admin/notifications
        Habilitar e desabilitar
        Historico e falhas
        Reenvio manual
        Processar fila
      Modo homologacao
        Allowlist de teste
        Marca TESTE
        Destinatario original registrado
        Nunca envia a cliente real
    Papeis e Permissoes
      Cliente final
      Distribuidor
        Portal limitado
        Resposta so DISTRIBUTOR
        Sem usuarios, RMA ou config
      Atendente agent
      Administrador
        Usuarios
        Config de notificacoes
      Sistema
    Visibilidade da Informacao
      PRIVATE_INTERNAL
        So equipe Prime
      DISTRIBUTOR
        Prime + distribuidor
      END_CUSTOMER
        Prime + cliente final
      ALL_PARTICIPANTS
        Todos autorizados
      Aplica a mensagens, anexos e eventos
      Download privado com autorizacao
    Painel Operacional
      Dashboard com filas e filtros
      Metricas
      Historico de equipamento por serie
      Exportacao CSV
      Cadastro de organizacoes
        Prime
        Distribuidor
        Cliente final
        Nikon como seed, nao hardcoded
      Contatos e usuarios
```
