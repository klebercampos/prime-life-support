# Modelo de dados

> Gerado por `php scripts/docs.php` a partir de `database/schema.snapshot.sql` e de `CREATE TABLE` nas migrations.
> Sem senhas, tokens em claro, IPs reais ou dados pessoais. Defaults nominais são substituídos por placeholders.
> Fonte de verdade do schema: migrations (`database/migrations/` e `app/Modules/*/migrations/`).

## Tabelas

| Tabela | Colunas | PK | Índices | FKs |
|---|---:|---|---|---|
| `access_tokens` | 13 | `id` | 4 | 3 |
| `app_settings` | 4 | `setting_key` | 1 | — |
| `audit_log` | 10 | `id` | 3 | — |
| `contacts` | 10 | `id` | 2 | 1 |
| `customers` | 12 | `id` | 1 | — |
| `dashboard_views` | 5 | `id` | 1 | 1 |
| `email_verifications` | 9 | `id` | 3 | — |
| `equipment` | 11 | `id` | 3 | 1 |
| `equipment_import_conflicts` | 7 | `id` | 2 | — |
| `login_attempts` | 5 | `id` | 2 | — |
| `notification_attempts` | 7 | `id` | 1 | 1 |
| `notification_outbox` | 22 | `id` | 4 | 1 |
| `organization_users` | 5 | `id` | 2 | 2 |
| `organizations` | 16 | `id` | 2 | — |
| `participant_sessions` | 6 | `id` | 2 | — |
| `products` | 10 | `id` | 3 | 2 |
| `rate_limits` | 6 | `id` | 2 | — |
| `rma_items` | 12 | `id` | 1 | 1 |
| `rma_number_sequence` | 3 | `id` | — | — |
| `rma_records` | 39 | `id` | 4 | 2 |
| `schema_migrations` | 5 | `id` | 1 | — |
| `settings` | 2 | `key` | — | — |
| `ticket_attachments` | 10 | `id` | 2 | 1 |
| `ticket_events` | 9 | `id` | 1 | 1 |
| `ticket_messages` | 9 | `id` | 2 | 1 |
| `ticket_participants` | 14 | `id` | 6 | 4 |
| `tickets` | 29 | `id` | 15 | 5 |
| `user_roles` | 3 | `user_id`, `role` | 1 | 1 |
| `users` | 10 | `id` | 1 | — |

## Detalhe por tabela

### `access_tokens`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `token_hash` | char(64) | NÃO | — | — |
| `purpose` | varchar(64) | NÃO | `ticket_access` | — |
| `ticket_id` | int | SIM | NULL | — |
| `attachment_id` | int | SIM | NULL | — |
| `email` | varchar(255) | SIM | NULL | — |
| `viewer_role` | varchar(64) | NÃO | `end_customer` | — |
| `created_by` | int | SIM | NULL | — |
| `expires_at` | datetime | NÃO | — | — |
| `revoked_at` | datetime | SIM | NULL | — |
| `used_at` | datetime | SIM | NULL | — |
| `ip` | varchar(45) | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `uq_access_tokens_hash` (UNIQUE): `token_hash`
- `idx_access_tokens_ticket` (INDEX): `ticket_id`
- `fk_access_tokens_attachment` (INDEX): `attachment_id`
- `fk_access_tokens_user` (INDEX): `created_by`

**Relações (FK)**

- `attachment_id` → `ticket_attachments` (`id`) [CASCADE]
- `ticket_id` → `tickets` (`id`) [CASCADE]
- `created_by` → `users` (`id`) [SET NULL]

### `app_settings`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `setting_key` | varchar(100) | NÃO | — | — |
| `setting_value` | text | NÃO | — | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |
| `updated_by_user_id` | int | SIM | NULL | — |

**Índices**

- `idx_app_settings_updated` (INDEX): `updated_at`

### `audit_log`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `actor_user_id` | int | SIM | NULL | — |
| `actor_email` | varchar(255) | SIM | NULL | — |
| `action` | varchar(64) | NÃO | — | — |
| `entity_type` | varchar(64) | NÃO | — | — |
| `entity_id` | varchar(64) | SIM | NULL | — |
| `before_summary` | text | SIM | — | — |
| `after_summary` | text | SIM | — | — |
| `ip_address` | varchar(45) | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_audit_action_time` (INDEX): `action`, `created_at`
- `idx_audit_entity` (INDEX): `entity_type`, `entity_id`
- `idx_audit_actor` (INDEX): `actor_user_id`

### `contacts`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `organization_id` | int | NÃO | — | — |
| `name` | varchar(255) | NÃO | — | — |
| `email` | varchar(255) | SIM | NULL | — |
| `phone` | varchar(50) | SIM | NULL | — |
| `job_title` | varchar(150) | SIM | NULL | — |
| `is_primary` | tinyint(1) | NÃO | `0` | — |
| `is_active` | tinyint(1) | NÃO | `1` | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

**Índices**

- `idx_contacts_org` (INDEX): `organization_id`
- `idx_contacts_email` (INDEX): `email`

**Relações (FK)**

- `organization_id` → `organizations` (`id`) [CASCADE]

### `customers`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `company_name` | varchar(255) | NÃO | — | — |
| `account_number` | varchar(50) | SIM | NULL | — |
| `contact_person` | varchar(255) | NÃO | — | — |
| `email` | varchar(255) | NÃO | — | — |
| `phone` | varchar(50) | NÃO | — | — |
| `address` | text | NÃO | — | — |
| `city` | varchar(100) | NÃO | — | — |
| `state` | varchar(50) | NÃO | — | — |
| `zip_code` | varchar(20) | NÃO | — | — |
| `fax` | varchar(50) | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_customers_email` (INDEX): `email`

### `dashboard_views`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int unsigned | NÃO | — | AUTO_INCREMENT |
| `user_id` | int | NÃO | — | — |
| `name` | varchar(80) | NÃO | — | — |
| `filters_json` | text | NÃO | — | — |
| `created_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_dashboard_views_user` (INDEX): `user_id`

**Relações (FK)**

- `user_id` → `users` (`id`) [CASCADE]

### `email_verifications`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `ticket_id` | int | SIM | NULL | — |
| `participant_id` | int | SIM | NULL | — |
| `token_hash` | char(64) | NÃO | — | — |
| `code_hash` | char(64) | NÃO | — | — |
| `attempts` | int | NÃO | `0` | — |
| `expires_at` | datetime | NÃO | — | — |
| `used_at` | datetime | SIM | NULL | — |
| `created_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |

**Índices**

- `uq_email_verifications_token` (UNIQUE): `token_hash`
- `idx_email_verifications_ticket` (INDEX): `ticket_id`
- `idx_email_verifications_participant` (INDEX): `participant_id`

### `equipment`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `serial_number` | varchar(100) | SIM | NULL | — |
| `model` | varchar(100) | NÃO | '' | — |
| `item_number` | varchar(100) | SIM | NULL | — |
| `product_name` | varchar(255) | NÃO | '' | — |
| `brand` | varchar(100) | NÃO | '' | — |
| `purchase_date` | date | SIM | NULL | — |
| `purchase_origin` | varchar(100) | SIM | NULL | — |
| `organization_id` | int | SIM | NULL | — |
| `public_code` | varchar(32) | NÃO | — | — |
| `public_code_revoked_at` | datetime | SIM | NULL | — |

**Índices**

- `uq_equipment_public_code` (UNIQUE): `public_code`
- `idx_equipment_serial` (INDEX): `serial_number`
- `idx_equipment_organization` (INDEX): `organization_id`

**Relações (FK)**

- `organization_id` → `organizations` (`id`) [SET NULL]

### `equipment_import_conflicts`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `conflict_type` | varchar(32) | NÃO | — | — |
| `serial_number` | varchar(100) | SIM | NULL | — |
| `product_id` | int | SIM | NULL | — |
| `equipment_id` | int | SIM | NULL | — |
| `detail` | varchar(255) | SIM | NULL | — |
| `created_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_equipment_conflicts_type` (INDEX): `conflict_type`
- `idx_equipment_conflicts_serial` (INDEX): `serial_number`

### `login_attempts`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `email` | varchar(255) | NÃO | — | — |
| `ip_address` | varchar(45) | NÃO | — | — |
| `attempted_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `success` | tinyint(1) | NÃO | `0` | — |

**Índices**

- `idx_login_attempts_email_time` (INDEX): `email`, `attempted_at`
- `idx_login_attempts_ip_time` (INDEX): `ip_address`, `attempted_at`

### `notification_attempts`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `outbox_id` | bigint unsigned | NÃO | — | — |
| `attempt_no` | int | NÃO | — | — |
| `status` | varchar(64) | NÃO | — | — |
| `transport_mode` | varchar(32) | SIM | NULL | — |
| `error_message` | text | SIM | — | — |
| `created_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_attempts_outbox` (INDEX): `outbox_id`, `created_at`

**Relações (FK)**

- `outbox_id` → `notification_outbox` (`id`) [CASCADE]

### `notification_outbox`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `dedupe_key` | varchar(191) | NÃO | — | — |
| `ticket_id` | int | SIM | NULL | — |
| `event_type` | varchar(64) | NÃO | — | — |
| `template_key` | varchar(64) | NÃO | — | — |
| `recipient_email` | varchar(255) | NÃO | — | — |
| `recipient_name` | varchar(255) | SIM | NULL | — |
| `original_recipient_email` | varchar(255) | SIM | NULL | — |
| `subject` | varchar(500) | NÃO | — | — |
| `body_html` | mediumtext | NÃO | — | — |
| `body_text` | mediumtext | SIM | — | — |
| `visibility` | varchar(40) | SIM | NULL | — |
| `status` | varchar(64) | NÃO | `pending` | — |
| `attempts` | int | NÃO | `0` | — |
| `max_attempts` | int | NÃO | `5` | — |
| `last_error` | text | SIM | — | — |
| `last_attempt_at` | datetime | SIM | NULL | — |
| `sent_at` | datetime | SIM | NULL | — |
| `scheduled_at` | datetime | SIM | NULL | — |
| `meta_json` | json | SIM | NULL | — |
| `created_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

**Índices**

- `uq_notification_dedupe` (UNIQUE): `dedupe_key`
- `idx_outbox_status_sched` (INDEX): `status`, `scheduled_at`, `id`
- `idx_outbox_ticket` (INDEX): `ticket_id`, `created_at`
- `idx_outbox_recipient` (INDEX): `recipient_email`

**Relações (FK)**

- `ticket_id` → `tickets` (`id`) [SET NULL]

### `organization_users`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `organization_id` | int | NÃO | — | — |
| `user_id` | int | NÃO | — | — |
| `member_role` | varchar(50) | NÃO | `member` | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `uq_org_user` (UNIQUE): `organization_id`, `user_id`
- `fk_org_users_user` (INDEX): `user_id`

**Relações (FK)**

- `organization_id` → `organizations` (`id`) [CASCADE]
- `user_id` → `users` (`id`) [CASCADE]

### `organizations`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `name` | varchar(255) | NÃO | — | — |
| `type` | varchar(64) | NÃO | — | — |
| `account_number` | varchar(50) | SIM | NULL | — |
| `email` | varchar(255) | SIM | NULL | — |
| `phone` | varchar(50) | SIM | NULL | — |
| `address` | text | SIM | — | — |
| `city` | varchar(100) | SIM | NULL | — |
| `state` | varchar(50) | SIM | NULL | — |
| `zip_code` | varchar(20) | SIM | NULL | — |
| `fax` | varchar(50) | SIM | NULL | — |
| `notes` | text | SIM | — | — |
| `is_active` | tinyint(1) | NÃO | `1` | — |
| `legacy_customer_id` | int | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

**Índices**

- `uq_org_legacy_customer` (UNIQUE): `legacy_customer_id`
- `idx_org_type_name` (INDEX): `type`, `name`

### `participant_sessions`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `email` | varchar(255) | NÃO | — | — |
| `session_hash` | char(64) | NÃO | — | — |
| `expires_at` | datetime | NÃO | — | — |
| `revoked_at` | datetime | SIM | NULL | — |
| `created_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |

**Índices**

- `uq_participant_sessions_hash` (UNIQUE): `session_hash`
- `idx_participant_sessions_email` (INDEX): `email`

### `products`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `customer_id` | int | NÃO | — | — |
| `product_name` | varchar(255) | NÃO | — | — |
| `brand` | varchar(100) | NÃO | — | — |
| `model` | varchar(100) | NÃO | — | — |
| `item_number` | varchar(100) | SIM | NULL | — |
| `serial_number` | varchar(100) | NÃO | — | — |
| `purchase_date` | date | SIM | NULL | — |
| `purchase_origin` | varchar(100) | NÃO | — | — |
| `equipment_id` | int | SIM | NULL | — |

**Índices**

- `customer_id` (INDEX): `customer_id`
- `idx_products_equipment` (INDEX): `equipment_id`
- `idx_products_serial` (INDEX): `serial_number`

**Relações (FK)**

- `equipment_id` → `equipment` (`id`) [SET NULL]
- `customer_id` → `customers` (`id`) [CASCADE]

### `rate_limits`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `rate_key` | varchar(191) | NÃO | — | — |
| `hits` | int unsigned | NÃO | `0` | — |
| `window_start` | datetime | NÃO | — | — |
| `window_seconds` | int unsigned | NÃO | — | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

**Índices**

- `uq_rate_limits_key_window` (UNIQUE): `rate_key`, `window_seconds`, `window_start`
- `idx_rate_limits_key` (INDEX): `rate_key`

### `rma_items`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `rma_id` | int | NÃO | — | — |
| `line_number` | int | NÃO | `1` | — |
| `quantity` | int | NÃO | `1` | — |
| `item_number` | varchar(100) | SIM | NULL | — |
| `description` | varchar(255) | NÃO | — | — |
| `po_number` | varchar(100) | SIM | NULL | — |
| `serial_number` | varchar(100) | SIM | NULL | — |
| `reason_code` | int | NÃO | — | — |
| `action_required` | varchar(64) | NÃO | `Repair` | — |
| `replacement_serial_number` | varchar(100) | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_rma_items_rma` (INDEX): `rma_id`, `line_number`

**Relações (FK)**

- `rma_id` → `rma_records` (`id`) [CASCADE]

### `rma_number_sequence`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | tinyint unsigned | NÃO | — | — |
| `last_number` | int unsigned | NÃO | `1000` | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

### `rma_records`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `rma_number` | varchar(50) | NÃO | — | — |
| `ticket_id` | int | NÃO | — | — |
| `company_organization_id` | int | SIM | NULL | — |
| `snapshot_json` | json | SIM | NULL | — |
| `return_address_override_json` | json | SIM | NULL | — |
| `return_address_override_reason` | varchar(500) | SIM | NULL | — |
| `date_issued` | date | NÃO | — | — |
| `processed_by` | varchar(100) | SIM | `<redacted>` | — |
| `attention_to` | varchar(100) | SIM | `<redacted>` | — |
| `quantity` | int | SIM | `1` | — |
| `po_number` | varchar(100) | SIM | NULL | — |
| `reason_code` | int | NÃO | — | — |
| `action_required` | varchar(64) | SIM | `Repair` | — |
| `comments` | text | SIM | — | — |
| `special_comments` | text | SIM | — | — |
| `financial_comments` | text | SIM | — | — |
| `item_returned` | varchar(64) | SIM | `No` | — |
| `date_received` | date | SIM | NULL | — |
| `credit_issued` | varchar(64) | SIM | `No` | — |
| `credit_amount` | decimal(10,2) | SIM | NULL | — |
| `credit_date_issued` | date | SIM | NULL | — |
| `credit_issued_by` | varchar(100) | SIM | NULL | — |
| `transaction_number` | varchar(100) | SIM | NULL | — |
| `status` | varchar(40) | NÃO | `issued` | — |
| `version` | int | NÃO | `1` | — |
| `parent_rma_id` | int | SIM | NULL | — |
| `revision_reason` | varchar(500) | SIM | NULL | — |
| `shipping_carrier` | varchar(100) | SIM | NULL | — |
| `tracking_number` | varchar(100) | SIM | NULL | — |
| `declared_value` | decimal(10,2) | SIM | NULL | — |
| `freight_payer` | varchar(100) | SIM | NULL | — |
| `customs_notes` | text | SIM | — | — |
| `shipped_at` | datetime | SIM | NULL | — |
| `evaluated_at` | datetime | SIM | NULL | — |
| `evaluation_notes` | text | SIM | — | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |
| `equipment_id` | int | SIM | NULL | — |

**Índices**

- `rma_number` (UNIQUE): `rma_number`
- `ticket_id` (INDEX): `ticket_id`
- `idx_rma_equipment` (INDEX): `equipment_id`
- `idx_rma_status_ticket` (INDEX): `status`, `ticket_id`

**Relações (FK)**

- `equipment_id` → `equipment` (`id`) [SET NULL]
- `ticket_id` → `tickets` (`id`) [CASCADE]

### `schema_migrations`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | bigint unsigned | NÃO | — | AUTO_INCREMENT |
| `module` | varchar(64) | NÃO | — | — |
| `migration` | varchar(191) | NÃO | — | — |
| `batch` | int unsigned | NÃO | — | — |
| `applied_at` | timestamp | NÃO | CURRENT_TIMESTAMP | — |

**Índices**

- `uq_schema_migrations_module_migration` (UNIQUE): `module`, `migration`

### `settings`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `value` | text | NÃO | — | — |
| `updated_at` | timestamp | NÃO | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

### `ticket_attachments`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `ticket_id` | int | NÃO | — | — |
| `file_name` | varchar(255) | NÃO | — | — |
| `file_path` | varchar(255) | NÃO | — | — |
| `storage_key` | varchar(255) | SIM | NULL | — |
| `uploaded_by_user_id` | int | SIM | NULL | — |
| `visibility` | varchar(64) | NÃO | `ALL_PARTICIPANTS` | — |
| `file_type` | varchar(100) | SIM | NULL | — |
| `uploaded_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `origin_ticket_id` | int | SIM | NULL | — |

**Índices**

- `ticket_id` (INDEX): `ticket_id`
- `idx_attachments_origin` (INDEX): `origin_ticket_id`

**Relações (FK)**

- `ticket_id` → `tickets` (`id`) [CASCADE]

### `ticket_events`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `ticket_id` | int | NÃO | — | — |
| `event_type` | varchar(50) | NÃO | — | — |
| `summary` | varchar(500) | NÃO | — | — |
| `actor_type` | varchar(30) | SIM | NULL | — |
| `actor_name` | varchar(150) | SIM | NULL | — |
| `visibility` | varchar(64) | NÃO | `ALL_PARTICIPANTS` | — |
| `meta_json` | json | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_ticket_events_ticket` (INDEX): `ticket_id`, `created_at`

**Relações (FK)**

- `ticket_id` → `tickets` (`id`) [CASCADE]

### `ticket_messages`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `ticket_id` | int | NÃO | — | — |
| `sender_type` | varchar(64) | NÃO | — | — |
| `sender_name` | varchar(150) | NÃO | — | — |
| `message` | text | NÃO | — | — |
| `is_internal` | tinyint(1) | SIM | `0` | — |
| `visibility` | varchar(64) | NÃO | `ALL_PARTICIPANTS` | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `origin_ticket_id` | int | SIM | NULL | — |

**Índices**

- `ticket_id` (INDEX): `ticket_id`
- `idx_messages_origin` (INDEX): `origin_ticket_id`

**Relações (FK)**

- `ticket_id` → `tickets` (`id`) [CASCADE]

### `ticket_participants`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `ticket_id` | int | NÃO | — | — |
| `organization_id` | int | SIM | NULL | — |
| `contact_id` | int | SIM | NULL | — |
| `user_id` | int | SIM | NULL | — |
| `email` | varchar(255) | SIM | NULL | — |
| `name` | varchar(255) | SIM | NULL | — |
| `status` | varchar(32) | NÃO | `active` | — |
| `verified_at` | datetime | SIM | NULL | — |
| `participant_role` | varchar(64) | NÃO | — | — |
| `can_view` | tinyint(1) | NÃO | `1` | — |
| `can_message` | tinyint(1) | NÃO | `1` | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `origin_ticket_id` | int | SIM | NULL | — |

**Índices**

- `idx_tp_ticket` (INDEX): `ticket_id`
- `fk_tp_org` (INDEX): `organization_id`
- `fk_tp_contact` (INDEX): `contact_id`
- `fk_tp_user` (INDEX): `user_id`
- `idx_tp_email` (INDEX): `email`
- `idx_participants_origin` (INDEX): `origin_ticket_id`

**Relações (FK)**

- `contact_id` → `contacts` (`id`) [SET NULL]
- `organization_id` → `organizations` (`id`) [SET NULL]
- `ticket_id` → `tickets` (`id`) [CASCADE]
- `user_id` → `users` (`id`) [SET NULL]

### `tickets`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `protocol` | varchar(25) | NÃO | — | — |
| `customer_id` | int | NÃO | — | — |
| `product_id` | int | NÃO | — | — |
| `issue_description` | text | NÃO | — | — |
| `status` | varchar(64) | NÃO | `Aberto` | — |
| `status_code` | varchar(32) | SIM | NULL | — |
| `close_reason` | varchar(32) | SIM | NULL | — |
| `assigned_to` | varchar(100) | SIM | NULL | — |
| `assigned_to_user_id` | int | SIM | NULL | — |
| `assigned_at` | datetime | SIM | NULL | — |
| `closed_at` | datetime | SIM | NULL | — |
| `closed_by_user_id` | int | SIM | NULL | — |
| `closed_by_name` | varchar(150) | SIM | NULL | — |
| `verified_at` | datetime | SIM | NULL | — |
| `urgency` | varchar(32) | SIM | NULL | — |
| `category` | varchar(64) | SIM | NULL | — |
| `possible_duplicate_of` | int | SIM | NULL | — |
| `merged_into_ticket_id` | int | SIM | NULL | — |
| `is_notified` | tinyint(1) | SIM | `0` | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |
| `requester_contact_id` | int | SIM | NULL | — |
| `requester_organization_id` | int | SIM | NULL | — |
| `end_customer_organization_id` | int | SIM | NULL | — |
| `distributor_organization_id` | int | SIM | NULL | — |
| `sales_channel` | varchar(64) | NÃO | `unknown` | — |
| `opened_by_channel` | varchar(64) | NÃO | `end_customer` | — |
| `equipment_id` | int | SIM | NULL | — |

**Índices**

- `protocol` (UNIQUE): `protocol`
- `customer_id` (INDEX): `customer_id`
- `product_id` (INDEX): `product_id`
- `idx_tickets_assigned_user` (INDEX): `assigned_to_user_id`
- `idx_tickets_closed_by` (INDEX): `closed_by_user_id`
- `idx_tickets_equipment` (INDEX): `equipment_id`
- `idx_tickets_status_updated` (INDEX): `status_code`, `updated_at`, `id`
- `idx_tickets_updated` (INDEX): `updated_at`, `id`
- `idx_tickets_notified_status` (INDEX): `is_notified`, `status_code`, `updated_at`
- `idx_tickets_assigned_name` (INDEX): `assigned_to`
- `idx_tickets_distributor` (INDEX): `distributor_organization_id`
- `idx_tickets_end_customer` (INDEX): `end_customer_organization_id`
- `idx_tickets_urgency` (INDEX): `urgency`
- `idx_tickets_duplicate` (INDEX): `possible_duplicate_of`
- `idx_tickets_merged_into` (INDEX): `merged_into_ticket_id`

**Relações (FK)**

- `assigned_to_user_id` → `users` (`id`) [SET NULL]
- `closed_by_user_id` → `users` (`id`) [SET NULL]
- `equipment_id` → `equipment` (`id`) [SET NULL]
- `customer_id` → `customers` (`id`) 
- `product_id` → `products` (`id`) 

### `user_roles`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `user_id` | int | NÃO | — | — |
| `role` | varchar(64) | NÃO | — | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |

**Índices**

- `idx_user_roles_role` (INDEX): `role`

**Relações (FK)**

- `user_id` → `users` (`id`) [CASCADE]

### `users`

| Coluna | Tipo | Nulo | Default | Extra |
|---|---|---|---|---|
| `id` | int | NÃO | — | AUTO_INCREMENT |
| `name` | varchar(150) | NÃO | — | — |
| `email` | varchar(255) | NÃO | — | — |
| `password_hash` | varchar(255) | NÃO | — | — |
| `role` | varchar(64) | NÃO | `agent` | — |
| `is_active` | tinyint(1) | NÃO | `1` | — |
| `must_change_password` | tinyint(1) | NÃO | `0` | — |
| `last_login_at` | datetime | SIM | NULL | — |
| `created_at` | timestamp | SIM | CURRENT_TIMESTAMP | — |
| `updated_at` | timestamp | SIM | CURRENT_TIMESTAMP | ON UPDATE CURRENT_TIMESTAMP |

**Índices**

- `uq_users_email` (UNIQUE): `email`

## Migrations por origem

### Core

- `database/migrations/202612062000_baseline.php`
- `database/migrations/202612062001_create_settings.php`
- `database/migrations/202612062002_expand_enum_columns_to_varchar.php`
- `database/migrations/202612062100_security_hardening.php`
- `database/migrations/202612062300_ticket_status_and_visibility.php`

### Access

- `app/Modules/Access/migrations/202612070100_access_without_account.php`

### Dashboard

- `app/Modules/Dashboard/migrations/202612070300_dashboard_queries.php`

### Equipment

- `app/Modules/Equipment/migrations/202612070200_equipment_entity.php`

### Notifications

- `app/Modules/Notifications/migrations/202612082000_notifications_settings.php`

### Rma

- `app/Modules/Rma/migrations/202612081900_rma_lifecycle_expand.php`

### Tickets

- `app/Modules/Tickets/migrations/202612070400_merge_origin.php`

### Users

- `app/Modules/Users/migrations/202612082100_user_roles_expand.php`

