-- Used to slow down password guessing. Only a hash of the email is kept.
CREATE TABLE login_failures (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email_hash CHAR(64)     NOT NULL,
    failed_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_failures_email_time (email_hash, failed_at),
    KEY idx_login_failures_time (failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
