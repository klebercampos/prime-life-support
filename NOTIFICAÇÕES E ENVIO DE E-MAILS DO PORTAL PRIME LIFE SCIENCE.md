# IMPLEMENTAÇÃO — NOTIFICAÇÕES E ENVIO DE E-MAILS DO PORTAL PRIME LIFE SCIENCE

## Objetivo

Implementar no sistema Prime Life Science Support & RMA Portal uma funcionalidade de notificações automáticas por e-mail, integrada ao fluxo de abertura, atribuição, atendimento, comunicação e encerramento dos chamados.

O sistema já está implementado e em funcionamento. Esta atividade deve ser tratada como uma evolução incremental, preservando todas as funcionalidades existentes.

## 1. Antes de implementar

Faça uma auditoria da implementação atual e identifique:

- Como os chamados são criados e armazenados.
- Como os usuários internos são cadastrados e autenticados.
- Como funciona a atribuição de chamados.
- Como são cadastrados os participantes externos.
- Como funcionam as mensagens e o histórico.
- Como são controladas as permissões e a visibilidade das mensagens.
- Se já existe alguma rotina de envio de e-mail.
- Se existe configuração SMTP ou serviço de e-mail disponível.

Não presuma que os recursos já estejam implementados. Documente o que existe e o que precisa ser desenvolvido.

Não altere arquivos antes de apresentar essa análise.

## 2. Abertura de chamado

Quando um distribuidor ou cliente abrir um chamado:

1. O sistema deve registrar o chamado normalmente.
2. Deve gerar ou preservar o protocolo existente.
3. Deve enviar uma confirmação ao solicitante.
4. Deve notificar os usuários internos autorizados a atender chamados.
5. O chamado deve aparecer na fila de novos chamados, caso ainda não tenha responsável.

A notificação interna deve conter protocolo, empresa solicitante, assunto, data de abertura e link para acessar o chamado.

## 3. Atribuição de responsável

Implementar duas possibilidades:

**A. Atribuição pelo administrador**
- O administrador seleciona um usuário interno.
- O sistema registra a atribuição no histórico.
- O usuário selecionado recebe um e-mail informando que o chamado foi atribuído a ele.

**B. Assumir chamado**
- Um usuário interno autorizado pode assumir um chamado sem responsável.
- O sistema deve impedir que dois usuários assumam simultaneamente o mesmo chamado.
- Registrar usuário, data e hora.
- Enviar confirmação ao responsável.

A atribuição não deve enviar automaticamente notificações externas desnecessárias.

## 4. Atendimento e comunicação

Durante o atendimento, o sistema deve enviar notificações por e-mail quando ocorrerem eventos relevantes:

- Nova mensagem.
- Alteração de status.
- Solicitação de informações.
- Inclusão de anexo com visibilidade externa.
- Transferência de responsabilidade, para os usuários internos pertinentes.
- Conclusão ou cancelamento do chamado.

Os destinatários devem ser definidos de acordo com os participantes efetivos do chamado e a visibilidade de cada informação.

Respeitar rigorosamente as permissões já existentes.

Mensagens e anexos classificados como internos nunca podem ser enviados a distribuidores ou clientes finais.

Não enviar notificações duplicadas ao mesmo destinatário para o mesmo evento.

## 5. Encerramento

Quando o chamado for concluído ou cancelado:

- Enviar notificação aos participantes externos autorizados.
- Notificar os responsáveis internos pertinentes.
- Registrar a data e o responsável pelo encerramento.
- Preservar o histórico completo.

O encerramento do chamado não deve encerrar automaticamente um RMA que ainda esteja em andamento.

## 6. Configuração e segurança de e-mail

Implementar configuração SMTP por variáveis de ambiente ou mecanismo seguro já adotado pelo projeto.

Permitir configurar:
- Servidor SMTP.
- Porta.
- Usuário.
- Senha ou credencial.
- Segurança TLS/SSL.
- Nome e endereço do remetente.
- Endereço para respostas, se aplicável.

Não armazenar credenciais no código-fonte, no banco sem proteção ou no navegador.

Implementar tratamento de falhas e logs.

## 7. Histórico e controle de envio

Criar ou adaptar uma estrutura para registrar as notificações enviadas.

Registrar:
- Chamado relacionado.
- Evento que originou o e-mail.
- Destinatário.
- Assunto.
- Data e hora.
- Status do envio.
- Identificador da tentativa.
- Erro retornado, quando houver.

Prever:
- Fila de envio.
- Tentativas controladas em caso de falha.
- Reenvio manual autorizado.
- Prevenção de duplicidade.
- Registro das tentativas anteriores.

O envio de e-mail não deve bloquear a gravação de uma mensagem ou atualização do chamado caso o serviço SMTP esteja indisponível.

## 8. Modo de homologação

Antes da liberação para uso real, implementar um modo de teste.

Requisitos:
- Permitir ativar e desativar o modo de homologação.
- Definir uma lista de endereços autorizados a receber e-mails de teste.
- Redirecionar as notificações para essa lista enquanto o modo estiver ativo.
- Identificar claramente os e-mails como mensagens de teste.
- Não permitir que notificações de homologação sejam enviadas acidentalmente a clientes ou distribuidores reais.
- Registrar os destinatários originais e os destinatários efetivos de teste.

## 9. Modelos de e-mail

Criar modelos padronizados e consistentes com a identidade visual atual da Prime Life Science.

Modelos mínimos:
- Confirmação de abertura de chamado.
- Novo chamado disponível para atendimento.
- Chamado atribuído ao usuário.
- Nova mensagem no chamado.
- Alteração de status.
- Solicitação de informação.
- Transferência de responsável.
- Chamado concluído.
- Chamado cancelado.

Os e-mails devem conter informações suficientes para identificar o chamado, sem expor dados internos ou informações restritas.

## 10. Interface administrativa

Disponibilizar, conforme a arquitetura atual:

- Configuração de notificações.
- Ativação do modo de homologação.
- Lista de destinatários autorizados para teste.
- Consulta ao histórico de envios.
- Identificação de falhas.
- Reenvio de notificações, quando autorizado.

Não criar telas desnecessárias nem modificar o layout geral do portal.

## 11. Preservação do projeto

Obrigatório:

- Manter o tema visual atual.
- Reutilizar componentes, estilos e estrutura existentes.
- Não alterar logotipo, cores, tipografia, cabeçalho, menu, rodapé ou identidade visual.
- Não reescrever funcionalidades existentes.
- Não excluir dados ou tabelas existentes.
- Fazer migrações incrementais e retrocompatíveis.
- Preservar o fluxo atual de chamados e RMAs.
- Não alterar o funcionamento de permissões já implementadas sem justificativa técnica.

## 12. Testes obrigatórios

Executar testes controlados para:

1. Abertura de chamado por distribuidor.
2. Recebimento da confirmação pelo solicitante.
3. Notificação da equipe interna.
4. Atribuição pelo administrador.
5. Usuário assumindo chamado.
6. Tentativa simultânea de dois usuários assumirem o mesmo chamado.
7. Envio de nova mensagem.
8. Resposta da equipe Prime.
9. Alteração de status.
10. Solicitação de informação.
11. Inclusão de anexo interno.
12. Inclusão de anexo externo.
13. Transferência de responsável.
14. Encerramento.
15. Falha de conexão SMTP.
16. Reenvio de notificação.
17. Prevenção de e-mails duplicados.
18. Funcionamento do modo de homologação.

Verificar especialmente se mensagens e anexos internos não são enviados a participantes externos.

## 13. Execução por etapas

Não implemente tudo de uma vez.

ETAPA 1 — Auditoria da estrutura atual e apresentação do plano técnico. Não alterar arquivos ou banco.

Aguardar aprovação.

ETAPA 2 — Configuração SMTP, serviço de envio, fila e histórico de notificações.

Aguardar aprovação e testes.

ETAPA 3 — Integração com abertura, atribuição e distribuição dos chamados.

Aguardar aprovação e testes.

ETAPA 4 — Integração com mensagens, anexos, alterações de status e encerramento.

Aguardar aprovação e testes.

ETAPA 5 — Modelos de e-mail, interface administrativa e modo de homologação.

Aguardar aprovação e testes.

Ao terminar cada etapa, apresentar:
- Arquivos criados e modificados.
- Alterações no banco.
- Funcionalidades implementadas.
- Testes executados e resultados.
- Testes não executados.
- Problemas encontrados.
- Riscos remanescentes.
- Procedimento de rollback.

Não iniciar a etapa seguinte sem aprovação explícita.

A prioridade é preservar o sistema funcionando e implementar notificações seguras, rastreáveis e confiáveis.