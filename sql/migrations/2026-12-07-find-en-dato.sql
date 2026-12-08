-- "Find en dato" (issue #38): kladder, der ikke vises på årshjulet, og afstemninger om en begivenheds dato.
-- Kan køres flere gange.
ALTER TABLE events ADD COLUMN IF NOT EXISTS hidden TINYINT(1) NOT NULL DEFAULT 0 AFTER rule_nth;

CREATE TABLE IF NOT EXISTS poll_options (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id    INT UNSIGNED NOT NULL,
    start_date  DATE NOT NULL,
    start_time  TIME NULL,
    end_date    DATE NOT NULL,
    end_time    TIME NULL,
    KEY idx_poll_options_event (event_id, start_date),
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS polls (
    event_id          INT UNSIGNED NOT NULL PRIMARY KEY,
    created_by        INT UNSIGNED NULL,
    respond_by        DATE NULL,
    chosen_option_id  INT UNSIGNED NULL,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_polls_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_polls_chosen FOREIGN KEY (chosen_option_id) REFERENCES poll_options(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS poll_invitees (
    event_id     INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    invited_at   TIMESTAMP NULL,
    answered_at  TIMESTAMP NULL,
    comment      VARCHAR(500) NULL,
    PRIMARY KEY (event_id, user_id),
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS poll_answers (
    option_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    answer     ENUM('yes','maybe','no') NOT NULL,
    PRIMARY KEY (option_id, user_id),
    FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
