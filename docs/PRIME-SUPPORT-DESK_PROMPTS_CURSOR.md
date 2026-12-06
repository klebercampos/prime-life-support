# Prompts para o Cursor — Prime Life Support Desk (v3)

## Como usar

1. Coloque `PRIME-SUPPORT-DESK_ESPECIFICACAO.md` em `docs/ESPECIFICACAO.md` do repositório. Todos os prompts a referenciam.
2. **Execute na ordem.** Um prompt por conversa nova do Cursor (modo Agent). Os prompts 0 e 1 são obrigatórios antes de qualquer outro.
3. Depois de cada prompt: revise o diff, rode os testes, teste na **homologação**, só então faça o deploy.
4. Se algo quebrar: `scripts/rollback.sh` (criado no prompt 1). Nunca edite direto no servidor.
5. Se o Cursor propuser algo fora do escopo, responda: "Fora do escopo. Faça só o que o prompt pede."
6. Faça cada prompt em uma branch `feature/...` e só faça merge depois de testar. Os prompts 4 e 11 são os de maior risco.

| # | Prompt | Resultado | Risco |
|---|---|---|---|
| 0 | Regras do projeto | `.cursor/rules` | nenhum |
| 1 | Baseline, backup, versões e rollback | rede de segurança | baixo |
| 2 | Sistema de migrations | banco versionado | médio |
| 3 | Segurança | HTTPS, upload, CSRF, auditoria | médio |
| 4 | Modularização (sem mudar comportamento) | estrutura por módulos | alto |
| 5 | Status, rótulos, i18n e datas | sem códigos crus na tela | médio |
| 6 | Acesso sem conta (módulo Access) | e-mail confirmado, link mágico, participantes | médio |
| 7 | Equipamentos e QR | entidade, QR, etiquetas, histórico | médio |
| 8 | Portal público | formulário enxuto, acompanhamento | médio |
| 9 | Painel da equipe | indicadores e tabela | baixo |
| 10 | Detalhe do chamado e mesclagem | abas, resposta/nota, mesclar | médio |
| 11 | RMA | pré-visualização, PDF, financeiro | alto |
| 12 | Notificações | homologação correta, fila, e-mails de acesso | médio |
| 13 | Organizações e usuários | cadastros e papéis | médio |
| 14 | Testes e QA | suíte automatizada | baixo |
| 15 | Documentação gerada | docs sincronizados | baixo |

---

## Prompt 0 — Regras permanentes do projeto

```text
Crie o arquivo .cursor/rules/project.mdc (alwaysApply: true) com as regras abaixo e passe a segui-las em todas as tarefas deste repositório.

CONTEXTO
Sistema de tickets de atendimento ao cliente (Prime Life Support Desk), PHP + MySQL 8 + JS Vanilla, bilíngue pt-BR/en-US. Arquitetura e requisitos em docs/ESPECIFICACAO.md, que é a fonte de verdade. O ticket é a entidade central; RMA é uma ação opcional do ticket. Clientes externos NÃO têm conta nem senha: acessam por e-mail confirmado (link/código). Só a equipe Prime tem login.

REGRAS
1. Antes de alterar qualquer coisa, leia docs/ESPECIFICACAO.md e o código afetado. Faça mudanças pequenas e coesas.
2. Não faça nada fora do escopo pedido. Se achar um problema fora do escopo, liste-o no final em "Observações" sem corrigir.
3. Todo código novo vive dentro de app/Modules/<Modulo>/. Módulos só se comunicam por Service público ou por evento de domínio, nunca por acesso direto às tabelas de outro módulo.
4. Nunca escreva texto fixo em views ou controllers. Use chaves de idioma em lang/pt-BR.php e lang/en-US.php do módulo. Códigos internos (status, papéis, visibilidade) são em inglês e traduzidos na exibição.
5. Toda alteração de banco é uma migration com up() e down(), seguindo expand/contract: nunca remover nem renomear coluna na mesma entrega em que o código muda.
6. Segurança: CSRF em todo POST, escape de saída, PDO com parâmetros, validação de entrada no servidor, permissões checadas no servidor. Tokens e códigos de acesso são gerados com random_bytes, gravados apenas como hash, de uso único e com expiração curta. Nunca registrar senhas, tokens, códigos ou dados pessoais em log.
7. Nunca criar conta, senha ou login para clientes externos.
8. Nenhum segredo, senha, IP ou e-mail pessoal no código, nos testes versionados ou na documentação. Use .env, settings e fixtures fictícias.
9. Cores, fontes e espaçamentos vêm de variáveis CSS (tokens) do arquivo de marca. Não crie cores novas.
10. Datas gravadas em UTC; exibidas no formato do idioma e no fuso do usuário.
11. Ao final de cada tarefa: rodar os testes, atualizar CHANGELOG.md (seção Unreleased) e resumir: o que mudou, arquivos tocados, migrations criadas, como testar e como reverter.
12. Não faça commit nem push sem eu pedir. Não rode comandos destrutivos (DROP, rm -rf, git reset --hard, git push --force).
```

---

## Prompt 1 — Baseline, backup, versionamento e rollback

```text
Objetivo: criar a rede de segurança ANTES de qualquer mudança funcional. Não altere nenhuma funcionalidade do sistema neste prompt.

TAREFAS
1. Versionamento
   - Crie o arquivo VERSION com o conteúdo 1.0.0-baseline.
   - Crie CHANGELOG.md no formato Keep a Changelog, com a seção [1.0.0-baseline] descrevendo o estado atual do sistema (liste os módulos e telas existentes) e a seção [Unreleased] vazia.
   - Instrua-me, em texto e sem executar, a criar a tag git v1.0.0-baseline e a branch develop.
   - Mostre a versão no rodapé do painel da equipe (somente logado) lendo o arquivo VERSION.
2. Health check
   - Rota GET /health que retorna JSON {"version": "...", "db": "ok|fail"}, sem expor dados sensíveis. Só testa a conexão com o banco.
3. Scripts em scripts/ (bash, com set -euo pipefail, mensagens claras e confirmação para ações destrutivas)
   - backup.sh: dump comprimido do MySQL e tar dos uploads em shared/backups/ (ou storage/backups/), com data e versão no nome; mantém os últimos 14 dias.
   - restore.sh <arquivo>: restaura um backup pedindo confirmação explícita e fazendo backup de segurança antes.
   - deploy.sh <tag>: faz backup, baixa a tag para releases/<tag>, liga o diretório shared (.env, uploads, logs), roda o migrate (se existir), checa /health do novo release, troca o symlink current somente se estiver saudável, recarrega php-fpm, mantém as últimas 5 releases. Se qualquer passo falhar, não troca o symlink e informa como proceder.
   - rollback.sh [tag]: aponta current para a release anterior (ou a indicada) e recarrega php-fpm. Não toca no banco.
4. Documente em docs/DEPLOY.md: layout de diretórios no servidor (releases/, current, shared/), como migrar do layout atual (/var/www/prime-life-support com git pull) para o novo SEM downtime, a configuração de Nginx necessária (root em current/public) e o passo a passo de rollback. Escreva comandos para eu executar manualmente; não os execute.

RESTRIÇÕES
- Não altere código de negócio, views, banco ou rotas existentes (exceto /health e o rodapé).
- Os scripts não podem conter senhas; leia credenciais do .env.

CRITÉRIOS DE ACEITE
- backup.sh gera arquivos válidos; restore.sh em ambiente de teste restaura o estado.
- deploy.sh com tag inválida ou /health falho NÃO troca current.
- rollback.sh volta à versão anterior em menos de 5 segundos.
- Nenhuma funcionalidade existente mudou.
```

---

## Prompt 2 — Sistema de migrations

```text
Objetivo: versionar o banco com migrations reversíveis e eliminar o schema.sql como fonte de verdade. Leia docs/ESPECIFICACAO.md seção 9.2.

TAREFAS
1. Crie app/Core/Migrator.php e scripts/migrate.php com os comandos: up, down [--batch=N], status e a opção --pretend (imprime o SQL sem executar).
2. Tabela schema_migrations(id, module, migration, batch, applied_at). Arquivos YYYYMMDDHHMM_descricao.php com classes que implementam up(PDO) e down(PDO). Cada módulo pode ter migrations/ próprias; o Core usa database/migrations/.
3. Gere uma migration inicial "baseline" a partir do schema atual (CREATE TABLE IF NOT EXISTS), marcada como já aplicada quando o banco já existir. Nada pode ser recriado nem apagado em bancos existentes.
4. Remova o suporte a SQLite (código, config e documentação). O banco é somente MySQL 8. Troque ENUMs por VARCHAR + validação na aplicação somente por migrations expand/contract, sem apagar colunas antigas.
5. Crie a tabela settings(key, value, updated_at) para configurações e feature flags, com helper Settings::get/set.
6. Gere database/schema.snapshot.sql (somente leitura, gerado por script) para consulta.

RESTRIÇÕES
- Nenhuma migration pode apagar dados ou colunas.
- down() deve existir e funcionar para toda migration criada (a baseline documenta não ser reversível).

CRITÉRIOS DE ACEITE
- Em banco novo, migrate up cria tudo. Em banco existente, migrate up não altera nada e marca a baseline.
- migrate down desfaz o último lote sem perder dados da baseline.
- Testes cobrindo up/down e idempotência.
```

---

## Prompt 3 — Segurança

```text
Objetivo: corrigir os riscos de segurança da seção 10 de docs/ESPECIFICACAO.md, sem mudar o fluxo funcional visível ao usuário. Faça a auditoria primeiro e me mostre os achados antes de alterar.

TAREFAS
1. Auditoria (somente leitura): senhas, sessão, CSRF, escape de saída, SQL com parâmetros, upload, rotas do painel, enumeração de protocolo, headers, .env e logs. Entregue uma tabela achado/severidade/arquivo/correção proposta e aguarde a minha confirmação.
2. Depois da confirmação, aplique:
   - Sessão: cookies Secure, HttpOnly, SameSite=Lax; regenerar ID no login; expirar por inatividade; logout invalida a sessão.
   - Login da equipe: password_hash (Argon2id ou bcrypt) com rehash das senhas antigas no próximo login, limite de tentativas por IP e por e-mail com atraso progressivo, mensagem de erro genérica, "Esqueci minha senha" com token de uso único e validade curta, e troca obrigatória da senha do admin padrão no primeiro acesso.
   - CSRF token em todos os formulários POST e verificação no servidor.
   - Upload: validar tipo pelo conteúdo (finfo), lista de permitidos (JPG, PNG, GIF, WEBP, PDF; manter 5 arquivos e 5 MB), renomear com nome aleatório, gravar fora de public/, servir por rota autenticada que valida permissão, com Content-Disposition e X-Content-Type-Options: nosniff. Migre os anexos existentes para o novo local sem perder referência.
   - Headers: Content-Security-Policy compatível com os assets atuais, X-Frame-Options, Referrer-Policy, X-Content-Type-Options.
   - Painel: ?route=admin não deve aparecer em links públicos; remova "Login" do menu público e coloque "Acesso da equipe" discreto no rodapé.
   - Escape de saída em todas as views (htmlspecialchars com ENT_QUOTES) e revisão de todo HTML bruto.
   - Tabela audit_log (quem, ação, entidade, resumo antes/depois, IP, data) para: login, falha de login, mudança de status, atribuição, emissão de RMA, mudança de usuário/papel.
   - Criar o RateLimiter em app/Core (tabela rate_limits por chave e janela) para ser reutilizado pelos prompts seguintes.
3. Escreva docs/SEGURANCA.md com o que foi feito e o que depende de infraestrutura que EU preciso fazer (domínio, certificado Let's Encrypt, redirecionamento 80→443, HSTS, bloquear acesso por IP, firewall, backup externo). Não execute nada no servidor.

RESTRIÇÕES
- Não registre senhas nem tokens em log.
- Não quebre links de convite já enviados: mantenha compatibilidade ou migre.
- O acompanhamento público atual continua como está até o Prompt 6; não o reescreva aqui.

CRITÉRIOS DE ACEITE
- Subir .php, arquivo grande ou com extensão dupla é rejeitado.
- POST sem token CSRF é rejeitado.
- Acessar o anexo de outro ticket sem permissão retorna 403/404.
- Testes automatizados para cada item.
```

---

## Prompt 4 — Modularização (refatoração sem mudar comportamento)

```text
Objetivo: reorganizar o código em módulos conforme a seção 8 de docs/ESPECIFICACAO.md, SEM alterar comportamento nem aparência. Use a estratégia "strangler": migre um módulo por vez, mantendo o sistema funcionando a cada passo.

TAREFAS
1. Mapeie o código atual (controllers, models, views, rotas) e proponha o plano de migração módulo a módulo e a ordem sugerida. Módulos desta etapa: Core, Attachments, Organizations, Users, Equipment (lógica atual de produtos), Notifications, Rma, Tickets, Participants, Dashboard, Portal. O módulo Access será criado no Prompt 6. Aguarde a minha confirmação.
2. Implemente o Core: Router (rotas vindas dos manifestos), Container simples de serviços, Events (dispatcher síncrono com listeners por módulo), FeatureFlags (settings), Lang (por módulo) e carregador de módulos que lê module.php.
3. Para cada módulo: module.php (name, version, depends, routes, permissions, menu, events, flag, migrations), routes.php, Controllers/, Services/, Repositories/, Views/, lang/, tests/.
4. Troque chamadas diretas entre módulos por Services públicos e eventos: ticket.created, ticket.status_changed, ticket.assigned, message.created, attachment.added, participant.invited, rma.issued, rma.status_changed. Tickets não pode importar nada de Notifications; Notifications escuta eventos.
5. Menu gerado a partir dos manifestos, filtrado por permissão e feature flag. Módulo desligado = sem menu e sem rotas.
6. Mantenha as URLs atuais funcionando (redirecionamentos se mudarem).
7. Descreva as mensagens de commit sugeridas por módulo (não execute git).

RESTRIÇÕES
- Nenhuma mudança visual, de texto ou de regra de negócio. Bugs encontrados vão para "Observações".
- Nenhuma migration de dados neste prompt.
- Arquivos legados só são removidos após o módulo novo estar com testes passando.

CRITÉRIOS DE ACEITE
- Todos os fluxos atuais (abrir chamado, acompanhar, painel, detalhe, RMA, notificações, organizações, usuários, histórico) funcionam como antes. Escreva testes de regressão (smoke) para cada um ANTES de mover o código.
- Adicionar um módulo de exemplo "Hello", só com module.php e routes.php, faz uma página aparecer no menu sem alterar o Core. Remova o exemplo depois.
- docs/MODULOS.md descreve o contrato e como criar um módulo novo.
```

---

## Prompt 5 — Status, rótulos, i18n e datas

```text
Objetivo: eliminar códigos internos e texto misturado das telas e padronizar status e datas. Leia as seções 5, 6 e 11 de docs/ESPECIFICACAO.md.

TAREFAS
1. Status do ticket: migration (expand) que adiciona status_code com: unverified, open, in_review, in_progress, waiting_customer, resolved, closed, e a coluna close_reason (completed, merged, duplicate, no_response, cancelled). Mapear os dados atuais: Aberto→open, Em Análise→in_review, "Aguardando Envio (RMA)"→in_progress, Concluído→closed com close_reason completed. Manter a coluna antiga até uma release futura, com leitura compatível. Criar TicketStatusMachine com as transições permitidas e registrar evento a cada transição. O status unverified apenas é aceito pela máquina; o fluxo que o usa vem no Prompt 6.
2. Visibilidade de mensagens: apenas dois códigos, internal (somente equipe) e all (equipe + todos os participantes, incluindo distribuidor e cliente final). Migrar ALL_PARTICIPANTS→all e PRIVATE_INTERNAL→internal. Traduzir os rótulos. Não crie níveis por organização.
3. Papéis de participante e tipo de organização (end_customer, distributor, requester, prime): sempre traduzidos na tela. Nunca exibir "Yes/No" em inglês em português; usar Sim/Não.
4. Eventos do histórico ("Ticket opened via prime", "RMA 1002 issued", "Attachment uploaded", "Access invite created"): criar chaves de idioma e exibir texto legível e traduzido nos dois idiomas. Guardar no banco o código do evento + dados estruturados, não a frase pronta. Migrar os eventos antigos por parsing seguro; quando não for possível, exibir como está.
5. Datas: gravar e ler em UTC; exibir dd/mm/aaaa hh:mm em pt-BR e MM/DD/YYYY hh:mm AM/PM em en-US, no fuso do usuário (padrão America/Sao_Paulo para a equipe). Datas relativas ("há 2 h") nas listas, com data completa no title. Helper único Format::date(). Não exibir formato ISO em lugar nenhum.
6. Telefones: exibir formatados e aceitar código do país.
7. Remover o campo Fax de formulários, views e RMA (manter a coluna no banco, sem uso, para reversão).
8. Varredura de strings fixas nas views: todas passam para lang/. Entregue um relatório do que foi movido.

RESTRIÇÕES
- Não mude layout nem fluxos. Não apague colunas.

CRITÉRIOS DE ACEITE
- Nenhuma tela mostra: ALL_PARTICIPANTS, PRIVATE_INTERNAL, end_customer, "Yes", "Ticket opened", "issued" ou datas ISO.
- Trocar idioma traduz status, eventos, papéis e datas.
- Testes da máquina de estados, do formatador de datas e da migração de status.
```

---

## Prompt 6 — Acesso sem conta (módulo Access)

```text
Objetivo: permitir que clientes externos abram e acompanhem chamados SEM conta, com e-mail confirmado, vários participantes por ticket e link mágico. Leia a seção 7 de docs/ESPECIFICACAO.md por inteiro. Crie o módulo app/Modules/Access/ (backend, Services, rotas mínimas e e-mails). A interface final do portal é o Prompt 8; aqui entregue apenas telas mínimas funcionais para testar.

TAREFAS
1. Migration (expand, com down): participants + email, name, status (pending, active, removed), verified_at; tickets + verified_at, urgency, category, possible_duplicate_of, merged_into_ticket_id; tabelas access_tokens, email_verifications e (se ainda não existir) rate_limits conforme a seção 7.2. Não apagar colunas.
2. Verificação de e-mail na abertura:
   - Criar o ticket com status unverified (invisível nas listas e indicadores da equipe, sem notificação interna).
   - Disparar o evento ticket.verification_requested; o módulo Notifications envia e-mail com link de confirmação e código de 6 dígitos (validade 24 h, 5 tentativas por código).
   - Ao confirmar (link ou código): status open, verified_at preenchido, disparar ticket.verified e ticket.created (somente agora a equipe é notificada), exibir o protocolo e iniciar a sessão de participante.
   - Reenvio com intervalo mínimo (cooldown) e limite por hora.
   - scripts/purge_unverified.php: remove chamados unverified com mais de 48 h, incluindo anexos, registrando em log sem dados pessoais; documentar o cron.
   - Chamados abertos pela equipe em nome do cliente pulam a verificação e geram convite aos participantes.
3. Participantes por e-mail ("Avisar também"): até 10 por ticket; cada e-mail vira participante pending e recebe e-mail de confirmação; só passa a active depois de confirmar. Eventos participant.invited e participant.verified. Equipe também pode adicionar e remover participantes. Remover um participante encerra suas sessões.
4. Link mágico para acompanhar:
   - Serviço MagicLinkService: pedido com e-mail (protocolo opcional); a resposta é SEMPRE a mesma, exista ou não o e-mail; evento access.link_requested.
   - Token com random_bytes (≥ 256 bits), só o hash no banco, uso único, validade de 30 minutos; limite de 5 pedidos por hora por e-mail e por IP.
   - A rota que recebe o token o troca por sessão e redireciona sem o token na URL, com Referrer-Policy: no-referrer; nunca registrar o token em log.
   - Sessão de participante (12 h) isolada da sessão da equipe, escopo por e-mail: lista e abre apenas chamados em que o e-mail é participante active.
   - Remover a visualização de chamado por "protocolo + e-mail" digitados; esse par passa apenas a identificar qual chamado abrir DEPOIS do login por link.
5. Permissões do participante (middleware): ver mensagens com visibilidade all, anexos do ticket, enviar mensagens e anexos, ver o próprio RMA. Nunca ver notas internas nem eventos internos.
6. Compatibilidade: os convites de acesso existentes e seus links continuam válidos até a expiração; migre-os para o novo modelo sem invalidar.
7. Configuração em settings: validade dos tokens, limites, N de dias para reabrir, tempo de purga. Chaves de idioma pt-BR e en-US para todas as mensagens e assuntos de e-mail do módulo.

RESTRIÇÕES
- NUNCA criar conta, senha ou login para clientes externos.
- Não exibir se um e-mail ou protocolo existe, em nenhuma resposta ou mensagem de erro.
- Não construir o formulário final do portal (Prompt 8) nem o gerador de QR (Prompt 7).
- Usar o RateLimiter do Core. E-mails saem apenas pelo módulo Notifications (via evento).

CRITÉRIOS DE ACEITE
- Chamado sem confirmar o e-mail não aparece para a equipe e é removido após 48 h.
- Token usado duas vezes ou expirado é rejeitado, com a mesma mensagem genérica.
- Participante pending não acessa nada até confirmar.
- Participante nunca recebe nota interna, por tela ou por e-mail.
- Testes automatizados: verificação, código com tentativas, expiração, uso único, rate limit, resposta idêntica, isolamento de sessão, purga e compatibilidade com convites antigos.
```

---

## Prompt 7 — Equipamentos e QR

```text
Objetivo: transformar equipamento em entidade própria, com QR code por equipamento para abertura rápida de chamado, aviso de duplicidade e histórico para a equipe. Módulo Equipment. Leia as seções 7.1 (B e E), 7.2 e 12 de docs/ESPECIFICACAO.md.

TAREFAS
1. Migration (expand, com down) criando equipment: id, serial_number, model, item_number, product_name, brand, purchase_date, purchase_origin, organization_id (nullable), public_code (único), public_code_revoked_at. Carregar os dados a partir dos produtos/chamados existentes, sem apagar colunas atuais, e ligar tickets e RMAs ao equipamento. Tratar números de série repetidos ou ausentes sem perder dados e listar conflitos em um relatório.
2. public_code: ≥ 12 caracteres aleatórios URL-safe, NÃO derivado do número de série. Gerar para todos os equipamentos. Ações da equipe (admin e agent): regenerar e revogar; tudo no audit_log.
3. Service público EquipmentPublic::lookup(code) que devolve SOMENTE campos não sensíveis (nome do produto, marca, modelo, item number, série) e nunca histórico, organização ou chamados. Code inválido ou revogado devolve resposta genérica.
4. Rota pública /abrir?e=<public_code>: entrega os dados do equipamento ao formulário do portal (a tela é feita no Prompt 8; aqui entregue a rota e uma tela mínima). Limite de requisições por IP.
5. Service EquipmentDuplicates::hasOpenTicket(equipmentId) que devolve apenas existência e quantidade de chamados não encerrados, nunca protocolo, solicitante ou conteúdo. Ao criar um chamado, gravar possible_duplicate_of quando houver chamado aberto do mesmo equipamento.
6. Etiquetas: gerar PDF com folha de etiquetas (QR + nome do equipamento + código curto) para um ou vários equipamentos, usando biblioteca PHP local de QR code (nenhum serviço externo). Tamanho de etiqueta configurável (padrão adequado para impressora comum).
7. Histórico de equipamento (somente equipe): busca por série PARCIAL com sugestões ("123456" encontra "BY-123456789"), linha do tempo unificada de chamados e RMAs com links, rótulos traduzidos (nada de "Replace · issued" em inglês), datas padronizadas e estado atual (ex.: RMA em trânsito). Vincular o equipamento a uma organização cadastrada, manualmente pela equipe.
8. Feature flag feature.qr_prefill em settings (ligada por padrão na homologação).

RESTRIÇÕES
- Nunca enviar número de série nem dados do equipamento para serviços externos (inclusive geradores de QR online).
- Visitante anônimo jamais vê histórico, protocolo ou solicitante de outro chamado.
- Não vincular organização automaticamente pelo domínio do e-mail.

CRITÉRIOS DE ACEITE
- Escanear um QR abre o formulário com o equipamento preenchido, sem exibir histórico.
- Um código revogado ou regenerado deixa de funcionar imediatamente.
- Buscar parte da série encontra o equipamento.
- Testes de lookup, revogação, duplicidade (somente existência), etiquetas em PDF e migração de dados.
```

---

## Prompt 8 — Portal público (abrir e acompanhar chamado)

```text
Objetivo: formulário público enxuto e acompanhamento por link mágico. Trabalhe somente no módulo Portal, usando os Services dos módulos Access e Equipment (Prompts 6 e 7). Leia as seções 7, 11 e 12 (Portal) de docs/ESPECIFICACAO.md.

ABRIR CHAMADO
1. Eyebrow "SUPORTE TÉCNICO" no lugar de "SUPORTE & RMA".
2. Campos: Empresa/Instituição, Nome do solicitante, E-mail, Telefone (com país), Equipamento (nome do produto, marca, modelo, Item Number, número de série, data da compra, origem da compra), Categoria do problema, Urgência (baixa, normal, alta), Descrição, Anexos e "Avisar também (e-mails de colegas)" (até 10). REMOVER do formulário público: endereço, cidade, estado, CEP, Fax e Account Number. Obrigatórios com asterisco; validação no cliente e no servidor, mensagens claras e foco no primeiro erro.
3. Trocar "Canal de abertura" por "Estou abrindo este chamado como", com Cliente final ou Distribuidor.
4. Três passos com indicador de progresso (Contato, Equipamento, Problema), preservando os dados ao voltar.
5. Pré-preenchimento por QR: ao abrir /abrir?e=<código>, os campos do equipamento já vêm preenchidos (editáveis), sem mostrar histórico.
6. Aviso de duplicidade: ao informar o equipamento, se EquipmentDuplicates indicar chamado aberto, mostrar "Já existe um chamado em aberto para este equipamento. Deseja continuar?" SEM protocolo, solicitante ou conteúdo, com botões Continuar e Voltar.
7. Remover o botão "Acompanhar Chamado" ao lado de "Enviar".
8. Consentimento de privacidade (checkbox com link para a política) e anti-spam (honeypot, tempo mínimo de preenchimento e limite por IP). Evitar duplo envio (botão desabilitado e token de idempotência).
9. Após enviar: tela "Confirme seu e-mail" com campo para o código de 6 dígitos, instrução de que enviamos um link, botão "Reenviar" com cooldown e a explicação de que o chamado só entra na fila depois da confirmação. Após confirmar: tela com o protocolo grande, botão "Copiar" e próximo passo; o solicitante já fica logado como participante.
10. Idioma: nenhum rótulo misturado (traduzir Account Number, Item Number, CEP/Zip). Rótulos técnicos em inglês ficam apenas no documento do RMA.

ACOMPANHAR CHAMADO
11. Tela de entrada: campo de e-mail (protocolo opcional) e botão "Enviar link de acesso". Mensagem sempre igual: "Se o e-mail estiver cadastrado, enviamos um link de acesso." Nunca revelar se existe.
12. Depois de entrar pelo link: página "Meus chamados" (somente chamados em que o e-mail é participante) e a visão do chamado.
13. Visão do chamado: linha do tempo única juntando mensagens e eventos (somente os visíveis ao participante), com texto legível e traduzido; barra de progresso do status (Aberto → Em análise → Em atendimento → Resolvido); descrição do problema uma única vez, como primeira mensagem, com o rótulo "Descrição do problema".
14. Bloco "Próximo passo": quando houver RMA emitido, mostrar número do RMA, endereço de envio, botão para baixar o PDF e campo opcional para o código de rastreio; nos demais status, texto orientativo.
15. Exibir os anexos enviados, com miniatura quando for imagem. Formulário de nova mensagem com a mesma validação de anexos da abertura.
16. Participantes: mostrar quem acompanha o chamado e permitir que participantes ativos convidem mais colegas por e-mail (até o limite de 10), respeitando a confirmação por link.

RESTRIÇÕES
- Não mudar regras de Tickets, Access, Equipment ou RMA; use os Services públicos.
- Nenhum dado de RMA ou endereço é exigido do cliente na abertura.
- Layout responsivo (uso no celular via QR) e acessível (contraste, foco, labels, autocomplete).

CRITÉRIOS DE ACEITE
- Abrir um chamado pelo celular, via QR, em menos de 1 minuto.
- O chamado só aparece para a equipe depois da confirmação do e-mail.
- Notas internas e eventos internos nunca aparecem para o participante.
- Não existe tela que mostre um chamado apenas com protocolo + e-mail digitados.
- Testes de validação, anti-spam, duplo envio, aviso de duplicidade sem vazamento, visibilidade e fluxo completo (abrir → confirmar → acompanhar).
```

---

## Prompt 9 — Painel da equipe

```text
Objetivo: tornar o painel operacional. Módulo Dashboard (e consultas de Tickets). Leia a seção 12 de docs/ESPECIFICACAO.md.

TAREFAS
1. Cabeçalho da equipe: separar a navegação da equipe da pública, em uma barra única e compacta (menor que a atual) com Painel, Histórico de equipamento, Organizações, Notificações, Usuários (filtrado por permissão). "Abrir chamado" e "Acompanhar chamado" ficam em um menu "Portal público". Idioma e "Sair" ficam em um menu do usuário, com "Sair" visualmente distinto dos botões de idioma.
2. Substituir os cards "Por distribuidor" e "Por cliente final" e o acordeão "Critérios de cálculo" por indicadores acionáveis e clicáveis, cada um aplicando o filtro correspondente: Sem responsável, Meus chamados, Parados há mais de N dias (N em settings, padrão 7), Com RMA aguardando, Novos, Possíveis duplicados. Tooltip explicando o critério de cada um. Para admin, um contador discreto "Aguardando confirmação de e-mail" (sem listar dados).
3. Chamados com status unverified NUNCA aparecem em listas, buscas ou indicadores da equipe.
4. Lista "RMAs aguardando recebimento/financeiro", visível para quem tem o papel finance ou admin.
5. Filtros: Busca (protocolo, empresa, e-mail, série, nº do RMA), Status, Técnico, Distribuidor, Cliente final, Urgência e Parados há mais de (chips 3, 7, 14 dias, vazio por padrão). Permitir salvar o filtro como visão pessoal; manter o filtro na URL.
6. Tabela: linha inteira clicável; colunas Protocolo (selo NOVO), Empresa/Solicitante, Produto, Série, Status + selo de RMA quando existir, Urgência, Responsável, Atualizado (data relativa); ordenação por colunas; paginação de 25; estado vazio com mensagem e botão "Limpar filtros".
7. O selo "Novos tickets" do topo é clicável e leva à lista filtrada.
8. Datas e rótulos conforme o Prompt 5.

RESTRIÇÕES
- Consultas paginadas e com índices (migration de índices se necessário, sem apagar nada).
- Sem texto fixo e sem cores novas.

CRITÉRIOS DE ACEITE
- Com 5.000 tickets de teste, a listagem responde em menos de 500 ms.
- Cada indicador mostra a mesma contagem que a lista filtrada.
- Navegação por teclado funciona na tabela.
- Testes de filtros, ordenação, paginação, permissões e exclusão de chamados unverified.
```

---

## Prompt 10 — Detalhe do chamado e mesclagem

```text
Objetivo: reorganizar o detalhe do chamado, reduzir o risco de enviar nota interna ao cliente e permitir mesclar chamados duplicados. Módulos Tickets e Participants. Leia as seções 6, 7.1 (F) e 12 de docs/ESPECIFICACAO.md.

TAREFAS
1. Layout em abas: Conversa, Detalhes, Anexos, Atividade, RMA, Participantes. Cabeçalho fixo com protocolo (botão copiar), status (selo), responsável, urgência e ações principais (Alterar status, Gerar RMA quando permitido, Mesclar).
2. Corrigir o campo "Item Number", que hoje mostra "1" (provável confusão com quantidade). Investigue, corrija e relate a causa. O rótulo é "Descrição do problema".
3. Atribuição: um único controle "Responsável" com botão "Assumir" como atalho. Remover os controles repetidos.
4. Editor com duas abas, Responder e Nota interna.
   - Responder: sem seletor de visibilidade (a resposta vai para todos os participantes, inclusive o distribuidor, que vê as mensagens do cliente final) e uma linha "Será enviado para: ..." listando os destinatários reais ANTES de enviar.
   - Nota interna: fundo amarelo, aviso "Visível apenas para a equipe Prime", botão "Salvar nota"; nunca gera e-mail.
5. Renomear o card "Responder ao cliente" para "Responder".
6. Aba Atividade: linha do tempo única com eventos traduzidos (status, atribuição, RMA, anexos, convites, mesclagem). Aba Conversa: somente mensagens.
7. Aba Anexos: miniaturas, nome, tamanho, quem enviou, data; visualização sem baixar; download por rota autenticada.
8. Aba Participantes: lista com papel, organização e situação (pendente de confirmação ou ativo); adicionar participante por e-mail, reenviar convite e remover (com confirmação e estilo de perigo); convites recolhidos por padrão.
9. Alterar status pela máquina de estados (somente transições válidas) com comentário opcional; ao escolher "Resolvido", sugerir mensagem ao participante.
10. Aviso no topo da página quando o chamado tiver possible_duplicate_of, com link para o outro chamado e botão "Mesclar".
11. Mesclar chamados (admin e agent): escolher o chamado principal; mover mensagens, anexos e participantes para ele, preservando origin_ticket_id em cada item movido; o chamado de origem fica closed com close_reason merged e merged_into_ticket_id; evento ticket.merged e registro no audit_log. NADA é apagado. Permitir "Desfazer mesclagem" para admin, devolvendo os itens ao chamado de origem. Avisar os participantes do chamado de origem, por e-mail, de qual protocolo passam a acompanhar (via evento).
12. Mensagens de sucesso e erro em aviso no topo.

RESTRIÇÕES
- A regra de visibilidade é a da seção 6 (internal e all). Se o código atual divergir, ajuste-o e liste o que mudou em "Observações".
- Nenhum texto técnico (all, internal, end_customer etc.) na tela.

CRITÉRIOS DE ACEITE
- É impossível enviar nota interna como resposta por um clique; nota interna nunca gera e-mail.
- A lista "Será enviado para" coincide com quem recebe a notificação.
- Mesclar e desfazer preservam todos os dados, e o chamado de origem continua consultável.
- Testes de permissões, transições, mesclagem, desfazer e visibilidade.
```

---

## Prompt 11 — RMA

```text
Objetivo: tornar o RMA uma ação opcional do ticket, com ciclo de vida próprio. Módulo Rma. Leia as seções 5.2 e 12 (RMA) de docs/ESPECIFICACAO.md. O sistema já emite RMA com vários itens e snapshot de dados da empresa; preserve isso.

TAREFAS
1. Ciclo de vida: migration (expand) com rma.status: draft, issued, in_transit, received, completed, cancelled. RMAs já emitidos viram issued. Eventos rma.issued e rma.status_changed.
2. Emissão (tela "Gerar RMA"):
   - Remover "FOR OFFICE USE ONLY" e "Financial Comments" da emissão.
   - Reason Code obrigatório (sem valor padrão "—"); "Credit, Replace or Repair" obrigatório; "Replacement Serial" visível somente para a ação Replace.
   - Data de emissão automática e não editável (alterações administrativas ficam no audit_log).
   - "Attention" e telefone de contato vêm de settings, com código do país; sem pessoas fixas no código ou no schema.
   - Rótulo de organização traduzido (sem "(end_customer)").
   - "Comments / Special Instructions" NÃO vem preenchido com texto interno do chamado; começa vazio ou com modelo neutro. Garantir que nenhuma nota interna entre no documento.
3. Endereço de devolução único (Boca Raton, FL) vindo de settings; nada fixo no código. Permitir, por demanda específica, um endereço alternativo SOMENTE naquele RMA: exige justificativa obrigatória, fica no audit_log e no snapshot do RMA, e o padrão volta no RMA seguinte. Não criar endereços por região. Incluir seção opcional "Remessa" (valor declarado, quem paga o frete, observações alfandegárias) para clientes fora dos EUA.
4. Pré-visualização do documento antes de emitir, com "Editar" e "Confirmar e emitir". Numeração do RMA gerada de forma atômica (transação com lock ou tabela de sequência).
5. Após emitir: gerar PDF (layout REV-01 existente, com logotipo e cabeçalho), permitir download, enviar por e-mail aos participantes (evento rma.issued tratado por Notifications) e registrar no histórico. O documento oficial pode permanecer em inglês; a interface segue o idioma escolhido.
6. Etapa "Recebimento / Financeiro" no RMA emitido, separada e acessível por permissão (rma.finance), não por pessoa: quem tem o papel finance (atribuído pelo admin conforme a disponibilidade) ou admin. Campos: Item Returned, Date Received, Credit Issued, Credit Amount, Credit Date Issued, Issued By, Transaction Number, Financial Comments. Atualiza o status (received, completed). Tudo no audit_log. A lista "RMAs aguardando recebimento/financeiro" aparece no painel (Prompt 9).
7. Aba RMA do detalhe do chamado: RMAs do ticket, status, PDF e ações permitidas. "Gerar RMA" desabilitado com explicação quando a permissão ou o status não permitir.
8. Participante: vê número do RMA, endereço, PDF e campo de código de rastreio (apenas campo, sem integração com transportadora).

RESTRIÇÕES
- Emitir RMA não encerra nem altera o status do ticket (mantenha o aviso existente).
- Não apagar colunas antigas. RMAs já emitidos devem abrir e imprimir idênticos (teste com snapshots).
- Sem dados pessoais fixos no código.

CRITÉRIOS DE ACEITE
- Dois usuários emitindo RMA ao mesmo tempo nunca recebem o mesmo número (teste de concorrência).
- PDF e impressão dos RMAs antigos (1001, 1002) permanecem iguais.
- Usuário sem o papel finance (ou admin) não vê nem edita a etapa financeira; ao receber o papel, passa a ver sem novo deploy.
- Endereço alternativo sem justificativa é rejeitado; com justificativa, aparece no PDF e no audit_log.
- Testes de validação, numeração, permissões e renderização do documento.
```

---

## Prompt 12 — Notificações

```text
Objetivo: corrigir e organizar as notificações por e-mail. Módulo Notifications. Leia a seção 12 (Notifications) de docs/ESPECIFICACAO.md. Comece investigando e me mostre os achados antes de corrigir.

INVESTIGAÇÃO (somente leitura)
- Por que existem 4 envios com falha na fila? Liste a causa de cada um.
- Por que o campo "Original" mostra admin@... em vez do destinatário real? Verifique se o destinatário original se perde no modo de homologação.
- Por que cada evento gera 3 e-mails de teste (um por endereço da lista de teste)? Confirme a lógica atual.
Aguarde minha confirmação e então implemente:

TAREFAS
1. Modo de homologação: manter e corrigir. Cada destinatário real de um evento gera UM envio, redirecionado conforme a regra: uma única mensagem de teste por evento enviada à lista de teste. Registrar sempre o destinatário original. Assunto com prefixo [TESTE] e aviso no corpo informando para quem seria enviado em produção. Aviso fixo no topo do painel enquanto estiver ativo.
2. A lista de teste fica em settings (não no código nem na documentação) e aparece com e-mails mascarados na tela.
3. Escutar os eventos de domínio: ticket.verification_requested, ticket.created, ticket.verified, ticket.status_changed, ticket.assigned, ticket.merged, message.created, participant.invited, participant.verified, access.link_requested, rma.issued, rma.status_changed. Notifications é o único módulo que envia e-mail.
4. Templates por evento e por idioma, em arquivos do módulo. Regras de destinatário por evento: nota interna nunca gera e-mail para externos; resposta (visibilidade all) vai para todos os participantes ativos; participantes pendentes recebem apenas o e-mail de confirmação.
5. E-mails de acesso (confirmação de e-mail, link mágico, convite de participante) são prioritários: enviados imediatamente, fora da fila normal, com limite de frequência. Nunca gravar token ou código no log nem no histórico exibido (mostrar "link de acesso" sem o valor). Em homologação esses e-mails também seguem para a lista de teste.
6. Destinatário sem e-mail (ex.: distribuidor sem e-mail cadastrado): registrar como "ignorado: sem e-mail" e exibir aviso no painel, nunca falha silenciosa.
7. Fila: tentativas com backoff, status pending/sent/failed/skipped, motivo legível da falha, reenvio por item e em lote, filtros por status, evento e data, paginação. Nomes de evento traduzidos ("Nova mensagem no chamado" em vez de ticket_message).
8. Processamento automático por systemd timer ou cron (documentar scripts/process_notifications.php); manter o botão "Processar fila agora".
9. SMTP autenticado com TLS e docs/EMAIL.md com as instruções de SPF/DKIM/DMARC e um teste de entrega para eu configurar no domínio.

RESTRIÇÕES
- Nunca enviar para clientes reais enquanto a homologação estiver ativa.
- Não registrar o corpo completo de e-mails com dados pessoais em logs de texto.

CRITÉRIOS DE ACEITE
- Cada evento gera exatamente os envios previstos (teste automatizado por evento e por tipo de participante).
- Em homologação, nenhum e-mail sai para endereço fora da lista de teste.
- Falhas aparecem com motivo e podem ser reenviadas.
- Nenhum token ou código aparece em log, fila ou tela.
```

---

## Prompt 13 — Organizações e usuários

```text
Objetivo: completar os cadastros de apoio. Módulos Organizations e Users. Leia a seção 12 de docs/ESPECIFICACAO.md.

ORGANIZAÇÕES
1. Tipos: prime (único; não pode ser criado nem excluído), distributor, end_customer. Usar a mesma ordem e os mesmos rótulos no filtro e no formulário (hoje divergem). Traduzir "Ativo": Sim/Não.
2. Criar e editar em tela própria (modal ou página), não em formulário solto acima da lista. Desativar em vez de apagar; bloquear a desativação se houver tickets abertos, com aviso claro. Busca por nome, filtro por tipo e status, paginação.
3. Contatos por organização (nome, e-mail, telefone, função); e-mail principal obrigatório para distribuidores que recebem notificações.
4. Vínculo manual de organização a chamados e participantes pela equipe (não automático por domínio de e-mail).
5. Account Number permanece como campo da organização.

USUÁRIOS (EQUIPE)
6. Papéis admin, agent e finance combináveis (um usuário pode ter vários, via tabela user_roles criada por migration expand a partir do papel atual). Tela rápida para o admin atribuir ou remover o papel finance de qualquer usuário a qualquer momento, com audit_log. Ativar/desativar, redefinir senha por e-mail, último acesso, forçar troca de senha, sem apagar usuário com histórico. Impedir remover o último admin.

NAVEGAÇÃO
7. Aplicar o cabeçalho do Prompt 9 em todas as telas da equipe, incluindo o botão "Voltar" visível (cabeçalho fixo com scroll-padding-top).

RESTRIÇÕES
- Não apagar dados. Mudanças de papéis geram audit_log.
- Permissões verificadas no servidor.

CRITÉRIOS DE ACEITE
- Impossível criar uma segunda organização "prime".
- Atribuir o papel finance a outro usuário libera a etapa financeira do RMA sem novo deploy.
- Testes de permissões, desativação, último admin e múltiplos papéis.
```

---

## Prompt 14 — Testes e QA

```text
Objetivo: criar a suíte automatizada e o checklist de QA cobrindo os módulos.

TAREFAS
1. Configure PHPUnit (unidade e integração com MySQL de teste isolado e migrations aplicadas) e testes de ponta a ponta com Playwright (contra a homologação ou servidor local), com instruções em docs/TESTES.md.
2. Cobertura mínima por módulo: máquina de estados do ticket, visibilidade de mensagens e destinatários, upload (tipos e limites), CSRF, login da equipe e limite de tentativas, permissões por papel (incluindo papéis combináveis), numeração de RMA (concorrência), migrations up/down, notificações em modo de homologação, formatação de datas e idiomas.
3. Acesso sem conta: verificação de e-mail (link e código, tentativas, expiração, uso único), purga de chamados não confirmados, link mágico (resposta idêntica para e-mail existente e inexistente, rate limit, isolamento da sessão de participante), participantes pendentes sem acesso, ausência de token em logs.
4. QR e equipamentos: lookup que não vaza histórico, código revogado/regenerado, aviso de duplicidade somente com existência, etiquetas em PDF, busca parcial de série.
5. Mesclagem: mover, preservar origin_ticket_id, fechar origem com merged e desfazer.
6. Testes E2E: abrir chamado completo (3 passos) com anexo e colega; confirmar e-mail; acompanhar por link; login da equipe; assumir; responder; nota interna; alterar status; mesclar; emitir RMA com pré-visualização; registrar recebimento como finance; trocar de idioma; layout em 390 px e 1280 px; abrir chamado via QR no celular.
7. Acessibilidade automatizada (axe) nas telas principais.
8. Checklist manual em docs/QA_CHECKLIST.md: XSS (<script>, onerror), SQL injection em filtros e busca, upload .php/arquivos de 50 MB/nomes maliciosos, enumeração de protocolo e de e-mails, reuso de link mágico, acesso ao painel sem login, duplo clique em Enviar, edição simultânea, impressão do RMA, e-mail em caixa de spam.
9. Pipeline simples (GitHub Actions) que roda os testes a cada PR e bloqueia o merge se falharem.
10. Dados de teste: fixtures fictícias; nunca dados reais nem e-mails pessoais.

CRITÉRIOS DE ACEITE
- Os testes rodam com um comando e passam do zero.
- O pipeline falha quando um teste falha.
```

---

## Prompt 15 — Documentação gerada e mantida

```text
Objetivo: manter a documentação sincronizada com o código.

TAREFAS
1. Gere docs/ARQUITETURA.md a partir dos manifestos dos módulos (nome, versão, dependências, rotas, permissões, eventos emitidos e escutados, migrations).
2. Gere docs/MODELO_DE_DADOS.md a partir das migrations/schema (tabelas, colunas, chaves, índices, relações), sem senhas nem dados reais.
3. Atualize docs/ESPECIFICACAO.md onde o comportamento mudou e liste divergências encontradas.
4. Crie scripts/docs.php que regenera os arquivos gerados; incluir o comando no checklist de release.
5. Crie docs/RELEASE.md com o passo a passo: atualizar VERSION e CHANGELOG, rodar testes, criar a tag, deploy.sh, verificação (/health e smoke tests) e rollback.sh.
6. Crie docs/ACESSO_SEM_CONTA.md explicando para a equipe os fluxos de verificação de e-mail, QR, participantes, link mágico, duplicidade e mesclagem, e como imprimir etiquetas.
7. Remova do repositório qualquer senha, IP de servidor, e-mail pessoal ou credencial em documentação ou exemplos; use placeholders.

CRITÉRIOS DE ACEITE
- Rodar scripts/docs.php sem alterações de código não gera diffs.
- Um desenvolvedor novo consegue criar um módulo seguindo docs/MODULOS.md.
```
