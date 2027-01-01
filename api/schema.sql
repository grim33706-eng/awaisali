-- Portfolio API database schema (MySQL 5.7+ / MariaDB 10.3+).
-- Import once: mysql -u USER -p DATABASE < schema.sql  (or via phpMyAdmin → Import)

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS chat_conversations (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_token     CHAR(64)      NOT NULL,
    ip_hash           CHAR(64)      NOT NULL,
    user_agent        VARCHAR(255)  NULL,
    project_category  VARCHAR(60)   NULL,
    requirements      LONGTEXT      NULL,  -- JSON: requirements collected so far
    last_estimate     LONGTEXT      NULL,  -- JSON: latest estimate shown
    pending_inquiry   LONGTEXT      NULL,  -- JSON: inquiry awaiting the visitor's confirmation
    pending_note      TEXT          NULL,  -- note for the AI on the next turn (e.g. inquiry saved)
    api_history       LONGTEXT      NULL,  -- full Claude message history, append-only
    message_count     INT UNSIGNED  NOT NULL DEFAULT 0,
    input_tokens      INT UNSIGNED  NOT NULL DEFAULT 0,
    output_tokens     INT UNSIGNED  NOT NULL DEFAULT 0,
    created_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session_token (session_token),
    KEY idx_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id  INT UNSIGNED  NOT NULL,
    role             ENUM('user','assistant','tool','system') NOT NULL,
    content          TEXT          NOT NULL,
    tool_name        VARCHAR(60)   NULL,
    metadata         LONGTEXT      NULL,   -- JSON
    created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_conversation (conversation_id),
    CONSTRAINT fk_messages_conversation FOREIGN KEY (conversation_id)
        REFERENCES chat_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_inquiries (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference         VARCHAR(16)   NOT NULL,
    conversation_id   INT UNSIGNED  NULL,
    name              VARCHAR(120)  NOT NULL,
    email             VARCHAR(160)  NOT NULL,
    phone             VARCHAR(40)   NULL,
    project_category  VARCHAR(60)   NULL,
    description       TEXT          NOT NULL,
    features          TEXT          NULL,
    budget            VARCHAR(120)  NULL,
    timeline          VARCHAR(160)  NULL,
    estimate          LONGTEXT      NULL,   -- JSON snapshot of the estimate shown
    status            ENUM('new','contacted','closed') NOT NULL DEFAULT 'new',
    email_sent        TINYINT(1)    NOT NULL DEFAULT 0,
    ip_hash           CHAR(64)      NOT NULL,
    created_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reference (reference),
    KEY idx_created (created_at),
    CONSTRAINT fk_inquiries_conversation FOREIGN KEY (conversation_id)
        REFERENCES chat_conversations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120)  NOT NULL,
    email       VARCHAR(160)  NOT NULL,
    topic       VARCHAR(60)   NULL,
    message     TEXT          NOT NULL,
    email_sent  TINYINT(1)    NOT NULL DEFAULT 0,
    ip_hash     CHAR(64)      NOT NULL,
    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket        VARCHAR(40)   NOT NULL,
    ip_hash       CHAR(64)      NOT NULL,
    window_start  INT UNSIGNED  NOT NULL,
    hits          INT UNSIGNED  NOT NULL DEFAULT 0,
    PRIMARY KEY (bucket, ip_hash, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
