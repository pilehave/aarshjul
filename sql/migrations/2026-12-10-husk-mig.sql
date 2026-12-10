-- "Husk mig på denne enhed" på login-siden. Kan køres flere gange.
CREATE TABLE IF NOT EXISTS remember_tokens (
    selector        CHAR(24) NOT NULL PRIMARY KEY,
    validator_hash  CHAR(64) NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    user_agent      VARCHAR(255) NOT NULL DEFAULT '',
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at    TIMESTAMP NULL,
    expires_at      DATETIME NOT NULL,
    KEY idx_remember_tokens_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
