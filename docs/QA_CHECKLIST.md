# Checklist de QA manual — Prime Life Support Desk

Use em homologação após a suíte automatizada verde. Marque cada item. **Não** use dados reais nem e-mails pessoais.

## XSS

- [ ] Abrir chamado com descrição contendo `<script>alert(1)</script>` — texto escapado, sem execução
- [ ] Mensagem / nota com `"><img src=x onerror=alert(1)>` — escapado na linha do tempo
- [ ] Nome de arquivo malicioso refletido só como texto no detalhe de anexos

## SQL injection

- [ ] Filtros do painel com `' OR 1=1 --` em status, busca e protocolo — sem erro 500 nem vazamento de linhas indevidas
- [ ] Busca de equipamento / série com `%; DROP TABLE` — consulta parametrizada, sem alteração de schema
- [ ] Acompanhar com protocolo `PLS-' OR '1'='1` — resposta genérica

## Upload

- [ ] Enviar `.php` / `.phtml` / `shell.php.jpg` — rejeitado
- [ ] Arquivo ~50 MB — rejeitado por tamanho (limite atual 5 MB)
- [ ] Nome `../../evil.pdf` ou com null byte — rejeitado ou armazenado com nome aleatório fora de `public/`
- [ ] PDF/JPEG válidos dentro do limite — aceitos e baixáveis só autenticado

## Enumeração

- [ ] Protocolos sequenciais inventados no acompanhar — mesma resposta genérica
- [ ] Link mágico / “enviar acesso” para e-mail inexistente vs existente — mesma mensagem
- [ ] Lookup QR com código inválido vs revogado — mesma ausência de dados

## Sessão e acesso

- [ ] Reutilizar link mágico já consumido — falha genérica
- [ ] Acessar `/?route=admin/dashboard` sem login — redireciona para login
- [ ] Participante `pending` não abre o chamado até confirmar e-mail
- [ ] Sessão de participante isolada da sessão da equipe (logout de um não derruba o outro de forma cruzada indevida)

## Concorrência e UI

- [ ] Duplo clique rápido em **Enviar** (abertura / resposta) — um único registro (ou segundo rejeitado com CSRF/idempotência)
- [ ] Dois agentes editando status do mesmo chamado — último grava; histórico registra as mudanças
- [ ] Impressão / PDF do RMA — layout legível, número RMA visível, sem dados de outro chamado

## E-mail

- [ ] Em homologação, assunto com `[TESTE]` e destinatário na lista de teste (não no cliente real)
- [ ] Verificar pasta de spam da caixa de teste (SPF/DKIM/DMARC conforme `docs/EMAIL.md`)
- [ ] E-mails de acesso **não** gravam token/código em claro no histórico da outbox

## RMA / finance

- [ ] Emitir RMA com pré-visualização antes de gravar
- [ ] Registrar recebimento com usuário que tem papel `finance` (ou `admin`)
- [ ] Agente sem `finance` não conclui recebimento indevido

## Idioma e responsivo

- [ ] Alternar pt-BR ↔ en-US — rótulos e datas no formato do idioma
- [ ] Abrir chamado via QR em viewport ~390 px
- [ ] Painel usável em 1280 px com cabeçalho fixo (`scroll-padding-top`)

## Observações do teste

| Data | Ambiente | Executor | Resultado |
|---|---|---|---|
| | homologação / local | | |
