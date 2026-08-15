-- Verifiziert den reproduzierbaren Neuaufbau des v2-Schemas (52 Tabellen).
-- Geprueft wird immer die beim Aufruf gewaehlte Datenbank (DATABASE()),
-- nie ein fest verdrahteter Name.
-- Das Skript wird nach DDL und Seed ausgefuehrt und bricht die
-- Docker-Initialisierung bei einer unvollstaendigen Datenbank ab.

SET NAMES utf8mb4;

DELIMITER //

CREATE PROCEDURE verify_museum_v2()
BEGIN
  DECLARE actual_tables INT DEFAULT 0;
  DECLARE actual_views INT DEFAULT 0;
  DECLARE actual_catalog_values INT DEFAULT 0;
  DECLARE actual_rank_mappings INT DEFAULT 0;
  DECLARE actual_aktenplan_values INT DEFAULT 0;
  DECLARE actual_consistency_errors INT DEFAULT 0;
  DECLARE actual_incomplete_exhibits INT DEFAULT 0;
  DECLARE actual_email_columns INT DEFAULT 0;
  DECLARE actual_email_index INT DEFAULT 0;
  DECLARE actual_email_migrations INT DEFAULT 0;
  DECLARE actual_frastanz_values INT DEFAULT 0;

  SELECT COUNT(*) INTO actual_tables
  FROM information_schema.tables
  WHERE table_schema = DATABASE()
    AND table_type = 'BASE TABLE';

  SELECT COUNT(*) INTO actual_views
  FROM information_schema.views
  WHERE table_schema = DATABASE();

  SELECT SUM(anzahl) INTO actual_catalog_values
  FROM (
    SELECT COUNT(*) AS anzahl FROM katalog_zuordnung
    UNION ALL SELECT COUNT(*) FROM katalog_detailtyp
    UNION ALL SELECT COUNT(*) FROM katalog_epoche
    UNION ALL SELECT COUNT(*) FROM katalog_standort
    UNION ALL SELECT COUNT(*) FROM katalog_raum
    UNION ALL SELECT COUNT(*) FROM katalog_ablage
    UNION ALL SELECT COUNT(*) FROM katalog_verfuegbarkeit
    UNION ALL SELECT COUNT(*) FROM katalog_herkunftsart
    UNION ALL SELECT COUNT(*) FROM katalog_zustand
    UNION ALL SELECT COUNT(*) FROM katalog_zustandsanmerkung
    UNION ALL SELECT COUNT(*) FROM katalog_schaetzer
    UNION ALL SELECT COUNT(*) FROM katalog_verwendungsgruppe
    UNION ALL SELECT COUNT(*) FROM katalog_dienstgrad
    UNION ALL SELECT COUNT(*) FROM katalog_abzeichenart
    UNION ALL SELECT COUNT(*) FROM katalog_abzeichenmaterial
    UNION ALL SELECT COUNT(*) FROM katalog_uniformart
    UNION ALL SELECT COUNT(*) FROM katalog_abzeichentraeger
    UNION ALL SELECT COUNT(*) FROM katalog_ausruestungsart
    UNION ALL SELECT COUNT(*) FROM katalog_taschenart
    UNION ALL SELECT COUNT(*) FROM katalog_waffenart
    UNION ALL SELECT COUNT(*) FROM katalog_inventarart
    UNION ALL SELECT COUNT(*) FROM katalog_sachzuordnung
    UNION ALL SELECT COUNT(*) FROM katalog_dienststelle
    UNION ALL SELECT COUNT(*) FROM katalog_darstellung
    UNION ALL SELECT COUNT(*) FROM katalog_datentraegerart
  ) catalog_counts;

  SELECT COUNT(*) INTO actual_rank_mappings
  FROM katalog_dienstgrad_gruppe;

  SELECT COUNT(*) INTO actual_aktenplan_values
  FROM aktenplan;

  SELECT COUNT(*) INTO actual_consistency_errors
  FROM v_exponat_konsistenz;

  SELECT COUNT(*) INTO actual_incomplete_exhibits
  FROM v_exponat_unvollstaendig;

  SELECT COUNT(*) INTO actual_email_columns
  FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'benutzer'
    AND (
      (column_name = 'email' AND column_type = 'varchar(254)' AND is_nullable = 'NO')
      OR column_name = 'email_verified_at'
      OR (column_name = 'auth_version' AND is_nullable = 'NO')
      OR (column_name = 'passwort_hash' AND is_nullable = 'YES')
    );

  SELECT COUNT(*) INTO actual_email_index
  FROM information_schema.statistics
  WHERE table_schema = DATABASE()
    AND table_name = 'benutzer'
    AND index_name = 'uq_benutzer_email'
    AND column_name = 'email'
    AND non_unique = 0;

  SELECT COUNT(*) INTO actual_email_migrations
  FROM schema_migration
  WHERE migration IN (
    '20260815_01_email_auth_expand',
    '20260815_02_email_auth_enforce'
  );

  SELECT COUNT(*) INTO actual_frastanz_values
  FROM katalog_standort
  WHERE code = 'st_frastanz'
    AND bezeichnung = 'Vorarlberger Museumswelt Frastanz - Ausstellung'
    AND sortierung = 5
    AND aktiv = 1
    AND deleted_at IS NULL;

  IF actual_tables <> 52 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: expected 52 tables';
  END IF;

  IF actual_views <> 4 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: expected 4 views';
  END IF;

  IF actual_email_columns <> 4 OR actual_email_index <> 1 OR actual_email_migrations <> 2 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: email authentication schema incomplete';
  END IF;

  IF actual_catalog_values <> 181 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: expected 181 catalog values';
  END IF;

  IF actual_frastanz_values <> 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: Frastanz location missing or incorrect';
  END IF;

  IF actual_rank_mappings <> 16 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: expected 16 rank mappings';
  END IF;

  IF actual_aktenplan_values <> 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: expected the Aktenplan placeholder';
  END IF;

  IF actual_consistency_errors <> 0 OR actual_incomplete_exhibits <> 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'schema verification failed: seed data violates a check view';
  END IF;

  SELECT
    actual_tables AS tabellen,
    actual_views AS views,
    actual_catalog_values AS katalogwerte,
    actual_rank_mappings AS dienstgrad_zuordnungen,
    actual_aktenplan_values AS aktenplanwerte,
    'OK' AS status;
END//

DELIMITER ;

CALL verify_museum_v2();
DROP PROCEDURE verify_museum_v2;
