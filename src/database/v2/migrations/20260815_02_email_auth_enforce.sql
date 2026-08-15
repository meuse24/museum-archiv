-- Vorher muss jedes Konto eine eindeutige, validierte E-Mail besitzen.
ALTER TABLE benutzer
  MODIFY COLUMN email VARCHAR(254) NOT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_benutzer_email (email);

INSERT IGNORE INTO schema_migration (migration)
VALUES ('20260815_02_email_auth_enforce');
