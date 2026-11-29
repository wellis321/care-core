-- Outgoing email: a log of every attempt (never the message itself), forgotten-password requests, and when a password last changed
-- (so sessions opened with an older password stop working).
ALTER TABLE users ADD COLUMN password_changed_at DATETIME NULL AFTER password_hash;

CREATE TABLE email_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NULL,
    kind            VARCHAR(40)  NOT NULL,
    recipient       VARCHAR(190) NOT NULL,
    subject         VARCHAR(200) NOT NULL,
    ok              TINYINT(1)   NOT NULL,
    error           VARCHAR(300) NULL,
    sent_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_email_log_org (organisation_id, id),
    CONSTRAINT fk_email_log_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One row per request, whether or not a link was sent (the count is the limit on asking). The link itself is never stored, only its hash.
CREATE TABLE password_resets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NULL,
    email       VARCHAR(190) NOT NULL,
    ip          VARCHAR(45)  NOT NULL,
    token_hash  CHAR(64)     NULL,
    expires_at  DATETIME     NULL,
    used_at     DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pwreset_token (token_hash),
    KEY idx_pwreset_email (email, created_at),
    KEY idx_pwreset_ip (ip, created_at),
    CONSTRAINT fk_pwreset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;
