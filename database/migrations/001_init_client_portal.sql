CREATE TABLE IF NOT EXISTS client_account (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(255) NOT NULL,
  login VARCHAR(128) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active', 'blocked') NOT NULL DEFAULT 'active',
  locale VARCHAR(8) NOT NULL DEFAULT 'en',
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS client_account_tag (
  client_id BIGINT UNSIGNED NOT NULL,
  racktables_tag_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (client_id, racktables_tag_id),
  CONSTRAINT fk_client_account_tag_client
    FOREIGN KEY (client_id) REFERENCES client_account(id)
    ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS client_auth_log (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NULL,
  login VARCHAR(128) NOT NULL,
  action ENUM('login_success', 'login_failed', 'logout') NOT NULL,
  ip_address VARCHAR(64) NOT NULL,
  user_agent VARCHAR(512) NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_client_auth_log_login_created_at (login, created_at),
  INDEX idx_client_auth_log_client_id_created_at (client_id, created_at)
);

CREATE TABLE IF NOT EXISTS client_ipmi_action_log (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  server_id BIGINT UNSIGNED NOT NULL,
  action ENUM('status', 'on', 'off', 'cycle', 'reset') NOT NULL,
  result ENUM('success', 'failed', 'timeout', 'denied') NOT NULL,
  details TEXT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  INDEX idx_client_ipmi_action_log_client_id_requested_at (client_id, requested_at),
  INDEX idx_client_ipmi_action_log_server_id_requested_at (server_id, requested_at)
);

CREATE TABLE IF NOT EXISTS client_ssh_session_log (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  server_id BIGINT UNSIGNED NOT NULL,
  session_id VARCHAR(128) NOT NULL,
  result ENUM('opened', 'closed', 'failed') NOT NULL,
  details TEXT NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  INDEX idx_client_ssh_session_log_client_id_started_at (client_id, started_at),
  INDEX idx_client_ssh_session_log_server_id_started_at (server_id, started_at)
);
