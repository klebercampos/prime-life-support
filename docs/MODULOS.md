# Guia de módulos

O Prime Life Support Desk carrega cada capacidade a partir de `app/Modules/<Nome>/`. O front controller (`public/index.php`) só inicia o `App\Core\Kernel`. Rotas, menu e ouvintes vêm dos manifestos. A especificação de arquitetura está em `docs/ESPECIFICACAO.md` §8. O inventário gerado a partir dos manifestos está em `docs/ARQUITETURA.md` (`php scripts/docs.php`).

URLs continuam no formato `/?route=...`.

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
| `events` | Eventos que o módulo **escuta**: nome => `[Classe::class, 'método']`. |
| `flag` | Chave em `settings`. Ausente, vazia ou qualquer valor fora de `0`, `false`, `off` e `no` deixa o módulo ligado. |
| `migrations` | Pasta `migrations/` do módulo. O `Migrator` varre `app/Modules/*/migrations` e `database/migrations`. |

`routes.php` e `module.php` são carregados com `require` (não `require_once`), para o kernel poder subir mais de uma vez no mesmo processo (testes).

## Estrutura mínima de um módulo novo

```text
app/Modules/Hello/
├── module.php
├── routes.php
├── Controllers/
├── Services/          # opcional — API pública para outros módulos
├── Repositories/      # só este módulo acessa suas tabelas
├── Views/
├── lang/
│   ├── pt-BR.php
│   └── en-US.php
├── migrations/        # YYYYMMDDHHMM_descricao.php com up()/down()
└── tests/             # opcional
```

## Menu

O `App\Core\Menu` monta o `<nav>` a partir dos manifestos. Cada item tem `label_key`, `label` (texto de reserva), `href`, `permission`, `order` e `active`.

Permissões de item:

- `public` — sempre visível
- `distributor` — papel `distributor`
- `staff` — `admin` ou `agent`
- `operations` — equipe operacional do painel (`admin` / `agent`)
- `admin` — só `admin`

Ordem típica: abrir chamado (10), acompanhar (20), portal do distribuidor e painel (30), equipamento (40), organizações (50), notificações (60), usuários (70). O link de acesso da equipe fica no rodapé.

Textos de interface usam chaves em `lang/pt-BR.php` e `lang/en-US.php` do módulo. Códigos internos (status, papéis, visibilidade) ficam em inglês e são traduzidos na exibição.

## Feature flag

Chave sugerida: `module.<nome-em-minúsculas>.enabled` (exemplo: `module.rma.enabled`).

Módulo desligado não registra rotas, não entra no menu e não registra ouvintes. Módulo sem chave em `settings` permanece ligado. Desligar um módulo não apaga a pasta: quem depende dele ainda sobe.

## Eventos

`domain_event('nome', $payload)` entrega o payload, em ordem de registro, aos ouvintes e devolve a lista de retornos. Sem kernel carregado, devolve lista vazia.

Módulos **não** importam uns aos outros para efeitos colaterais: publicam eventos; Notifications (e futuros ouvintes) escutam.

| Evento | Quem publica (típico) | Quem escuta |
|---|---|---|
| `ticket.verification_requested` | Access | Notifications |
| `ticket.verified` | Access | Notifications |
| `ticket.created` | Portal / Access (após confirmação) | Notifications |
| `ticket.status_changed` | Tickets | Notifications |
| `ticket.assigned` | Tickets | Notifications |
| `ticket.merged` | Tickets | Notifications |
| `message.created` | Tickets / Access | Notifications |
| `attachment.added` | Tickets / Access | Notifications |
| `participant.invited` | Participants / Tickets | Notifications |
| `participant.verified` | Access | Notifications |
| `access.link_requested` | Access | Notifications |
| `rma.issued` | Rma | Notifications |
| `rma.status_changed` | Rma | Notifications |

Inventário por módulo: `docs/ARQUITETURA.md`.

## Services e repositórios

Código do mesmo módulo pode usar o próprio repositório. Outro módulo grava por um Service público, por exemplo:

- `OrganizationsService` — organização e contato na abertura do chamado
- `ParticipantsService` — inclusão e remoção de participante
- `EquipmentService` — equipamento na abertura e lista `PURCHASE_ORIGINS`

Nunca acesse tabelas de outro módulo diretamente.

`Auth`, `Mailer`, `Visibility` e utilitários de token ficam no Core. O módulo Access usa `access_tokens`, `email_verifications` e `participant_sessions` para link mágico e confirmação. Convite e redefinição de senha da **equipe** também usam tokens com hash e expiração.

## Módulos instalados

| Módulo | Depende de | Responsabilidade |
|---|---|---|
| Users | — | login da equipe, senha, papéis combináveis |
| Equipment | — | entidade, QR, etiquetas, histórico |
| Attachments | — | download autenticado |
| Notifications | — | fila, templates, escuta eventos |
| Organizations | Users | organizações e contatos |
| Participants | Organizations, Users | convites e participantes |
| Tickets | Organizations, Equipment, Attachments, Participants | detalhe, status, atribuição, resposta, mesclagem |
| Rma | Tickets, Equipment | emissão, PDF, ciclo de vida, financeiro |
| Dashboard | Tickets, Rma, Organizations | painel e indicadores |
| Portal | Tickets, Attachments, Equipment, Access | home, abertura, comprovante, acompanhamento |
| Access | Tickets, Participants, Notifications | confirmação de e-mail, link mágico, sessão do participante |

## Como acrescentar um módulo (passo a passo)

Não edite o Core para registrar o módulo — o carregador descobre a pasta.

1. Crie `app/Modules/Hello/` com `module.php` e `routes.php`.
2. No manifesto, preencha `name`, `version`, `depends`, `routes`, `permissions`, `menu`, `events`, `flag` e `migrations`.
3. Em `routes.php`, registre a rota no `Router` com closures que resolvem o controller via `Container`.
4. Coloque textos em `lang/pt-BR.php` e `lang/en-US.php`. Nada de string fixa em views/controllers.
5. Se precisar de tabela: migration em `migrations/YYYYMMDDHHMM_descricao.php` com `up()` e `down()` (expand/contract).
6. Se outro módulo precisar gravar nos seus dados: exponha um Service público; publique eventos de domínio para efeitos colaterais.
7. Suba a aplicação. O item aparece no menu (se declarado) e a URL responde.
8. Rode os testes do módulo / a suíte (`php scripts/run_tests.php`).
9. Atualize `CHANGELOG.md` e regenere `php scripts/docs.php`.
10. Para desligar sem apagar código: grave a flag como `0` em `settings`.

O teste `tests/test_core_modules.php` monta um módulo Hello temporário e remove a pasta ao final. A pasta `app/Modules/Hello` **não** faz parte do sistema.

### Exemplo mínimo de `module.php`

```php
<?php
declare(strict_types=1);

return [
    'name' => 'Hello',
    'version' => '1.0.0',
    'depends' => [],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'hello.view' => ['admin'],
    ],
    'menu' => [
        [
            'label_key' => 'nav.hello',
            'label' => 'Hello',
            'href' => '/?route=hello',
            'permission' => 'admin',
            'order' => 90,
            'active' => [['exact' => 'hello']],
        ],
    ],
    'events' => [],
    'flag' => 'module.hello.enabled',
    'migrations' => __DIR__ . '/migrations',
];
```

## O que um módulo não deve fazer

- Criar conta, senha ou login para cliente externo.
- Acessar tabelas de outro módulo.
- Colocar segredos, IPs ou e-mails pessoais no código ou na documentação.
- Remover/renomear coluna na mesma entrega em que o código passa a depender da mudança (use expand/contract).
