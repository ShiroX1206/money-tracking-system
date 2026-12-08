-- Apply to an existing Money Tracking System database after updating the app.
-- Safe to re-run: table additions use CREATE TABLE IF NOT EXISTS and the
-- foreign-key changes drop/re-add the same named constraints.
CREATE TABLE IF NOT EXISTS api_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 label VARCHAR(80) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 revoked_at TIMESTAMP NULL,
 CONSTRAINT fk_token_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS api_token_policies (
 token_id BIGINT UNSIGNED PRIMARY KEY,
 scope ENUM('read','write','read_write') NOT NULL DEFAULT 'read',
 expires_at DATETIME NOT NULL,
 CONSTRAINT fk_token_policy_token FOREIGN KEY(token_id) REFERENCES api_tokens(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO api_token_policies(token_id,scope,expires_at)
SELECT id,'read_write',DATE_ADD(NOW(),INTERVAL 30 DAY) FROM api_tokens WHERE revoked_at IS NULL;

CREATE TABLE IF NOT EXISTS integration_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 event_type VARCHAR(80) NOT NULL,
 payload JSON NOT NULL,
 status ENUM('pending','processed','failed') NOT NULL DEFAULT 'pending',
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 processed_at TIMESTAMP NULL,
 INDEX idx_event_status_created(status,created_at),
 CONSTRAINT fk_event_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS integration_metrics (
 event_id BIGINT UNSIGNED PRIMARY KEY,
 transaction_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 transaction_type ENUM('income','expense') NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 transaction_date DATE NOT NULL,
 processed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_metric_user_date(user_id,transaction_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS import_batches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 file_hash CHAR(64) NOT NULL,
 original_name VARCHAR(255) NOT NULL,
 imported_rows INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_import_user_hash(user_id,file_hash),
 CONSTRAINT fk_import_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 action VARCHAR(80) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_audit_user_date(user_id,created_at)
) ENGINE=InnoDB;

-- Keep category cleanup consistent with user deletion. The application also
-- deletes transactions/budgets before categories, so this is safe for old data.
ALTER TABLE transactions DROP FOREIGN KEY fk_tx_category;
ALTER TABLE transactions ADD CONSTRAINT fk_tx_category FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE CASCADE;
ALTER TABLE budgets DROP FOREIGN KEY fk_budget_category;
ALTER TABLE budgets ADD CONSTRAINT fk_budget_category FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE CASCADE;
