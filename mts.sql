CREATE DATABASE IF NOT EXISTS money_tracking_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE money_tracking_system;

CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('user','admin') NOT NULL DEFAULT 'user',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 name VARCHAR(80) NOT NULL,
 type ENUM('income','expense') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_category_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 UNIQUE KEY uq_category_owner_name_type(user_id,name,type)
) ENGINE=InnoDB;

CREATE TABLE transactions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 transaction_type ENUM('income','expense') NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 description VARCHAR(255) NULL,
 transaction_date DATE NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_tx_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_tx_category FOREIGN KEY(category_id) REFERENCES categories(id),
 INDEX idx_tx_user_date(user_id,transaction_date)
) ENGINE=InnoDB;

CREATE TABLE budgets (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 month TINYINT UNSIGNED NOT NULL,
 year SMALLINT UNSIGNED NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 CONSTRAINT fk_budget_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_budget_category FOREIGN KEY(category_id) REFERENCES categories(id),
 UNIQUE KEY uq_budget(user_id,category_id,month,year)
) ENGINE=InnoDB;

CREATE TABLE savings_goals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL,
 target_amount DECIMAL(12,2) NOT NULL,
 current_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 target_date DATE NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_goal_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Opaque API tokens are shown once at creation; only their SHA-256 hash is stored.
CREATE TABLE api_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 label VARCHAR(80) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 revoked_at TIMESTAMP NULL,
 CONSTRAINT fk_token_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Lightweight durable integration queue (outbox) for local publish/subscribe demos.
CREATE TABLE integration_events (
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

INSERT INTO categories(user_id,name,type) VALUES
(NULL,'Salary','income'),(NULL,'Business','income'),(NULL,'Other Income','income'),
(NULL,'Food','expense'),(NULL,'Transportation','expense'),(NULL,'Bills','expense'),
(NULL,'Education','expense'),(NULL,'Shopping','expense'),(NULL,'Health','expense'),
(NULL,'Entertainment','expense'),(NULL,'Other Expense','expense');
