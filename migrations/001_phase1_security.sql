-- FASE 1 — Segurança e controle de acesso
-- Homologação/local only. Não executar em produção sem backup e aprovação.
-- Uso: mysql -u root prime_support < migrations/001_phase1_security.sql

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'agent') NOT NULL DEFAULT 'agent',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    success TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_login_attempts_email_time (email, attempted_at),
    INDEX idx_login_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS access_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    purpose ENUM('ticket_access', 'file_download', 'invite') NOT NULL DEFAULT 'ticket_access',
    ticket_id INT NULL,
    attachment_id INT NULL,
    email VARCHAR(255) NULL,
    created_by INT NULL,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_access_tokens_hash (token_hash),
    INDEX idx_access_tokens_ticket (ticket_id),
    CONSTRAINT fk_access_tokens_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_access_tokens_attachment FOREIGN KEY (attachment_id) REFERENCES ticket_attachments(id) ON DELETE CASCADE,
    CONSTRAINT fk_access_tokens_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compatível com anexos existentes: storage_key aponta para caminho privado.
-- file_path legado permanece para leitura durante transição.
ALTER TABLE ticket_attachments
    ADD COLUMN storage_key VARCHAR(255) NULL AFTER file_path,
    ADD COLUMN uploaded_by_user_id INT NULL AFTER storage_key,
    ADD COLUMN visibility ENUM('ALL_PARTICIPANTS', 'PRIVATE_INTERNAL') NOT NULL DEFAULT 'ALL_PARTICIPANTS' AFTER uploaded_by_user_id;

ALTER TABLE ticket_attachments
    ADD CONSTRAINT fk_attachments_user FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id) ON DELETE SET NULL;
