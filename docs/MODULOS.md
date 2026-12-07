# Módulos

O Prime Life Support Desk carrega cada capacidade a partir de `app/Modules/<Nome>/`. O front controller (`public/index.php`) só inicia o `App\Core\Kernel`. Rotas, menu e ouvintes vêm dos manifestos. A especificação de arquitetura continua em `docs/ESPECIFICACAO.md`, seção 8.

Nesta etapa o comportamento e o HTML visível permanecem os atuais. As URLs continuam `/?route=...`. Não há migration de dados.

## Contrato (`module.php`)

Cada pasta de módulo devolve um array:

| Chave | Papel |
|---|---|
| `name` | Nome da pasta. É a identidade do módulo. |
| `version` | Versão do módulo (SemVer). |
| `depends` | Lista de nomes de módulos que precisam existir antes. O carregador ordena por essa lista. Dependência ausente interrompe a subida. |
| `routes` | Caminho de `routes.php`. O arquivo devolve uma função `(Router, Container)`. |
| `permissions` | Mapa descritivo de permissões do módulo. A checagem de cada tela continua no controller. |
| `menu` | Itens do menu. Ver abaixo. |
| `events` | Eventos que o módulo escuta: nome => `[Classe::class, 'método']`. |
| `flag` | Chave em `settings`. Ausente, vazia ou qualquer valor fora de `0`, `false`, `off` e `no` deixa o módulo ligado. |
| `migrations` | Pasta `migrations/` do módulo. O `Migrator` já varre `app/Modules/*/migrations`. Nesta etapa as pastas estão vazias; o histórico continua em `database/migrations` e em `migrations/`. |

`routes.php` e `module.php` são carregados com `require` (não `require_once`), para o kernel poder subir mais de uma vez no mesmo processo, como nos testes.

## Menu

O `App\Core\Menu` monta o `<nav>` a partir dos manifestos. Cada item tem `label_key`, `label` (texto de reserva em português, igual ao que a tela já mostrava), `href`, `permission`, `order` e `active`.

Permissões de item:

- `public` — sempre visível
- `distributor` — papel `distributor`
- `staff` — `admin` ou `agent`
- `admin` — só `admin`

Ordem atual: abrir chamado (10), acompanhar (20), portal do distribuidor e painel (30), equipamento (40), organizações (50), notificações (60), usuários (70). O link de acesso da equipe continua no rodapé. O seletor de idioma e o logout continuam no layout.

O atributo `data-i18n` segue apontando para `public/js/i18n.js`. Os arquivos `lang/pt-BR.php` e `lang/en-US.php` guardam as chaves de menu e mensagens de servidor. A extração completa dos textos das telas é o Prompt 5.

## Feature flag

Chave sugerida: `module.<nome-em-minúsculas>.enabled` (exemplo: `module.rma.enabled`).

Módulo desligado não registra rotas, não entra no menu e não registra ouvintes. Módulo sem chave em `settings` permanece ligado. Erro ao ler `settings` também mantém o padrão (ligado). Desligar um módulo não apaga a pasta: quem depende dele ainda sobe.

## Eventos

`domain_event('nome', $payload)` entrega o payload, em ordem de registro, aos ouvintes e devolve a lista de retornos. Sem kernel carregado (script que não chama `Kernel::boot`), devolve lista vazia.

Nesta etapa o Tickets, o Portal e o RMA publicam; o Notifications escuta. Tickets não importa Notifications.

| Evento | Quem publica | Efeito atual |
|---|---|---|
| `ticket.created` | abertura pública | o retorno de `TicketNotifier::onTicketOpened` continua alimentando o flash `mail_mode` |
| `ticket.assigned` | atribuir e assumir | `onTicketAssigned`; se o payload traz `previous` (array), também `onResponsibilityTransferred` |
| `ticket.status_changed` | mudança de status | `onStatusChanged` |
| `message.created` | resposta da equipe e do participante | `onNewMessage` |
| `attachment.added` | anexo na mensagem do participante | `onAttachmentAdded` |
| `participant.invited` | convite da equipe | o mesmo `Mailer::sendTicketInvite`, com a URL do token só na memória |
| `rma.issued` | emissão | ouvinte vazio: hoje a emissão não envia e-mail |
| `rma.status_changed` | ciclo de vida do RMA | ouvinte vazio, pelo mesmo motivo |

O módulo Access publica `ticket.verification_requested`, `ticket.verified`, `participant.verified` e `access.link_requested`. O Notifications envia esses e-mails. `ticket.created` da abertura pública só dispara depois da confirmação do e-mail, com `staff_only` para a equipe. `ticket.merged` continua fora desta etapa.

## Services e repositórios

Código do mesmo módulo pode usar o próprio repositório. Outro módulo grava por um Service público:

- `OrganizationsService` — organização e contato criados na abertura do chamado
- `ParticipantsService` — inclusão e remoção de participante
- `EquipmentService` — equipamento criado na abertura e a lista `PURCHASE_ORIGINS`

Os `SELECT` com junção que já existiam (detalhe do ticket, indicadores do painel, RMA) permanecem no repositório da tela. Não foram reescritos.

`Auth`, `Mailer`, `Visibility` e `AccessToken` ficam no Core (`src/Helpers` e `src/Models`). O módulo Access usa a tabela `access_tokens` para link mágico (`login`) e confirmação (`verify`). Convite e redefinição de senha continuam nas mesmas linhas, com o hash e a expiração originais.

As classes antigas `App\Controllers\*`, `App\Models\*` e `App\Helpers\*` que mudaram de pasta continuam existindo como `class_alias` no caminho antigo, para a suíte e os scripts que já as usam.

## Módulos instalados

| Módulo | Depende de | Dono das rotas atuais |
|---|---|---|
| Users | — | login, senha e usuários |
| Equipment | — | histórico por série e exportação |
| Attachments | — | download de anexo |
| Notifications | — | fila e tela de notificações; escuta os eventos acima |
| Organizations | Users | organizações e contatos |
| Participants | Organizations, Users | convite e participantes |
| Tickets | Organizations, Equipment, Attachments, Participants | detalhe, status, atribuição, resposta da equipe |
| Rma | Tickets, Equipment | emissão, impressão e ciclo de vida |
| Dashboard | Tickets, Rma, Organizations | painel |
| Portal | Tickets, Attachments, Equipment, Access | home, abertura, comprovante e acompanhamento |
| Access | Tickets, Participants, Notifications | confirmação de e-mail, link mágico e sessão do participante |

As telas da equipe de painel, equipamento, notificações e participantes ainda são métodos de `AdminController` (em Tickets). As `routes.php` desses módulos apontam para esses métodos. Separar o arquivo é o próximo corte, sem mudar a URL.

## Como acrescentar um módulo

Não edite o Core.

1. Crie `app/Modules/Hello/` com `module.php` e `routes.php`.
2. No manifesto, preencha `name`, `version`, `depends`, `routes`, `permissions`, `menu`, `events`, `flag` e `migrations`.
3. Em `routes.php`, registre a rota no `Router`.
4. Suba a aplicação. O item aparece no menu e a URL responde.
5. Para desligar, grave a flag como `0` em `settings`. O item e a rota somem; os outros módulos permanecem.

O teste `tests/test_core_modules.php` faz exatamente isso com um módulo Hello temporário e apaga a pasta ao final. A pasta `app/Modules/Hello` não faz parte do sistema.

## O que esta etapa não muda

- Textos visíveis e `data-i18n` das telas (Prompt 5).
- Formulário final do portal e gerador de QR (Prompts 7 e 8).
- Conta, senha ou login de cliente externo.
