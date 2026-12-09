# Arquitetura de módulos

> Gerado por `php scripts/docs.php` a partir dos manifestos `app/Modules/*/module.php` e das rotas referenciadas.
> Não edite manualmente — altere o manifesto/rotas e regenere.

Eventos **escutados** vêm da chave `events` do manifesto. Eventos **emitidos** não estão no manifesto; a coluna abaixo segue `docs/ESPECIFICACAO.md` §8.3 e o mapa estável em `scripts/docs.php`.

## Visão geral

| Módulo | Versão | Depende de | Flag | Migrations |
|---|---|---|---|---|
| Access | 1.0.0 | Tickets, Participants, Notifications | `module.access.enabled` | 1 |
| Attachments | 1.0.0 | — | `module.attachments.enabled` | — |
| Dashboard | 1.0.0 | Tickets, Rma, Organizations | `module.dashboard.enabled` | 1 |
| Equipment | 1.0.0 | — | `module.equipment.enabled` | 1 |
| Notifications | 1.0.0 | — | `module.notifications.enabled` | 1 |
| Organizations | 1.0.0 | Users | `module.organizations.enabled` | — |
| Participants | 1.0.0 | Organizations, Users | `module.participants.enabled` | — |
| Portal | 1.0.0 | Tickets, Attachments, Equipment, Access | `module.portal.enabled` | — |
| Rma | 1.0.0 | Tickets, Equipment | `module.rma.enabled` | 1 |
| Tickets | 1.0.0 | Organizations, Equipment, Attachments, Participants | `module.tickets.enabled` | 1 |
| Users | 1.0.0 | — | `module.users.enabled` | 1 |

## Access

- **Versão:** 1.0.0
- **Depende de:** Tickets, Participants, Notifications
- **Flag:** `module.access.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `access.link` | public |
| `access.participant` | participant |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `access/enter` |
| GET | `access/link` |
| GET | `access/ticket` |
| GET | `access/tickets` |
| GET | `access/verify` |
| POST | `access/link` |
| POST | `access/message` |
| POST | `access/resend` |
| POST | `access/verify` |

### Menu

_Sem itens de menu._

### Eventos emitidos

- `access.link_requested`
- `participant.verified`
- `ticket.verification_requested`
- `ticket.verified`

### Eventos escutados

_Nenhum._

### Migrations

- `202612070100_access_without_account.php`

## Attachments

- **Versão:** 1.0.0
- **Depende de:** nenhum
- **Flag:** `module.attachments.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `attachments.download` | admin, agent, distributor, participant |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `file/download` |
| GET | `file/view` |
| POST | `file/download` |

### Menu

_Sem itens de menu._

### Eventos emitidos

_Nenhum (mapa da especificação)._

### Eventos escutados

_Nenhum._

### Migrations

_Nenhuma neste módulo (histórico pode estar em `database/migrations`)._

## Dashboard

- **Versão:** 1.0.0
- **Depende de:** Tickets, Rma, Organizations
- **Flag:** `module.dashboard.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `dashboard.view` | admin, agent, distributor |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `admin` |
| POST | `admin/views` |
| POST | `admin/views/delete` |

### Menu

| Ordem | Rótulo | Chave i18n | Href | Permissão |
|---:|---|---|---|---|
| 30 | Portal Distribuidor | `nav.distributor_portal` | `/?route=admin` | distributor |
| 30 | Painel | `nav.admin` | `/?route=admin` | operations |

### Eventos emitidos

_Nenhum (mapa da especificação)._

### Eventos escutados

_Nenhum._

### Migrations

- `202612070300_dashboard_queries.php`

## Equipment

- **Versão:** 1.0.0
- **Depende de:** nenhum
- **Flag:** `module.equipment.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `equipment.view` | admin, agent |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `abrir` |
| GET | `admin/equipment` |
| GET | `admin/equipment/label-size` |
| GET | `admin/equipment/labels` |
| GET | `admin/equipment/organization` |
| GET | `admin/equipment/regenerate` |
| GET | `admin/equipment/revoke` |
| GET | `admin/equipment/suggest` |
| GET | `admin/export` |
| POST | `admin/equipment/label-size` |
| POST | `admin/equipment/labels` |
| POST | `admin/equipment/organization` |
| POST | `admin/equipment/regenerate` |
| POST | `admin/equipment/revoke` |

### Menu

| Ordem | Rótulo | Chave i18n | Href | Permissão |
|---:|---|---|---|---|
| 40 | Histórico de equipamento | `admin.equipment` | `/?route=admin/equipment` | staff |

### Eventos emitidos

_Nenhum (mapa da especificação)._

### Eventos escutados

_Nenhum._

### Migrations

- `202612070200_equipment_entity.php`

## Notifications

- **Versão:** 1.0.0
- **Depende de:** nenhum
- **Flag:** `module.notifications.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `notifications.manage` | admin, agent |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `admin/notifications` |
| GET | `admin/notifications/process` |
| GET | `admin/notifications/resend` |
| GET | `admin/notifications/settings` |
| POST | `admin/notifications/process` |
| POST | `admin/notifications/resend` |
| POST | `admin/notifications/settings` |

### Menu

| Ordem | Rótulo | Chave i18n | Href | Permissão |
|---:|---|---|---|---|
| 60 | Notificações | `nav.notifications` | `/?route=admin/notifications` | staff |

### Eventos emitidos

_Nenhum (mapa da especificação)._

### Eventos escutados

- `access.link_requested`
- `attachment.added`
- `message.created`
- `participant.invited`
- `participant.verified`
- `rma.issued`
- `rma.status_changed`
- `ticket.assigned`
- `ticket.created`
- `ticket.merged`
- `ticket.status_changed`
- `ticket.verification_requested`
- `ticket.verified`

### Migrations

- `202612082000_notifications_settings.php`

## Organizations

- **Versão:** 1.0.0
- **Depende de:** Users
- **Flag:** `module.organizations.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `organizations.manage` | admin, agent |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `admin/organizations` |
| GET | `admin/organizations/activate` |
| GET | `admin/organizations/attach-user` |
| GET | `admin/organizations/contact` |
| GET | `admin/organizations/create` |
| GET | `admin/organizations/deactivate` |
| GET | `admin/organizations/detach-user` |
| GET | `admin/organizations/store` |
| GET | `admin/organizations/update` |
| GET | `admin/organizations/view` |
| POST | `admin/organizations/activate` |
| POST | `admin/organizations/attach-user` |
| POST | `admin/organizations/contact` |
| POST | `admin/organizations/deactivate` |
| POST | `admin/organizations/detach-user` |
| POST | `admin/organizations/store` |
| POST | `admin/organizations/update` |

### Menu

| Ordem | Rótulo | Chave i18n | Href | Permissão |
|---:|---|---|---|---|
| 50 | Organizações | `nav.organizations` | `/?route=admin/organizations` | staff |

### Eventos emitidos

_Nenhum (mapa da especificação)._

### Eventos escutados

_Nenhum._

### Migrations

_Nenhuma neste módulo (histórico pode estar em `database/migrations`)._

## Participants

- **Versão:** 1.0.0
- **Depende de:** Organizations, Users
- **Flag:** `module.participants.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `participants.manage` | admin, agent |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `admin/invite` |
| GET | `admin/invite/resend` |
| GET | `admin/invite/revoke` |
| GET | `admin/participant/add` |
| GET | `admin/participant/remove` |
| POST | `admin/invite` |
| POST | `admin/invite/resend` |
| POST | `admin/invite/revoke` |
| POST | `admin/participant/add` |
| POST | `admin/participant/remove` |

### Menu

_Sem itens de menu._

### Eventos emitidos

- `participant.invited`

### Eventos escutados

_Nenhum._

### Migrations

_Nenhuma neste módulo (histórico pode estar em `database/migrations`)._

## Portal

- **Versão:** 1.0.0
- **Depende de:** Tickets, Attachments, Equipment, Access
- **Flag:** `module.portal.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `portal.open` | public |
| `portal.track` | public |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | _(home)_ |
| GET | `abrir` |
| GET | `access/enter` |
| GET | `access/link` |
| GET | `access/ticket` |
| GET | `access/tickets` |
| GET | `access/verify` |
| GET | `home` |
| GET | `ticket/create` |
| GET | `ticket/lookup` |
| GET | `ticket/privacy` |
| GET | `ticket/ready` |
| GET | `ticket/receipt` |
| GET | `ticket/rma-pdf` |
| GET | `ticket/store` |
| GET | `ticket/track` |
| POST | `access/link` |
| POST | `access/message` |
| POST | `access/resend` |
| POST | `access/verify` |
| POST | `ticket/duplicate` |
| POST | `ticket/invite` |
| POST | `ticket/lookup` |
| POST | `ticket/store` |
| POST | `ticket/tracking` |

### Menu

| Ordem | Rótulo | Chave i18n | Href | Permissão |
|---:|---|---|---|---|
| 10 | Abrir Chamado | `nav.new_ticket` | `/?route=ticket/create` | public |
| 20 | Acompanhar Chamado | `nav.track_ticket` | `/?route=ticket/track` | public |

### Eventos emitidos

- `ticket.created`

### Eventos escutados

_Nenhum._

### Migrations

_Nenhuma neste módulo (histórico pode estar em `database/migrations`)._

## Rma

- **Versão:** 1.0.0
- **Depende de:** Tickets, Equipment
- **Flag:** `module.rma.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `rma.finance` | admin, finance |
| `rma.issue` | admin, agent |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `rma/create` |
| GET | `rma/lifecycle` |
| GET | `rma/preview` |
| GET | `rma/print` |
| GET | `rma/revise` |
| GET | `rma/store` |
| POST | `rma/lifecycle` |
| POST | `rma/preview` |
| POST | `rma/revise` |
| POST | `rma/store` |

### Menu

_Sem itens de menu._

### Eventos emitidos

- `rma.issued`
- `rma.status_changed`

### Eventos escutados

_Nenhum._

### Migrations

- `202612081900_rma_lifecycle_expand.php`

## Tickets

- **Versão:** 1.0.0
- **Depende de:** Organizations, Equipment, Attachments, Participants
- **Flag:** `module.tickets.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `tickets.manage` | admin, agent |
| `tickets.reply` | admin, agent, distributor |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `admin/assign` |
| GET | `admin/claim` |
| GET | `admin/merge` |
| GET | `admin/merge/undo` |
| GET | `admin/note` |
| GET | `admin/reply` |
| GET | `admin/status` |
| GET | `admin/ticket` |
| POST | `admin/assign` |
| POST | `admin/claim` |
| POST | `admin/merge` |
| POST | `admin/merge/undo` |
| POST | `admin/note` |
| POST | `admin/reply` |
| POST | `admin/status` |

### Menu

_Sem itens de menu._

### Eventos emitidos

- `attachment.added`
- `message.created`
- `ticket.assigned`
- `ticket.created`
- `ticket.merged`
- `ticket.status_changed`

### Eventos escutados

_Nenhum._

### Migrations

- `202612070400_merge_origin.php`

## Users

- **Versão:** 1.0.0
- **Depende de:** nenhum
- **Flag:** `module.users.enabled`

### Permissões

| Chave | Papéis |
|---|---|
| `users.manage` | admin |

### Rotas

| Método | Rota (`/?route=`) |
|---|---|
| GET | `admin/users` |
| GET | `admin/users/finance` |
| GET | `admin/users/force-password` |
| GET | `admin/users/reset` |
| GET | `admin/users/store` |
| GET | `admin/users/update` |
| GET | `auth/forgot` |
| GET | `auth/login` |
| GET | `auth/logout` |
| GET | `auth/password/change` |
| GET | `auth/reset` |
| POST | `admin/users/finance` |
| POST | `admin/users/force-password` |
| POST | `admin/users/reset` |
| POST | `admin/users/store` |
| POST | `admin/users/update` |
| POST | `auth/forgot` |
| POST | `auth/login` |
| POST | `auth/logout` |
| POST | `auth/password/change` |
| POST | `auth/reset` |

### Menu

| Ordem | Rótulo | Chave i18n | Href | Permissão |
|---:|---|---|---|---|
| 70 | Usuários | `nav.users` | `/?route=admin/users` | admin |

### Eventos emitidos

_Nenhum (mapa da especificação)._

### Eventos escutados

_Nenhum._

### Migrations

- `202612082100_user_roles_expand.php`

## Core (`database/migrations`)

- `202612062000_baseline.php`
- `202612062001_create_settings.php`
- `202612062002_expand_enum_columns_to_varchar.php`
- `202612062100_security_hardening.php`
- `202612062300_ticket_status_and_visibility.php`

