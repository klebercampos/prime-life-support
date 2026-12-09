# Prime Life Support Desk — Especificação Técnica (v3)

> Substitui o antigo "Prime Life Science Support & RMA Portal".
> Fonte de verdade da arquitetura. Qualquer mudança de comportamento deve atualizar este arquivo e o `CHANGELOG.md`.

---

## 1. Visão e escopo

Sistema de **tickets de atendimento ao cliente** da Prime Life Science Corp., bilíngue (`pt-BR` / `en-US`).

- **Entidade central: o ticket.** Mensagens, anexos, participantes, RMA e notificações são ligados a um ticket.
- **RMA é uma ação opcional do ticket**, usada quando a equipe decide que o equipamento precisa voltar. Emitir RMA **não encerra** o ticket.
- **Externos não têm conta.** Solicitante, cliente final e distribuidor abrem e acompanham chamados com **e-mail confirmado** (seção 7). Só a equipe Prime tem login com senha.
- Um mesmo equipamento pode ser usado por muitas pessoas de um laboratório: vários participantes por ticket e vários chamados por equipamento são o caso normal.

**Fora de escopo por ora:** SLA automático, base de conhecimento, chat em tempo real, app móvel, área logada do cliente (ver Roadmap).

## 2. Princípios de projeto

1. **Ticket primeiro:** nenhuma funcionalidade nova deve exigir RMA.
2. **Sem conta para externos:** identidade = e-mail confirmado + participação no ticket. Nunca criar senha para cliente.
3. **Modular:** cada capacidade vive em um módulo isolado, que pode ser ligado/desligado (seção 8).
4. **Reversível:** toda mudança pode ser desfeita (versão do código, migrations e backup — seção 9).
5. **Códigos internos em inglês, rótulos traduzidos:** nunca exibir `all`, `end_customer`, `Yes` etc. na tela.
6. **Seguro por padrão:** HTTPS, CSRF, validação de upload, tokens com hash, permissões por papel, auditoria.
7. **Dados de empresa e endereço em configuração**, nunca fixos no schema ou no código.
8. **Uma ação principal por tela**, sem controles duplicados.

## 3. Stack

| Camada | Tecnologia |
|---|---|
| Backend | PHP (versão estável suportada pela distro), PDO, MVC simplificado por módulo |
| Banco | **MySQL 8 somente** |
| Frontend | HTML5, CSS com variáveis (tokens), JavaScript Vanilla |
| Servidor | Nginx + PHP-FPM, Ubuntu (Hetzner VPS), **HTTPS obrigatório** |
| Versionamento | Git/GitHub, SemVer, tags de release |
| QR code | biblioteca PHP local (nunca serviço externo, para não vazar dados do equipamento) |

Marca: cores e tipografia seguem `www.primelifescience.com`, centralizadas em tokens CSS (`--color-primary`, `--color-accent`, `--color-danger`, `--font-base`) em um único arquivo. Este MD não repete valores de cor.

## 4. Papéis e permissões

**Equipe (login com senha):**

| Permissão | admin | agent | finance |
|---|:-:|:-:|:-:|
| Ver/responder tickets | ✔ | ✔ | ✔ (leitura) |
| Nota interna | ✔ | ✔ | ✔ |
| Atribuir/assumir ticket | ✔ | ✔ | – |
| Alterar status | ✔ | ✔ | – |
| Mesclar chamados | ✔ | ✔ | – |
| Emitir RMA | ✔ | ✔ | – |
| Registrar recebimento/crédito do RMA | ✔ | – | ✔ |
| Gerar/revogar QR de equipamento | ✔ | ✔ | – |
| Organizações, usuários, notificações | ✔ | – | – |

**Papéis são combináveis:** um usuário pode ter mais de um papel (tabela `user_roles`). O papel `finance` **não é uma pessoa fixa**: o admin o atribui a quem estiver disponível e pode trocar a qualquer momento, sem alterar código. O `admin` inclui todas as permissões de `finance`. Toda atribuição ou remoção de papel vai para o `audit_log`.

**Externos (sem conta):** são **participantes** do ticket (solicitante, cliente final, distribuidor), identificados por e-mail confirmado. Só veem mensagens com visibilidade `all`, anexos do ticket e o próprio RMA. Nunca veem notas internas.

## 5. Ciclo de vida

### 5.1 Status do ticket (códigos)

`unverified` → `open` → `in_review` → `in_progress` ⇄ `waiting_customer` → `resolved` → `closed`

- `unverified`: chamado criado, **e-mail ainda não confirmado**. Invisível nas listas e indicadores da equipe; não gera notificação interna. Se não confirmado em 48 h, é removido (com anexos) por rotina agendada.
- `resolved`: equipe considera resolvido; reabre se o participante responder em até N dias.
- `closed`: encerrado, com `close_reason`: `completed`, `merged` (mesclado em outro ticket), `duplicate`, `no_response`, `cancelled`.
- Transições permitidas ficam em um mapa único (`TicketStatusMachine`). Toda transição gera evento.

**Migração dos dados atuais:** `Aberto→open`, `Em Análise→in_review`, `Aguardando Envio RMA→in_progress` (o estado do RMA passa a ser do próprio RMA), `Concluído→closed (completed)`.

### 5.2 Status do RMA

`draft` → `issued` → `in_transit` → `received` → `completed` (ou `cancelled`)

A lista de tickets mostra um selo extra "RMA emitido / em trânsito / recebido" quando houver RMA.

## 6. Visibilidade das mensagens

| Código | Quem vê |
|---|---|
| `internal` | somente equipe Prime (nota interna) |
| `all` | equipe + **todos** os participantes do ticket (solicitante, cliente final e distribuidor veem as mesmas mensagens) |

**Decisão confirmada:** o distribuidor vê as mensagens do cliente final (e vice-versa). Como só existem dois níveis, a equipe escolhe entre "Responder" (todos) e "Nota interna" (só equipe); não há seletor de visibilidade por organização. `end_customer` e `distributor` continuam existindo apenas como **papéis de participante**.

Regras: o editor mostra, **antes do envio**, os destinatários reais. Nota interna nunca vai para e-mail de externo nem para o documento do RMA.

## 7. Acesso e identidade sem conta

### 7.1 Fluxos

**A. Abrir chamado com e-mail confirmado**
1. O solicitante preenche o formulário (nome, e-mail, telefone, equipamento, problema).
2. O ticket nasce `unverified` e o sistema envia e-mail com **link de confirmação** e **código de 6 dígitos** (validade 24 h, 5 tentativas).
3. Ao confirmar: o ticket vira `open`, o protocolo é exibido e enviado por e-mail, a equipe é notificada e o solicitante já entra com sessão de participante.
4. Chamados abertos **pela equipe em nome do cliente** não exigem verificação; os participantes recebem um convite.

**B. QR code no equipamento**
- Cada equipamento tem `public_code` (≥ 12 caracteres aleatórios URL-safe, **não derivado do número de série**). O adesivo aponta para `/abrir?e=<public_code>`.
- A página preenche modelo, item number e série e **mostra apenas o formulário**, nunca histórico.
- O código pode ser regenerado ou revogado (equipamento vendido, adesivo vazado). O sistema gera **folha de etiquetas em PDF** (QR + nome + código curto).

**C. Colegas no mesmo chamado**
- Campo opcional "Avisar também (e-mails de colegas)", máximo 10 por ticket.
- Cada e-mail vira participante `pending` e só acessa depois de confirmar por link enviado a ele.
- A equipe também pode adicionar/remover participantes no detalhe do chamado.

**D. Acompanhar por link mágico**
- O participante informa o e-mail (protocolo opcional). A resposta na tela é **sempre a mesma** ("Se o e-mail estiver cadastrado, enviamos um link"), exista ou não.
- O link é de **uso único, validade de 30 minutos**, e cria uma **sessão de participante** (12 h) que enxerga somente os chamados em que aquele e-mail é participante ativo.
- Não existe visualização de chamado apenas com protocolo + e-mail digitados.

**E. Aviso de possível duplicidade**
- Ao informar um equipamento que já tem chamado não encerrado, o formulário avisa: "Já existe um chamado em aberto para este equipamento. Deseja continuar?".
- Mostra **somente a existência**, nunca protocolo, solicitante nem conteúdo. Continuar é permitido; o sistema registra `possible_duplicate_of` para a equipe.

**F. Mesclar chamados (equipe)**
- Move mensagens, anexos e participantes de um ticket para o principal. O ticket de origem fica `closed` com `close_reason = merged` e `merged_into_ticket_id`.
- **Nada é apagado**: itens movidos guardam `origin_ticket_id`; a mesclagem é reversível por admin e fica no `audit_log`.

### 7.2 Dados novos (migrations expand, sem apagar colunas)

| Tabela | Campos principais |
|---|---|
| `ticket_participants` (existente; não há tabela `participants`) | + `email`, `name`, `status` (`pending`, `active`, `removed`), `verified_at`, `origin_ticket_id` |
| `tickets` (existente) | + `status_code`, `verified_at`, `urgency`, `category`, `possible_duplicate_of`, `merged_into_ticket_id`, `close_reason`, `equipment_id` |
| `equipment` | `id`, `serial_number`, `model`, `item_number`, `product_name`, `brand`, `purchase_date`, `purchase_origin`, `organization_id` (nullable), `public_code` (único), `public_code_revoked_at` |
| `access_tokens` | `id`, `email`, `purpose` (`login`, `verify`, `invite`, `ticket_access`, …), `token_hash`, `expires_at`, `used_at`, `revoked_at`, `ip`, `created_at` |
| `email_verifications` | `id`, `ticket_id`, `participant_id`, `token_hash`, `code_hash`, `attempts`, `expires_at`, `used_at` |
| `participant_sessions` | `id`, `email`, `session_hash`, `expires_at`, `revoked_at`, `created_at` |
| `rate_limits` | `rate_key`, `hits`, `window_start`, `window_seconds` |
| `user_roles` | `user_id`, `role`, `created_at` (papéis combináveis; `users.role` permanece como coluna legada) |
| `dashboard_views` | visões pessoais de filtros do painel |

Modelo completo gerado: `docs/MODELO_DE_DADOS.md` (`php scripts/docs.php`).

### 7.3 Segurança do acesso sem conta

- Tokens com `random_bytes` (≥ 256 bits); **só o hash fica no banco**; uso único; expiração curta.
- Limite de pedidos de link/código: 5 por hora por e-mail e por IP, com resposta idêntica ao exceder.
- Não revelar se um e-mail ou protocolo existe.
- A página que recebe o token troca-o por sessão e **redireciona sem o token na URL**; `Referrer-Policy: no-referrer` nessa rota; tokens nunca vão para log.
- Sessão de participante isolada da sessão da equipe; escopo por e-mail; revogar um participante encerra suas sessões.
- Convites e links já enviados continuam válidos até expirar na migração.

### 7.4 Privacidade

- O histórico do equipamento é só da equipe.
- A organização **não é vinculada automaticamente** pelo domínio do e-mail; o solicitante digita a instituição e a equipe vincula à organização cadastrada.
- Consentimento LGPD no formulário (uso de e-mail e telefone no atendimento); política de retenção para chamados `unverified`.

## 8. Arquitetura modular

### 8.1 Estrutura

```text
prime-life-support/
├── VERSION                      # ex.: 2.0.0
├── CHANGELOG.md
├── app/
│   ├── Core/                    # Router, Container, Db, Auth, Csrf, Lang, Events, Config, Migrator, FeatureFlags, RateLimiter
│   └── Modules/
│       ├── Portal/              # abrir chamado + acompanhar (público)
│       ├── Access/              # verificação de e-mail, links mágicos, sessão de participante
│       ├── Tickets/             # núcleo: tickets, mensagens, status, atribuição, mesclagem
│       ├── Attachments/         # upload seguro e download autenticado
│       ├── Organizations/       # distribuidores, clientes finais, Prime
│       ├── Participants/        # participantes e convites
│       ├── Equipment/           # equipamento, histórico, QR e etiquetas
│       ├── Rma/                 # emissão, PDF, recebimento/financeiro
│       ├── Notifications/       # fila, templates, modo de homologação
│       ├── Users/               # equipe, papéis combináveis, 2FA (futuro)
│       └── Dashboard/           # painel e indicadores
│   (cada módulo contém:)
│       ├── module.php           # manifesto
│       ├── routes.php
│       ├── Controllers/  Services/  Repositories/  Views/
│       ├── lang/pt-BR.php  lang/en-US.php
│       ├── migrations/
│       └── tests/
├── database/migrations/         # migrations do Core
├── public/                      # único diretório exposto (index.php, assets/)
├── scripts/                     # backup.sh, restore.sh, deploy.sh, rollback.sh, migrate.php, process_notifications.php, purge_unverified.php, docs.php
├── storage/                     # uploads (FORA de public), logs, backups
└── docs/
```

### 8.2 Contrato de módulo (`module.php`)

Cada módulo retorna um array com: `name`, `version`, `depends`, `routes`, `permissions`, `menu` (itens e permissão necessária), `events` (os que escuta), `flag` (chave para ligar/desligar), `migrations`.

Regras:
- Um módulo **só conversa com outro** por **Service público** ou por **evento**; nunca acessa tabelas de outro módulo.
- Textos ficam em `lang/` do próprio módulo; **proibido texto fixo em views**.
- Menu e rotas são registrados pelo manifesto. Adicionar um módulo = criar pasta + manifesto.

### 8.3 Eventos de domínio

`ticket.verification_requested`, `ticket.verified`, `ticket.created` (disparado após a verificação), `ticket.status_changed`, `ticket.assigned`, `ticket.merged`, `message.created`, `attachment.added`, `participant.invited`, `participant.verified`, `access.link_requested`, `rma.issued`, `rma.status_changed`.

Notificações, log de atividade e (no futuro) webhooks apenas **escutam** esses eventos. Tickets não conhece Notifications.

### 8.4 Feature flags

Tabela `settings` (chave/valor) controla módulos e funções em teste. Ex.: `module.rma.enabled`, `feature.new_dashboard`, `feature.qr_prefill`. Módulo desligado some do menu e das rotas.

## 9. Controle de versões e reversão

### 9.1 Versionamento

- **SemVer:** `MAJOR.MINOR.PATCH`. Arquivo `VERSION` na raiz e `CHANGELOG.md` (formato Keep a Changelog).
- Cada release = **tag Git** `vX.Y.Z` na `main`. Branches: `main` (produção), `develop`, `feature/*`, `hotfix/*`.
- A versão aparece no rodapé do painel da equipe e em `/health` (`{"version":"2.0.0","db":"ok"}`).
- Baseline: o estado atual é marcado como **`v1.0.0-baseline`** antes de qualquer alteração.

### 9.2 Migrations versionadas

- Pasta `migrations/` por módulo; arquivos `YYYYMMDDHHMM_descricao.php` com `up()` e `down()`.
- Tabela `schema_migrations(id, module, migration, batch, applied_at)`.
- Comandos: `php scripts/migrate.php up | down [--batch=N] | status | --pretend`.
- **Regra expand/contract:** nunca remover ou renomear coluna na mesma release que muda o código. Assim o código antigo continua funcionando com o banco novo, e **reverter o código não exige reverter o banco**.
- A fonte de verdade do schema são as migrations (`database/migrations/` e `app/Modules/*/migrations/`). `database/schema.snapshot.sql` é um snapshot somente leitura, gerado por `scripts/schema_snapshot.php`. `schema.sql` não define mais o banco.

### 9.3 Estrutura de deploy com releases

```text
/var/www/prime-support/
├── releases/v1.0.0-baseline/  v2.0.0/  v2.1.0/
├── current -> releases/v2.0.0         # symlink; Nginx aponta para current/public
└── shared/ (.env, storage/uploads, storage/logs, backups)
```

`deploy.sh vX.Y.Z`: backup do banco e dos uploads → baixa a tag em `releases/vX.Y.Z` → liga `shared/` → `migrate.php up` → checa `/health` → só então troca o symlink e recarrega o PHP-FPM → mantém as últimas 5 releases e 14 dias de backups. Se qualquer passo falhar, **não troca o symlink**.

`rollback.sh [vX.Y.Z]`: volta `current` para a release anterior (ou a indicada). Restauração do banco é opcional e manual (`restore.sh <arquivo>`), só se uma migration quebrou dados.

### 9.4 Fluxo seguro de mudança

`feature/* → PR → develop → homologação (e-mails em modo de homologação) → tag → deploy.sh → verificação → (se falhar) rollback.sh`.

## 10. Segurança

- **HTTPS** com domínio próprio (ex.: `suporte.…`), redirecionamento 80→443, HSTS. Acesso por IP cai em 404.
- **Equipe:** `password_hash` (Argon2id/bcrypt); trocar a senha padrão do admin no primeiro acesso; limite de tentativas; recuperação de senha por e-mail; regenerar sessão no login; expiração por inatividade; 2FA como evolução.
- **Externos:** acesso sem senha conforme seção 7.
- **Sessão:** cookies `Secure`, `HttpOnly`, `SameSite=Lax`.
- **CSRF** em todos os POST; **escape de saída** em todas as views; consultas sempre com parâmetros.
- **Upload:** tipo validado pelo conteúdo, lista de permitidos, tamanho limitado, nome aleatório, gravado **fora de `public/`**, entregue por rota autenticada com `Content-Disposition` e `X-Content-Type-Options: nosniff`.
- **Painel da equipe:** rota fora do menu público; opcional restrição por IP/VPN.
- **Auditoria:** quem fez o quê (status, atribuição, mesclagem, RMA, papéis, QR, login) em `audit_log` e `ticket_events`.
- `.env` fora do document root; segredos nunca no repositório nem em documentação.

## 11. Interface e i18n

- Todo texto vem de `lang/*`; chaves como `tickets.status.open`.
- **Datas:** gravar em UTC; exibir `dd/mm/aaaa hh:mm` (pt-BR) ou `MM/DD/YYYY hh:mm AM/PM` (en-US) no fuso do usuário; data relativa nas listas.
- **Telefones** com código do país; **sem Fax** em lugar nenhum.
- O documento oficial do RMA pode ficar em inglês; a **interface** segue o idioma escolhido.
- Área pública (Abrir, Acompanhar) separada da área da equipe; "Acesso da equipe" é um link discreto no rodapé público.
- Botões: **uma ação primária por tela**; ações destrutivas com confirmação e estilo de perigo.
- Acessibilidade: contraste ≥ 4,5:1 para texto e ≥ 3:1 para bordas de campos, foco visível, rótulos associados, `autocomplete` corretos, estados de erro e de lista vazia.
- Responsivo (o QR será usado no celular) e `scroll-padding-top` para cabeçalhos fixos.

## 12. Módulos — requisitos resumidos

### Portal (público)
- **Abrir chamado:** só o essencial (empresa, solicitante, e-mail, telefone, equipamento, categoria, urgência, problema, anexos), campo "Avisar também", consentimento LGPD, anti-spam, aviso de possível duplicidade, pré-preenchimento por QR, passo de confirmação de e-mail.
- **Acompanhar:** solicitação de link por e-mail; após entrar, "Meus chamados" e a visão do chamado com linha do tempo única, barra de progresso, bloco "Próximo passo" (RMA: número, endereço, PDF, código de rastreio) e anexos visíveis.

### Tickets / Dashboard (equipe)
- Indicadores clicáveis: sem responsável, meus chamados, parados há mais de N dias, RMA aguardando, novos, possíveis duplicados.
- Tabela: linha clicável, prioridade, produto, ordenação, paginação, filtros salvos.
- Detalhe em abas: **Conversa · Detalhes · Anexos · Atividade · RMA · Participantes**.
- Atribuição em um único controle (com "Assumir"). "Responder" e "Nota interna" são abas separadas, a nota com cor distinta.
- Ação **Mesclar chamados** e aviso quando houver possível duplicado.
- O campo "Item Number" do detalhe hoje mostra `1`; verificar o mapeamento.

### RMA
- Emissão com pré-visualização, confirmação antes de gerar o número, PDF e envio por e-mail ao participante.
- Reason Code obrigatório; "Replacement Serial" só quando a ação for `Replace`; data de emissão automática; vários itens.
- **Endereço de devolução único: Boca Raton (FL)**, em configuração. Exceção por demanda específica: **endereço alternativo** apenas naquele RMA, com **justificativa obrigatória** e registro no `audit_log`; o padrão volta no RMA seguinte.
- Seção opcional **Remessa** (clientes fora dos EUA): valor declarado, quem paga o frete e observações alfandegárias.
- Etapa **Recebimento/Financeiro** separada (Item Returned, Date Received, Credit Issued/Amount/Date, Transaction Number, Financial Comments), acessível só a quem tem o papel `finance` ou `admin`. O painel mostra a lista "RMAs aguardando recebimento/financeiro" para esses usuários.
- Snapshot dos dados da empresa e do endereço gravado no RMA emitido; numeração gerada de forma atômica.

### Equipment
- Entidade própria, com `public_code` para QR; folha de etiquetas em PDF; busca por série **parcial**; linha do tempo de tickets e RMAs (somente equipe).

### Organizations / Users
- Organização: tipos `prime` (único no sistema; não se cria uma segunda), `distributor`, `end_customer`; criação/edição, desativação (sem apagar; bloqueada com chamados abertos), busca e paginação; contatos por organização (e-mail principal obrigatório para distribuidor).
- Usuários: vários papéis por usuário (`user_roles`), com tela rápida para atribuir/remover `finance`; ativar/desativar, redefinir senha, forçar troca de senha, último acesso. Impedir remover o último admin.

### Notifications
- Eventos com nomes legíveis e traduzidos nos históricos; templates por evento e idioma.
- **Modo de homologação:** e-mails reais redirecionados para a lista de teste, assunto `[TESTE]`, aviso fixo no painel. Cada evento gera um envio por destinatário real, **sem** enviar a mesma mensagem a todos os endereços de teste.
- E-mails de acesso (confirmação, link mágico, convite) são prioritários: enviados sem esperar a fila normal, com limite de frequência, e sem token em log.
- Fila com falhas visíveis e reenvio; investigar as falhas atuais; processamento por cron/systemd timer.
- Destinatário sem e-mail gera aviso, não falha silenciosa.
- A lista de teste fica em configuração, **não no código nem na documentação**.

## 13. Removido ou simplificado

Fax; Account Number, endereço, cidade, estado e CEP no formulário público; suporte a SQLite; botão "Acompanhar" dentro do formulário; "Login" no menu público; visualização do chamado só com protocolo + e-mail; cards "Por distribuidor/Por cliente final"; acordeão "Critérios de cálculo"; atribuição repetida em três pontos; seletor de visibilidade por organização; lista "Eventos" separada do histórico; campos "Office use" na emissão do RMA; endereços de devolução por região; dados fixos de pessoas, endereço e telefone no schema; nomes de tabela alternativos (`attachments/ticket_attachments`, `rmas/rma_records`) — um nome por tabela.

## 14. Roadmap (a arquitetura deve permitir, sem implementar agora)

**Área do laboratório** (login por link mágico listando chamados e equipamentos da organização) · SLA e prazos por prioridade · base de conhecimento · pesquisa de satisfação · e-mail-para-ticket (responder pelo e-mail) · 2FA para a equipe · webhooks/API · relatórios · rastreio por transportadora · mais idiomas.

## 15. Definição de pronto (para qualquer mudança)

- Código dentro de um módulo, textos em `lang/`, sem string fixa.
- Migration com `up()` e `down()` (expand/contract).
- Testes do módulo passando; checklist de QA da área.
- `CHANGELOG.md` e `VERSION` atualizados; tag criada.
- `php scripts/docs.php` regenerado (sem diff indesejado); passo a passo em `docs/RELEASE.md`.
- Backup feito antes do deploy; `rollback.sh` testado na homologação.

## 16. Decisões de negócio confirmadas

| Tema | Decisão |
|---|---|
| Acesso do cliente | Sem conta. E-mail confirmado, QR no equipamento, colegas como participantes, link mágico, aviso de duplicidade e mesclagem de chamados. |
| Visibilidade | O distribuidor vê as mensagens do cliente final; só existem `internal` e `all`. |
| Papel `finance` | Atribuído a um responsável conforme a disponibilidade; combinável com outros papéis; `admin` inclui `finance`. |
| Devolução do RMA | Sempre Boca Raton (FL). Endereço alternativo só por demanda específica, com justificativa e auditoria. |

## 17. Divergências encontradas (código / manifesto × especificação)

Levantamento na geração da documentação (Prompt 15). Não altera regras de negócio aqui — só registra o estado observado.

| Tema | Especificação | Observado nos manifestos / schema |
|---|---|---|
| Nome da tabela de participantes | Texto antigo citava `participants` | Tabela real: `ticket_participants` |
| Colunas de `rate_limits` | `key`, `count`, `window_start` | `rate_key`, `hits`, `window_start`, `window_seconds` |
| Organizações / notificações (matriz §4) | Só `admin` gerencia organizações e notificações | Manifestos: `organizations.manage` e `notifications.manage` incluem `admin` e `agent`; menus usam permissão `staff` |
| Rotas `access/*` | Módulo Access | Também declaradas em `Portal/routes.php` (possível sobrescrita conforme ordem de carga) |
| Defaults em `rma_records` | Dados de pessoas em configuração, não no schema | Snapshot ainda mostra defaults nominais em `processed_by` / `attention_to` (redigidos em `MODELO_DE_DADOS.md`); contrato futuro deve mover para settings |
| Snapshot vs migrations | Snapshot é consulta | `user_roles` existe na migration Users e entra no modelo gerado mesmo se o snapshot estiver atrasado |
| Papel `distributor` | Externos sem conta | Ainda existe papel/login de distribuidor no manifesto do Dashboard (legado do portal do distribuidor) |
| Campo Item Number no detalhe | §12 alerta mapeamento | Continua como ponto de verificação de QA (não revalidado neste prompt) |

Documentos de apoio: `docs/ARQUITETURA.md`, `docs/MODELO_DE_DADOS.md`, `docs/ACESSO_SEM_CONTA.md`, `docs/RELEASE.md`, `docs/MODULOS.md`.
