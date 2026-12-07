<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Baseline do schema existente (v1.0.0).
 *
 * up() cria as tabelas com CREATE TABLE IF NOT EXISTS somente em banco vazio.
 * Quando as tabelas já existem, o Migrator marca esta migration como aplicada
 * sem executar o DDL — nada é recriado nem apagado.
 *
 * down() é intencionalmente vazio: a baseline não é reversível.
 */
return new class extends Migration {
    public function isBaseline(): bool
    {
        return true;
    }

    public function reversible(): bool
    {
        return false;
    }

    public function legacyTables(): array
    {
        return array (
  0 => 'customers',
  1 => 'users',
  2 => 'organizations',
  3 => 'products',
  4 => 'login_attempts',
  5 => 'app_settings',
  6 => 'tickets',
  7 => 'contacts',
  8 => 'organization_users',
  9 => 'ticket_messages',
  10 => 'ticket_attachments',
  11 => 'ticket_events',
  12 => 'ticket_participants',
  13 => 'access_tokens',
  14 => 'rma_records',
  15 => 'rma_items',
  16 => 'notification_outbox',
  17 => 'notification_attempts',
);
    }

    public function upSql(): array
    {
        return array (
  0 => 'CREATE TABLE IF NOT EXISTS `customers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `company_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_person` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `state` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `zip_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fax` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  1 => 'CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum(\'admin\',\'agent\',\'distributor\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'agent\',
  `is_active` tinyint(1) NOT NULL DEFAULT \'1\',
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  2 => 'CREATE TABLE IF NOT EXISTS `organizations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum(\'prime\',\'distributor\',\'end_customer\') COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zip_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fax` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT \'1\',
  `legacy_customer_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_legacy_customer` (`legacy_customer_id`),
  KEY `idx_org_type_name` (`type`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  3 => 'CREATE TABLE IF NOT EXISTS `products` (
  `id` int NOT NULL AUTO_INCREMENT,
  `customer_id` int NOT NULL,
  `product_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `brand` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purchase_date` date DEFAULT NULL,
  `purchase_origin` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  4 => 'CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempted_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `success` tinyint(1) NOT NULL DEFAULT \'0\',
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_email_time` (`email`,`attempted_at`),
  KEY `idx_login_attempts_ip_time` (`ip_address`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  5 => 'CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `updated_by_user_id` int DEFAULT NULL,
  PRIMARY KEY (`setting_key`),
  KEY `idx_app_settings_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  6 => 'CREATE TABLE IF NOT EXISTS `tickets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `protocol` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` int NOT NULL,
  `product_id` int NOT NULL,
  `issue_description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum(\'Aberto\',\'Em Análise\',\'Aguardando Informações\',\'Aguardando Envio RMA\',\'Concluído\',\'Cancelado\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'Aberto\',
  `assigned_to` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_to_user_id` int DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `closed_by_user_id` int DEFAULT NULL,
  `closed_by_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_notified` tinyint(1) DEFAULT \'0\',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `requester_contact_id` int DEFAULT NULL,
  `requester_organization_id` int DEFAULT NULL,
  `end_customer_organization_id` int DEFAULT NULL,
  `distributor_organization_id` int DEFAULT NULL,
  `sales_channel` enum(\'direct_prime\',\'distributor\',\'unknown\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'unknown\',
  `opened_by_channel` enum(\'end_customer\',\'distributor\',\'prime\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'end_customer\',
  PRIMARY KEY (`id`),
  UNIQUE KEY `protocol` (`protocol`),
  KEY `customer_id` (`customer_id`),
  KEY `product_id` (`product_id`),
  KEY `idx_tickets_assigned_user` (`assigned_to_user_id`),
  KEY `idx_tickets_closed_by` (`closed_by_user_id`),
  CONSTRAINT `fk_tickets_assigned_user` FOREIGN KEY (`assigned_to_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_closed_by` FOREIGN KEY (`closed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  7 => 'CREATE TABLE IF NOT EXISTS `contacts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `organization_id` int NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `job_title` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT \'0\',
  `is_active` tinyint(1) NOT NULL DEFAULT \'1\',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contacts_org` (`organization_id`),
  KEY `idx_contacts_email` (`email`),
  CONSTRAINT `fk_contacts_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  8 => 'CREATE TABLE IF NOT EXISTS `organization_users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `organization_id` int NOT NULL,
  `user_id` int NOT NULL,
  `member_role` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'member\',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_user` (`organization_id`,`user_id`),
  KEY `fk_org_users_user` (`user_id`),
  CONSTRAINT `fk_org_users_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_org_users_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  9 => 'CREATE TABLE IF NOT EXISTS `ticket_messages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ticket_id` int NOT NULL,
  `sender_type` enum(\'CLIENT\',\'AGENT\') COLLATE utf8mb4_unicode_ci NOT NULL,
  `sender_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_internal` tinyint(1) DEFAULT \'0\',
  `visibility` enum(\'PRIVATE_INTERNAL\',\'DISTRIBUTOR\',\'END_CUSTOMER\',\'ALL_PARTICIPANTS\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'ALL_PARTICIPANTS\',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`),
  CONSTRAINT `ticket_messages_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  10 => 'CREATE TABLE IF NOT EXISTS `ticket_attachments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ticket_id` int NOT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `storage_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uploaded_by_user_id` int DEFAULT NULL,
  `visibility` enum(\'PRIVATE_INTERNAL\',\'DISTRIBUTOR\',\'END_CUSTOMER\',\'ALL_PARTICIPANTS\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'ALL_PARTICIPANTS\',
  `file_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uploaded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`),
  CONSTRAINT `ticket_attachments_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  11 => 'CREATE TABLE IF NOT EXISTS `ticket_events` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ticket_id` int NOT NULL,
  `event_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `summary` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actor_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `visibility` enum(\'PRIVATE_INTERNAL\',\'DISTRIBUTOR\',\'END_CUSTOMER\',\'ALL_PARTICIPANTS\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'ALL_PARTICIPANTS\',
  `meta_json` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ticket_events_ticket` (`ticket_id`,`created_at`),
  CONSTRAINT `fk_ticket_events_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  12 => 'CREATE TABLE IF NOT EXISTS `ticket_participants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ticket_id` int NOT NULL,
  `organization_id` int DEFAULT NULL,
  `contact_id` int DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `participant_role` enum(\'requester\',\'distributor\',\'end_customer\',\'prime_agent\',\'observer\') COLLATE utf8mb4_unicode_ci NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT \'1\',
  `can_message` tinyint(1) NOT NULL DEFAULT \'1\',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tp_ticket` (`ticket_id`),
  KEY `fk_tp_org` (`organization_id`),
  KEY `fk_tp_contact` (`contact_id`),
  KEY `fk_tp_user` (`user_id`),
  CONSTRAINT `fk_tp_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tp_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tp_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  13 => 'CREATE TABLE IF NOT EXISTS `access_tokens` (
  `id` int NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` enum(\'ticket_access\',\'file_download\',\'invite\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'ticket_access\',
  `ticket_id` int DEFAULT NULL,
  `attachment_id` int DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `viewer_role` enum(\'end_customer\',\'distributor\',\'prime\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'end_customer\',
  `created_by` int DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_access_tokens_hash` (`token_hash`),
  KEY `idx_access_tokens_ticket` (`ticket_id`),
  KEY `fk_access_tokens_attachment` (`attachment_id`),
  KEY `fk_access_tokens_user` (`created_by`),
  CONSTRAINT `fk_access_tokens_attachment` FOREIGN KEY (`attachment_id`) REFERENCES `ticket_attachments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_access_tokens_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_access_tokens_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  14 => 'CREATE TABLE IF NOT EXISTS `rma_records` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rma_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ticket_id` int NOT NULL,
  `company_organization_id` int DEFAULT NULL,
  `snapshot_json` json DEFAULT NULL,
  `date_issued` date NOT NULL,
  `processed_by` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT \'Kleber Campos\',
  `attention_to` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT \'Decio Júnior\',
  `quantity` int DEFAULT \'1\',
  `po_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason_code` int NOT NULL,
  `action_required` enum(\'Credit\',\'Replace\',\'Repair\') COLLATE utf8mb4_unicode_ci DEFAULT \'Repair\',
  `comments` text COLLATE utf8mb4_unicode_ci,
  `special_comments` text COLLATE utf8mb4_unicode_ci,
  `financial_comments` text COLLATE utf8mb4_unicode_ci,
  `item_returned` enum(\'Yes\',\'No\') COLLATE utf8mb4_unicode_ci DEFAULT \'No\',
  `date_received` date DEFAULT NULL,
  `credit_issued` enum(\'Yes\',\'No\') COLLATE utf8mb4_unicode_ci DEFAULT \'No\',
  `credit_amount` decimal(10,2) DEFAULT NULL,
  `credit_date_issued` date DEFAULT NULL,
  `credit_issued_by` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transaction_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'issued\',
  `version` int NOT NULL DEFAULT \'1\',
  `parent_rma_id` int DEFAULT NULL,
  `revision_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shipping_carrier` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tracking_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `evaluated_at` datetime DEFAULT NULL,
  `evaluation_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rma_number` (`rma_number`),
  KEY `ticket_id` (`ticket_id`),
  CONSTRAINT `rma_records_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  15 => 'CREATE TABLE IF NOT EXISTS `rma_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rma_id` int NOT NULL,
  `line_number` int NOT NULL DEFAULT \'1\',
  `quantity` int NOT NULL DEFAULT \'1\',
  `item_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `po_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason_code` int NOT NULL,
  `action_required` enum(\'Credit\',\'Replace\',\'Repair\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'Repair\',
  `replacement_serial_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rma_items_rma` (`rma_id`,`line_number`),
  CONSTRAINT `fk_rma_items_rma` FOREIGN KEY (`rma_id`) REFERENCES `rma_records` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  16 => 'CREATE TABLE IF NOT EXISTS `notification_outbox` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dedupe_key` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ticket_id` int DEFAULT NULL,
  `event_type` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `template_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `original_recipient_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subject` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body_html` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `body_text` mediumtext COLLATE utf8mb4_unicode_ci,
  `visibility` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum(\'pending\',\'processing\',\'sent\',\'failed\',\'cancelled\') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'pending\',
  `attempts` int NOT NULL DEFAULT \'0\',
  `max_attempts` int NOT NULL DEFAULT \'5\',
  `last_error` text COLLATE utf8mb4_unicode_ci,
  `last_attempt_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `meta_json` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notification_dedupe` (`dedupe_key`),
  KEY `idx_outbox_status_sched` (`status`,`scheduled_at`,`id`),
  KEY `idx_outbox_ticket` (`ticket_id`,`created_at`),
  KEY `idx_outbox_recipient` (`recipient_email`),
  CONSTRAINT `fk_outbox_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
  17 => 'CREATE TABLE IF NOT EXISTS `notification_attempts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outbox_id` bigint unsigned NOT NULL,
  `attempt_no` int NOT NULL,
  `status` enum(\'sent\',\'failed\') COLLATE utf8mb4_unicode_ci NOT NULL,
  `transport_mode` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attempts_outbox` (`outbox_id`,`created_at`),
  CONSTRAINT `fk_attempts_outbox` FOREIGN KEY (`outbox_id`) REFERENCES `notification_outbox` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
);
    }

    public function downSql(): array
    {
        return [];
    }

    public function down(PDO $pdo): void
    {
        // Baseline não é reversível. Não remove tabelas nem dados.
    }
};
