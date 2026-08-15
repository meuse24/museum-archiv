-- Additive, rueckwaertskompatible Expansion fuer E-Mail-Authentifizierung.
-- Darf mehrfach ausgefuehrt werden (MariaDB 10.3+).
ALTER TABLE benutzer
  ADD COLUMN IF NOT EXISTS email VARCHAR(254) NULL AFTER passwort_hash,
  ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL AFTER email,
  ADD COLUMN IF NOT EXISTS auth_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER email_verified_at,
  MODIFY COLUMN passwort_hash VARCHAR(255) NULL;

CREATE TABLE IF NOT EXISTS benutzer_token (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  benutzer_id    BIGINT UNSIGNED NOT NULL,
  zweck          ENUM('initial_password','email_verification','password_reset') NOT NULL,
  token_hash     BINARY(32) NOT NULL,
  expires_at     DATETIME NOT NULL,
  used_at        DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_benutzer_token_hash (token_hash),
  KEY idx_benutzer_token_status (benutzer_id, zweck, used_at, expires_at),
  CONSTRAINT fk_benutzer_token_benutzer FOREIGN KEY (benutzer_id)
    REFERENCES benutzer(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS schema_migration (
  migration VARCHAR(120) PRIMARY KEY,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migration (migration)
VALUES ('20260815_01_email_auth_expand');
