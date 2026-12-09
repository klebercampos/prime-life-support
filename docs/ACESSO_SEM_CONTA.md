# Acesso sem conta — guia da equipe

Clientes externos **não têm login nem senha**. A identidade é o e-mail confirmado + participação no ticket. Só a equipe Prime entra com usuário e senha.

Este guia resume os fluxos da seção 7 de `docs/ESPECIFICACAO.md` para o dia a dia da equipe.

## 1. Verificação de e-mail (abertura pública)

1. O solicitante preenche o formulário público (empresa, nome, e-mail, telefone, equipamento, problema, “Avisar também”, consentimento).
2. O chamado nasce com status `unverified` e **não aparece** nas listas nem indicadores do painel.
3. O sistema envia e-mail com **link de confirmação** e **código de 6 dígitos** (validade curta; poucas tentativas).
4. Ao confirmar: status `open`, protocolo exibido/enviado, equipe notificada, sessão de participante iniciada.
5. Chamados abertos **pela equipe em nome do cliente** não exigem essa verificação; os participantes recebem convite.

Chamados `unverified` antigos são removidos pela rotina `scripts/purge_unverified.php` (janela configurável, padrão 48 h), com anexos. A rotina só registra contagens.

## 2. QR no equipamento

- Cada equipamento tem um `public_code` aleatório (não derivado da série).
- O adesivo aponta para `/abrir?e=<public_code>` (também `/?route=abrir`).
- A página pré-preenche nome, marca, modelo, item e série. O visitante **edita** se precisar. **Nunca** mostra histórico.
- Código **regenerado** ou **revogado** deixa de resolver na hora.
- A flag `feature.qr_prefill` controla o pré-preenchimento (fora de produção nasce ligada).

## 3. Participantes (“Avisar também” e convites)

- Na abertura, até 10 e-mails de colegas. Cada um vira participante `pending` e só acessa depois de confirmar o próprio link.
- No detalhe do chamado (aba Participantes), a equipe pode adicionar ou remover participantes.
- Remover um participante **encerra as sessões** daquele e-mail naquele contexto.
- Status: `pending` → `active` (após verificação) → `removed`.

## 4. Link mágico (acompanhar)

1. Em “Acompanhar chamado”, o participante informa o e-mail (protocolo opcional).
2. A mensagem na tela é **sempre a mesma**, exista ou não o e-mail — não revelar cadastro.
3. Se houver participação ativa, o sistema envia link de **uso único** (validade curta, tipicamente 30 min).
4. Ao abrir o link, o token vira **sessão de participante** (escopo por e-mail, isolada da sessão da equipe) e a URL deixa de carregar o token.
5. Em “Meus chamados” o participante vê só os tickets em que está `active`.

Não existe abrir o chamado só digitando protocolo + e-mail.

## 5. Possível duplicidade

- Se o equipamento já tem chamado não encerrado, o formulário avisa que existe chamado em aberto.
- Mostra **somente a existência** — sem protocolo, solicitante ou conteúdo.
- Continuar é permitido; o sistema grava `possible_duplicate_of` apontando o chamado aberto mais antigo, para a equipe tratar.

## 6. Mesclagem de chamados

- Ação da equipe no detalhe: escolher o chamado principal e mesclar o duplicado.
- Mensagens, anexos e participantes **migram** para o principal, com `origin_ticket_id` em cada item movido.
- O de origem fica `closed` com `close_reason = merged` e `merged_into_ticket_id`.
- **Nada é apagado.** Admin pode desfazer. Registro no `audit_log` e evento `ticket.merged` (notifica participantes do protocolo que passam a acompanhar).

## 7. Imprimir etiquetas (QR)

No painel, em **Histórico de equipamento** (`/?route=admin/equipment`):

1. Busque a série (busca parcial) ou localize o equipamento.
2. Use a ação de **etiquetas / labels** (POST `admin/equipment/labels`).
3. O PDF é gerado **no servidor** (QR local em PHP — sem serviço externo).
4. Cada etiqueta traz QR + identificação curta do equipamento.
5. O tamanho de etiqueta preferido da equipe pode ser salvo (`admin/equipment/label-size`).
6. Imprima a folha e cole no equipamento. Se o adesivo vazar ou o equipamento for vendido: **revogue** ou **regenere** o código e imprima de novo.

## Segurança rápida (equipe)

- Tokens e códigos: gerados com `random_bytes`, **só hash no banco**, uso único, expiração curta.
- Limite de pedidos de link/código por e-mail e por IP; resposta idêntica ao exceder.
- Não confirme existência de e-mail ou protocolo em atendimento telefônico sem autenticação adequada.
- Histórico do equipamento e notas internas são só da equipe.

## Referências

- Especificação: `docs/ESPECIFICACAO.md` §7
- Segurança operacional: `docs/SEGURANCA.md`
- Arquitetura gerada: `docs/ARQUITETURA.md` (módulos Access, Portal, Equipment, Tickets)
