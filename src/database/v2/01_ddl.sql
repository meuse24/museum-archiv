-- =====================================================================
-- Exponatverwaltung Polizeimuseum Vorarlberg
-- DDL — MariaDB 12.1 / InnoDB / utf8mb4_unicode_ci
-- Zugehoerige Dokumentation: ../Data_Migration.md
--
-- Reihenfolge: 01_ddl.sql, danach 02_seed.sql
-- Das Skript ist idempotent aufgebaut (DROP ... IF EXISTS am Anfang).
--
-- ZIELDATENBANK: Das Skript waehlt KEINE Datenbank aus. Sie wird beim
-- Aufruf bestimmt - so laesst sich dasselbe Skript lokal gegen museum_v2
-- und beim Provider gegen eine anders benannte Datenbank fahren.
--   mariadb -u<user> -p --database=<zieldatenbank> < 01_ddl.sql
-- Unter Docker uebernimmt das der Entrypoint ueber MARIADB_DATABASE.
--
-- ACHTUNG: Das Skript loescht am Anfang alle eigenen Tabellen. Ein Lauf
-- gegen die falsche Datenbank vernichtet deren Inhalt. Die Zieldatenbank
-- muss existieren und utf8mb4 / utf8mb4_unicode_ci verwenden:
--   CREATE DATABASE <name> CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--
-- ---------------------------------------------------------------------
-- GRUNDREGEL DIESES SCHEMAS: KEIN "SONSTIGES", KEIN FREITEXT-VENTIL
-- ---------------------------------------------------------------------
-- Alle Auswahllisten sind vom Museum selbst pflegbar. Fehlt ein Wert,
-- wird er in der Liste angelegt - nicht in ein Freitextfeld getippt.
-- Deshalb gibt es weder ein Flag ist_freitext noch Partnerspalten
-- <name>_freitext. Ein NULL-Fremdschluessel bedeutet ausschliesslich
-- "noch nicht erfasst".
--
-- Konsequenz, die das Projekt tragen muss: Die Katalogverwaltung in der
-- Oberflaeche inklusive Zusammenfuehren-Funktion ist Voraussetzung fuer
-- den Erfassungsstart, nicht Kuer. Siehe Data_Migration.md, Kap. 2.4.
--
-- Fliesstext hat genau zwei Orte am Exponat: besonderheit (was ist an
-- dem Stueck bemerkenswert) und anmerkung (interne Notiz zur Erfassung).
-- =====================================================================

SET NAMES utf8mb4;
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE';

-- ---------------------------------------------------------------------
-- Warnung vor Datenverlust
-- ---------------------------------------------------------------------
-- Das Skript loescht gleich alle eigenen Tabellen. Enthaelt die Ziel-
-- datenbank bereits Exponate, verschwinden sie mit. Bewusst nur eine
-- Warnung und kein Abbruch: in der Testphase sind Datensaetze Wegwerf-
-- ware, und ein Skript, das man erst ueberreden muss, hilft niemandem.
-- Ab dem ersten echten Datensatz gilt Data_Migration.md, Kap. 16.5:
-- nur noch Vorwaertsmigrationen unter src/database/v2/migrations/.
DELIMITER //
CREATE PROCEDURE ddl_bestandswarnung()
BEGIN
  DECLARE tabelle_vorhanden INT DEFAULT 0;

  SELECT COUNT(*) INTO tabelle_vorhanden
    FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name = 'exponat';

  IF tabelle_vorhanden > 0 THEN
    SET @vorhandene_exponate = 0;
    SET @zaehlbefehl = 'SELECT COUNT(*) INTO @vorhandene_exponate FROM exponat';
    PREPARE zaehler FROM @zaehlbefehl;
    EXECUTE zaehler;
    DEALLOCATE PREPARE zaehler;

    IF @vorhandene_exponate > 0 THEN
      SELECT CONCAT('*** ACHTUNG *** Die Datenbank ', DATABASE(), ' enthaelt ',
                    @vorhandene_exponate, ' Exponate. Dieses Skript loescht sie',
                    ' samt Beilagen-Eintraegen, Bewertungen und Aenderungshistorie.')
             AS warnung;
      SELECT CONCAT('Dateien unter uploads/beilagen bleiben liegen und werden zu',
                    ' verwaisten Dateien. Aufraeumen mit: php api/bin/beilagen-pruefen.php --apply')
             AS hinweis;
      SELECT CONCAT('Sicherung vorher: php api/bin/nachtlauf.php --ziel=<pfad>')
             AS empfehlung;
      -- SQLSTATE-Klasse 01 ist eine Warnung, kein Fehler: das Skript laeuft weiter.
      SIGNAL SQLSTATE '01000'
        SET MESSAGE_TEXT = 'DDL loescht vorhandene Erfassungsdaten';
    END IF;
  END IF;
END//
DELIMITER ;

CALL ddl_bestandswarnung();
DROP PROCEDURE ddl_bestandswarnung;

-- ---------------------------------------------------------------------
-- Aufraeumen (Reihenfolge: abhaengige zuerst)
-- ---------------------------------------------------------------------
DROP VIEW IF EXISTS v_exponat_konsistenz;
DROP VIEW IF EXISTS v_exponat_unvollstaendig;
DROP VIEW IF EXISTS v_exponat_aktueller_wert;
DROP VIEW IF EXISTS v_exponat_detailzeile;
DROP VIEW IF EXISTS v_freitext_belegung;          -- entfaellt mit den Freitext-Ventilen
DROP VIEW IF EXISTS v_exponat_detail_konsistenz;  -- Vorgaengerin von v_exponat_konsistenz

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS
  exponat_generisch, exponat_fahrzeug, exponat_sonstiges,
  exponat_datentraeger, exponat_bildmedium, exponat_akte,
  exponat_chronik, exponat_druckwerk,
  exponat_inventar, exponat_bewaffnung, exponat_ausruestung,
  exponat_dienstgradabzeichen, exponat_uniform, exponat_abzeichen,
  exponat_beilage, exponat_wert_historie, exponat_aenderung,
  exponat_dienstgrad, exponat_darstellung, exponat_ausruestungsart,
  exponat_verwendungsgruppe, exponat_zustandsanmerkung, exponat_epoche,
  exponat,
  katalog_dienstgrad_gruppe, katalog_dienstgrad, katalog_verwendungsgruppe,
  katalog_datentraegerart, katalog_darstellung, katalog_dienststelle,
  katalog_sachzuordnung, katalog_inventarart, katalog_waffenart,
  katalog_taschenart, katalog_ausruestungsart, katalog_abzeichentraeger,
  katalog_uniformart, katalog_abzeichenmaterial, katalog_abzeichenart,
  aktenplan, katalog_schaetzer, katalog_zustandsanmerkung, katalog_zustand,
  katalog_herkunftsart, katalog_verfuegbarkeit, katalog_ablage,
  katalog_raum, katalog_standort, katalog_epoche, katalog_detailtyp,
  katalog_zuordnung, nummernkreis, schema_migration, benutzer_token, benutzer;
SET FOREIGN_KEY_CHECKS = 1;


-- =====================================================================
-- 1  SYSTEMTABELLEN
-- =====================================================================

CREATE TABLE benutzer (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  benutzername   VARCHAR(50)  NOT NULL,
  passwort_hash  VARCHAR(255) NULL,
  email          VARCHAR(254) NOT NULL,
  email_verified_at DATETIME NULL,
  auth_version   INT UNSIGNED NOT NULL DEFAULT 1,
  anzeigename    VARCHAR(120) NULL,
  rolle          ENUM('erfasser','admin') NOT NULL DEFAULT 'erfasser'
                 COMMENT 'ENUM zulaessig: Rollenmodell der Anwendung, aendert sich nur mit Code',
  aktiv          TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at     DATETIME     NULL,
  UNIQUE KEY uq_benutzer_name (benutzername),
  UNIQUE KEY uq_benutzer_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Anmeldung an der REST-API';

CREATE TABLE benutzer_token (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Einmalige Einladungs-, Verifizierungs- und Passwort-Reset-Tokens';

CREATE TABLE schema_migration (
  migration      VARCHAR(120) PRIMARY KEY,
  applied_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Journal der ausschliesslich vorwaerts laufenden Migrationen';

-- Diese Migrationen sind im Neuaufbau bereits enthalten. Der Eintrag sorgt
-- dafuer, dass derselbe Schema-Preflight fuer Neuinstallationen und
-- vorwaerts migrierte Bestandsdatenbanken gilt.
INSERT INTO schema_migration (migration) VALUES
  ('20260815_01_email_auth_expand'),
  ('20260815_02_email_auth_enforce');

-- Race-freie Vergabe der Objektnummer: SELECT ... FOR UPDATE in derselben
-- Transaktion wie der INSERT in exponat. Siehe Data_Migration.md, Kap. 8.
--
-- Der Jahreskreis legt sich beim ersten Zugriff selbst an (INSERT IGNORE vor
-- dem FOR UPDATE), damit am 1. Januar kein administrativer Eingriff noetig
-- ist. Das Jahr kommt IMMER aus YEAR(CURDATE()) der Datenbank, nie aus der
-- PHP-Laufzeit - sonst kann ein Webserver mit abweichender Zeitzone in den
-- falschen Kreis schreiben.
CREATE TABLE nummernkreis (
  kreis         VARCHAR(30)     NOT NULL PRIMARY KEY COMMENT 'z. B. objekt-2026',
  praefix       VARCHAR(20)     NOT NULL             COMMENT 'z. B. EXP-2026-',
  letzter_wert  INT UNSIGNED    NOT NULL DEFAULT 0,
  stellen       TINYINT UNSIGNED NOT NULL DEFAULT 4
                COMMENT 'Mindestbreite. LPAD kuerzt nicht: ab 10000 waechst die Nummer auf 5 Stellen',
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fortlaufende Nummernvergabe, transaktionssicher, selbstanlegend';


-- =====================================================================
-- 2  GLOBALE KATALOGE
--    Einheitliches Muster: code (stabiler Schluessel fuer Backend/Seed),
--    bezeichnung (vom Museum aenderbar), sortierung, aktiv, Soft-Delete.
--    Kein ist_freitext - siehe Grundregel im Kopf.
-- =====================================================================

CREATE TABLE katalog_zuordnung (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_zuordnung_code (code),
  KEY idx_zuordnung_sort (aktiv, sortierung)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Oberste Gliederungsebene laut Sheet (8 Werte) - reine UI-Gruppierung';

-- Der Detailtyp ist der Diskriminator: er bestimmt, welche 1:1-Detailtabelle
-- gefuellt wird. detail_tabelle = NULL bedeutet: dieser Detailtyp hat keine
-- eigenen Felder, es entsteht keine Detailzeile (z. B. Fahrzeuge, Sonstiges).
--
-- ACHTUNG: detail_tabelle ist ein Katalogfeld und damit potenziell durch
-- Fachanwender veraenderbar. Der Wert darf NIEMALS in SQL interpoliert und
-- NIEMALS an das Frontend ausgeliefert werden. Das Backend bildet
-- katalog_detailtyp.code ueber eine fest einkompilierte Allowlist auf die
-- Tabelle ab; diese Spalte dient ausschliesslich der Dokumentation und dem
-- Abgleich gegen die Allowlist. Siehe Data_Migration.md, Kap. 12.3.
CREATE TABLE katalog_detailtyp (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zuordnung_id    BIGINT UNSIGNED NOT NULL,
  code            VARCHAR(60)  NOT NULL,
  bezeichnung     VARCHAR(150) NOT NULL,
  detail_tabelle  VARCHAR(64)  NULL
                  COMMENT 'Nur Doku/Abgleich - nie in SQL interpolieren; NULL = keine Detailzeile',
  sortierung      SMALLINT     NOT NULL DEFAULT 100,
  aktiv           TINYINT(1)   NOT NULL DEFAULT 1,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at      DATETIME     NULL,
  UNIQUE KEY uq_detailtyp_code (code),
  KEY idx_detailtyp_zuordnung (zuordnung_id, aktiv, sortierung),
  CONSTRAINT fk_detailtyp_zuordnung FOREIGN KEY (zuordnung_id)
    REFERENCES katalog_zuordnung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Zweite Gliederungsebene und CTI-Diskriminator';

-- Zusammengefuehrter Epochenkatalog (Grundmaske + Foto/Karte), zweistufig.
CREATE TABLE katalog_epoche (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id    BIGINT UNSIGNED NULL,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_epoche_code (code),
  KEY idx_epoche_parent (parent_id, sortierung),
  CONSTRAINT fk_epoche_parent FOREIGN KEY (parent_id) REFERENCES katalog_epoche(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Epochen, zweistufig (Oberepoche -> Untergliederung)';

-- --- Standortkaskade: echte Orte, nicht Ortsarten ---------------------
CREATE TABLE katalog_standort (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_standort_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Gebaeude / Dienststelle';

CREATE TABLE katalog_raum (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  standort_id  BIGINT UNSIGNED NOT NULL,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_raum_code (code),
  KEY idx_raum_standort (standort_id, aktiv, sortierung),
  CONSTRAINT fk_raum_standort FOREIGN KEY (standort_id) REFERENCES katalog_standort(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Raum innerhalb eines Standorts';

CREATE TABLE katalog_ablage (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  raum_id      BIGINT UNSIGNED NOT NULL,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_ablage_code (code),
  KEY idx_ablage_raum (raum_id, aktiv, sortierung),
  CONSTRAINT fk_ablage_raum FOREIGN KEY (raum_id) REFERENCES katalog_raum(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Moebel/Behaeltnis innerhalb eines Raums';

-- "Leihgabe" und "Restauration" stehen im Sheet unter Raum, sind aber
-- Vorgangszustaende: das Exponat behaelt seinen Lagerplatz.
CREATE TABLE katalog_verfuegbarkeit (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_verfuegbarkeit_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vorgangszustand: im Bestand / verliehen / in Restauration';

CREATE TABLE katalog_herkunftsart (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_herkunftsart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Erwerbsart laut Sheet A37-B44';

CREATE TABLE katalog_zustand (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_zustand_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Erhaltungsgrad I-IV';

CREATE TABLE katalog_zustandsanmerkung (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_zustandsanmerkung_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Maengel, Mehrfachnennung. Neue Maengelart = neuer Eintrag, kein Freitext';

CREATE TABLE katalog_schaetzer (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_schaetzer_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Wertermittler';

-- Mannschaft / Dienstfuehrung / Offizier - im Sheet "Untergliederung hier immer"
CREATE TABLE katalog_verwendungsgruppe (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL,
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_verwendungsgruppe_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Mannschaft / Dienstfuehrung / Offizier';

CREATE TABLE katalog_dienstgrad (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(60)  NOT NULL,
  bezeichnung  VARCHAR(150) NOT NULL COMMENT 'Kurzform, z. B. BezInsp',
  langtext     VARCHAR(150) NULL     COMMENT 'Langform, z. B. Bezirksinspektor',
  sortierung   SMALLINT     NOT NULL DEFAULT 100,
  aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  UNIQUE KEY uq_dienstgrad_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dienstgrade, gruppenunabhaengig. Deckt auch "Rang" ab (Sheet G61, E86/F87)';

-- GrInsp gehoert historisch zu Dienstfuehrung UND Mannschaft -> m:n.
CREATE TABLE katalog_dienstgrad_gruppe (
  dienstgrad_id        BIGINT UNSIGNED NOT NULL,
  verwendungsgruppe_id BIGINT UNSIGNED NOT NULL,
  sortierung           SMALLINT NOT NULL DEFAULT 100,
  PRIMARY KEY (dienstgrad_id, verwendungsgruppe_id),
  KEY idx_dgg_gruppe (verwendungsgruppe_id, sortierung),
  CONSTRAINT fk_dgg_dienstgrad FOREIGN KEY (dienstgrad_id)
    REFERENCES katalog_dienstgrad(id) ON DELETE CASCADE,
  CONSTRAINT fk_dgg_gruppe FOREIGN KEY (verwendungsgruppe_id)
    REFERENCES katalog_verwendungsgruppe(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Zuordnung Dienstgrad -> Verwendungsgruppe (n:m)';

-- Aktenplan der Bundesgendarmerie (Kanzleiordnung), fuer Detailtyp "Akten"
CREATE TABLE aktenplan (
  aktenzahl   INT UNSIGNED NOT NULL PRIMARY KEY,
  titel       VARCHAR(255) NOT NULL,
  bemerkung   TEXT NULL,
  aktiv       TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at  DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Archivische Ordnung laut Kanzleiordnung';


-- =====================================================================
-- 3  DETAILKATALOGE (dritte Ebene: Art / Auspraegung)
-- =====================================================================

CREATE TABLE katalog_abzeichenart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_abzeichenart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_abzeichenmaterial (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_abzeichenmaterial_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Metall / Stoff (Sheet E54, nur bei Funktionsabzeichen)';

-- Ein Katalog fuer Uniform, Kopfbedeckung und Zubehoer; ueber detailtyp_id
-- filtert das Dropdown auf die passenden Werte.
CREATE TABLE katalog_uniformart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  detailtyp_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_uniformart_code (code),
  KEY idx_uniformart_detailtyp (detailtyp_id, aktiv, sortierung),
  CONSTRAINT fk_uniformart_detailtyp FOREIGN KEY (detailtyp_id)
    REFERENCES katalog_detailtyp(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_abzeichentraeger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_abzeichentraeger_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kragen / Hemd / Mantel / Zubehoer (Sheet E77-E81)';

CREATE TABLE katalog_ausruestungsart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  hat_unterart TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Auswahl aus katalog_taschenart',
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_ausruestungsart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_taschenart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_taschenart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_waffenart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_waffenart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_inventarart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_inventarart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_sachzuordnung (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_sachzuordnung_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Sachgebiet fuer Buch und Zeitung (Sheet K153-L161)';

CREATE TABLE katalog_dienststelle (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_dienststelle_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='GP / BGK / GAK / LGK-Abt. (Sheet F163-G167)';

CREATE TABLE katalog_darstellung (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_darstellung_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bildinhalt bei Fotos, Mehrfachnennung (Sheet K172-L179)';

CREATE TABLE katalog_datentraegerart (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL, bezeichnung VARCHAR(150) NOT NULL,
  sortierung SMALLINT NOT NULL DEFAULT 100, aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_datentraegerart_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Film / Video / EDV-Traeger (Sheet E197-E199, dort mit ??? markiert)';


-- =====================================================================
-- 4  KERNTABELLE EXPONAT
--    NOT NULL nur auf objektnummer, zuordnung_id und detailtyp_id.
--
--    modell und anmerkung liegen HIER und nicht in den 11 Detailtabellen:
--    Sie sind laut Sheet (Spalten N/Q) bei praktisch jedem Detailtyp
--    vorgesehen, inhaltlich identisch, und nur an dieser Stelle vom
--    FULLTEXT-Index erfasst. Welche Felder die Maske je Detailtyp zeigt,
--    steuert das Frontend - wie bei den Pflichtfeldern.
--
--    Ein Freitextfeld "rang" gibt es NICHT. Das Sheet nennt bei der
--    Uniform "Rang: Freitext" (G61) und beim Dienstgradabzeichen
--    "Rang: Freitext oder Auswahl" (F87) - entschieden wurde die Auswahl:
--    Raenge stehen in katalog_dienstgrad und haengen ueber
--    exponat_dienstgrad am Objekt. Fehlt ein Rang, wird er im Katalog
--    angelegt. Sonst waere "rang" das letzte Feld, in dem dieselbe
--    Angabe an zwei Stellen landen kann und die Haelfte davon nicht
--    auswertbar ist.
-- =====================================================================

CREATE TABLE exponat (
  id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

  objektnummer         VARCHAR(50)  NOT NULL COMMENT 'EXP-JJJJ-NNNN, aus nummernkreis',
  bezeichnung          VARCHAR(255) NULL     COMMENT 'Kurzbezeichnung fuer Liste und Suche',

  -- Klassifikation: zuordnung_id ist redundant zu detailtyp.zuordnung_id,
  -- wird aber mitgefuehrt, damit Listenfilter ohne JOIN auskommen.
  zuordnung_id         BIGINT UNSIGNED NOT NULL,
  detailtyp_id         BIGINT UNSIGNED NOT NULL,

  -- Standort: alle drei Ebenen am Exponat, damit Teilangaben moeglich sind.
  -- NULL bedeutet ausschliesslich "noch nicht erfasst".
  standort_id          BIGINT UNSIGNED NULL,
  raum_id              BIGINT UNSIGNED NULL,
  ablage_id            BIGINT UNSIGNED NULL,
  ablage_fach          VARCHAR(100) NULL COMMENT 'Fach-/Schubladennummer, Freitext laut Sheet J31',
  verfuegbarkeit_id    BIGINT UNSIGNED NULL,

  -- Herkunft
  herkunftsart_id      BIGINT UNSIGNED NULL,
  herkunft_name        VARCHAR(255) NULL COMMENT 'Geber/Verkaeufer, Sheet D37-D44',
  herkunft_jahr        SMALLINT UNSIGNED NULL,
  herkunft_akte        VARCHAR(100) NULL,

  -- Zustand
  zustand_id           BIGINT UNSIGNED NULL,

  -- Sonstige Grunddaten
  ist_versichert       TINYINT(1)   NULL COMMENT 'NULL = nicht erhoben',

  -- Aus den Detailtabellen zusammengefuehrt (Sheet Spalten N und Q)
  modell               VARCHAR(255) NULL COMMENT 'Sheet Spalte N, bei nahezu allen Detailtypen',

  -- Fliesstext: genau zwei Felder, klar abgegrenzt
  besonderheit         TEXT NULL COMMENT 'Was ist an diesem Stueck bemerkenswert (Sheet I47)',
  anmerkung            TEXT NULL COMMENT 'Interne Notiz zur Erfassung (Sheet Spalte Q)',

  -- Systemfelder
  erfassungs_status    ENUM('entwurf','abgeschlossen') NOT NULL DEFAULT 'entwurf'
                       COMMENT 'ENUM zulaessig: Wertevorrat ist Anwendungslogik, nicht Fachpflege',
  version              INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'optimistische Sperre',
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by           BIGINT UNSIGNED NULL,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by           BIGINT UNSIGNED NULL,
  deleted_at           DATETIME NULL,

  UNIQUE KEY uq_exponat_objektnummer (objektnummer),

  KEY idx_exponat_zuordnung   (zuordnung_id),
  KEY idx_exponat_detailtyp   (detailtyp_id),
  KEY idx_exponat_standort    (standort_id, raum_id, ablage_id),
  KEY idx_exponat_zustand     (zustand_id),
  KEY idx_exponat_herkunft    (herkunftsart_id),
  KEY idx_exponat_verfuegbar  (verfuegbarkeit_id),
  KEY idx_exponat_liste       (deleted_at, erfassungs_status, zuordnung_id),
  KEY idx_exponat_geaendert   (updated_at),
  FULLTEXT KEY ft_exponat_suche (bezeichnung, modell, besonderheit, anmerkung),

  CONSTRAINT chk_exponat_herkunft_jahr
    CHECK (herkunft_jahr IS NULL OR herkunft_jahr BETWEEN 1800 AND 2200),

  CONSTRAINT fk_exponat_zuordnung  FOREIGN KEY (zuordnung_id)      REFERENCES katalog_zuordnung(id),
  CONSTRAINT fk_exponat_detailtyp  FOREIGN KEY (detailtyp_id)      REFERENCES katalog_detailtyp(id),
  CONSTRAINT fk_exponat_standort   FOREIGN KEY (standort_id)       REFERENCES katalog_standort(id),
  CONSTRAINT fk_exponat_raum       FOREIGN KEY (raum_id)           REFERENCES katalog_raum(id),
  CONSTRAINT fk_exponat_ablage     FOREIGN KEY (ablage_id)         REFERENCES katalog_ablage(id),
  CONSTRAINT fk_exponat_verfuegbar FOREIGN KEY (verfuegbarkeit_id) REFERENCES katalog_verfuegbarkeit(id),
  CONSTRAINT fk_exponat_herkunft   FOREIGN KEY (herkunftsart_id)   REFERENCES katalog_herkunftsart(id),
  CONSTRAINT fk_exponat_zustand    FOREIGN KEY (zustand_id)        REFERENCES katalog_zustand(id),
  CONSTRAINT fk_exponat_creator    FOREIGN KEY (created_by)        REFERENCES benutzer(id),
  CONSTRAINT fk_exponat_editor     FOREIGN KEY (updated_by)        REFERENCES benutzer(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Grunddaten jedes Exponats';


-- =====================================================================
-- 5  MEHRFACHNENNUNGEN (m:n)
--    Reine Verknuepfungstabellen. Fehlt ein Wert, wird er im Katalog
--    angelegt - deshalb keine Freitextspalten.
-- =====================================================================

CREATE TABLE exponat_epoche (
  exponat_id BIGINT UNSIGNED NOT NULL,
  epoche_id  BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, epoche_id),
  KEY idx_ee_epoche (epoche_id),
  CONSTRAINT fk_ee_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_ee_epoche  FOREIGN KEY (epoche_id)  REFERENCES katalog_epoche(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Epochen des Exponats (auch Foto-/Kartenepoche)';

CREATE TABLE exponat_zustandsanmerkung (
  exponat_id           BIGINT UNSIGNED NOT NULL,
  zustandsanmerkung_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, zustandsanmerkung_id),
  KEY idx_eza_katalog (zustandsanmerkung_id),
  CONSTRAINT fk_eza_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_eza_katalog FOREIGN KEY (zustandsanmerkung_id) REFERENCES katalog_zustandsanmerkung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Maengel, Mehrfachnennung (Sheet M37-M40)';

CREATE TABLE exponat_verwendungsgruppe (
  exponat_id           BIGINT UNSIGNED NOT NULL,
  verwendungsgruppe_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, verwendungsgruppe_id),
  KEY idx_evg_gruppe (verwendungsgruppe_id),
  CONSTRAINT fk_evg_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_evg_gruppe  FOREIGN KEY (verwendungsgruppe_id) REFERENCES katalog_verwendungsgruppe(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Mannschaft/Dienstfuehrung/Offizier - gilt fuer alle Uniform-Detailtypen';

CREATE TABLE exponat_ausruestungsart (
  exponat_id         BIGINT UNSIGNED NOT NULL,
  ausruestungsart_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, ausruestungsart_id),
  KEY idx_eaa_katalog (ausruestungsart_id),
  CONSTRAINT fk_eaa_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_eaa_katalog FOREIGN KEY (ausruestungsart_id) REFERENCES katalog_ausruestungsart(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Sheet G109: "mehrfache Nennung moeglich"';

CREATE TABLE exponat_darstellung (
  exponat_id     BIGINT UNSIGNED NOT NULL,
  darstellung_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, darstellung_id),
  KEY idx_ed_katalog (darstellung_id),
  CONSTRAINT fk_ed_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_ed_katalog FOREIGN KEY (darstellung_id) REFERENCES katalog_darstellung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bildinhalt bei Fotos, Mehrfachnennung';

CREATE TABLE exponat_dienstgrad (
  exponat_id    BIGINT UNSIGNED NOT NULL,
  dienstgrad_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, dienstgrad_id),
  KEY idx_edg_katalog (dienstgrad_id),
  CONSTRAINT fk_edg_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_edg_katalog FOREIGN KEY (dienstgrad_id) REFERENCES katalog_dienstgrad(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dargestellte Dienstgrade. Einziger Ort fuer "Rang" - kein Freitextfeld';


-- =====================================================================
-- 6  WERT, BEILAGEN, AENDERUNGSHISTORIE
-- =====================================================================

CREATE TABLE exponat_wert_historie (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exponat_id         BIGINT UNSIGNED NOT NULL,
  betrag_eur         DECIMAL(12,2) NOT NULL,
  bewertungsjahr     SMALLINT UNSIGNED NOT NULL,
  schaetzer_id       BIGINT UNSIGNED NULL,
  anmerkung          TEXT NULL COMMENT 'Notiz zur Bewertung, z. B. historische Fremdwaehrung',
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by         BIGINT UNSIGNED NULL,
  KEY idx_wert_exponat (exponat_id, bewertungsjahr DESC, created_at DESC),
  CONSTRAINT chk_wert_jahr CHECK (bewertungsjahr BETWEEN 1900 AND 2200),
  CONSTRAINT chk_wert_betrag CHECK (betrag_eur >= 0),
  CONSTRAINT fk_wert_exponat   FOREIGN KEY (exponat_id)   REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_wert_schaetzer FOREIGN KEY (schaetzer_id) REFERENCES katalog_schaetzer(id),
  CONSTRAINT fk_wert_creator   FOREIGN KEY (created_by)   REFERENCES benutzer(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bewertungshistorie, immer in Euro';

CREATE TABLE exponat_beilage (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exponat_id     BIGINT UNSIGNED NOT NULL,
  -- Der physische Pfad wird aus exponat_id abgeleitet, NICHT aus der
  -- Objektnummer. Damit erzwingt eine korrigierte Objektnummer keine
  -- Dateisystemoperation - siehe Data_Migration.md, Kap. 9.
  relativer_pfad VARCHAR(400) NOT NULL COMMENT 'beilagen/000/000001/ (aus exponat_id)',
  dateiname      VARCHAR(255) NOT NULL COMMENT 'unveraenderlicher UUIDv4-Name + Endung',
  originalname   VARCHAR(255) NULL     COMMENT 'Name beim Upload, nur fuer den Download',
  mime_typ       VARCHAR(100) NULL,
  dateigroesse   BIGINT UNSIGNED NULL,
  pruefsumme     CHAR(64) NULL COMMENT 'SHA-256, erkennt Duplikate und verwaiste Dateien',
  beschriftung   TEXT NULL COMMENT 'Titel bzw. Bildunterschrift - ein Feld, nicht zwei',
  urheber        VARCHAR(255) NULL,
  aufnahmedatum  DATE NULL,
  sortierung     SMALLINT NOT NULL DEFAULT 100,
  deleted_at     DATETIME NULL,
  datei_fehlt    TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Vom Reparaturjob gesetzter physischer Fehlstatus',
  ist_titelbild  TINYINT(1) NOT NULL DEFAULT 0,
  -- STORED generated column statt Trigger: erzwingt HOECHSTENS ein aktives
  -- Titelbild je Exponat, weil NULL-Werte in einem UNIQUE-Index nicht
  -- kollidieren. deleted_at muss eingehen, sonst blockiert eine soft
  -- geloeschte Beilage dauerhaft jedes neue Titelbild.
  -- "Mindestens ein Titelbild" prueft v_exponat_unvollstaendig.
  titelbild_key  TINYINT UNSIGNED
                 AS (IF(ist_titelbild = 1 AND deleted_at IS NULL, 1, NULL)) STORED,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by     BIGINT UNSIGNED NULL,
  UNIQUE KEY uq_beilage_titelbild (exponat_id, titelbild_key),
  UNIQUE KEY uq_beilage_datei (exponat_id, dateiname),
  KEY idx_beilage_exponat (exponat_id, sortierung),
  CONSTRAINT fk_beilage_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_beilage_creator FOREIGN KEY (created_by) REFERENCES benutzer(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fotos und Dokumente als Dateipfad, keine BLOBs';

CREATE TABLE exponat_aenderung (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exponat_id   BIGINT UNSIGNED NOT NULL,
  benutzer_id  BIGINT UNSIGNED NULL,
  aktion       ENUM('anlage','aenderung','abschluss','loeschung','wiederherstellung') NOT NULL,
  geaendert_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- MariaDB: JSON ist LONGTEXT + json_valid()-CHECK, kein Binaerformat.
  -- Einzige JSON-Spalte im Schema, bewusst nicht auswertbar.
  aenderungen  LONGTEXT NULL
               COMMENT 'JSON-Diff je Feld - nur Anzeige, nie Filterkriterium'
               CHECK (aenderungen IS NULL OR json_valid(aenderungen)),
  KEY idx_aenderung_exponat (exponat_id, geaendert_am DESC),
  CONSTRAINT fk_aenderung_exponat  FOREIGN KEY (exponat_id)  REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_aenderung_benutzer FOREIGN KEY (benutzer_id) REFERENCES benutzer(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Einfache Aenderungshistorie';


-- =====================================================================
-- 7  CTI-DETAILTABELLEN
--    Hoechstens eine Zeile je Exponat, bestimmt durch katalog_detailtyp.
--    Enthalten nur noch echte Fachfelder - modell und anmerkung liegen
--    an exponat, Raenge an exponat_dienstgrad.
--
--    Detailtypen ohne eigene Fachfelder (Fahrzeuge, Sonstiges, Sonstiges
--    Papier/Daten) haben detail_tabelle = NULL und erzeugen gar keine
--    Detailzeile. Ihre Angaben stehen vollstaendig in den Grunddaten.
-- =====================================================================

CREATE TABLE exponat_abzeichen (
  exponat_id      BIGINT UNSIGNED PRIMARY KEY,
  abzeichenart_id BIGINT UNSIGNED NULL,
  material_id     BIGINT UNSIGNED NULL COMMENT 'nur bei Funktionsabzeichen (Metall/Stoff)',
  hat_etui        TINYINT(1) NULL,
  hat_urkunde     TINYINT(1) NULL,
  CONSTRAINT fk_dt_abz_exponat  FOREIGN KEY (exponat_id)      REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_abz_art      FOREIGN KEY (abzeichenart_id) REFERENCES katalog_abzeichenart(id),
  CONSTRAINT fk_dt_abz_material FOREIGN KEY (material_id)     REFERENCES katalog_abzeichenmaterial(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exponat_uniform (
  exponat_id    BIGINT UNSIGNED PRIMARY KEY,
  uniformart_id BIGINT UNSIGNED NULL,
  CONSTRAINT fk_dt_uni_exponat FOREIGN KEY (exponat_id)    REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_uni_art     FOREIGN KEY (uniformart_id) REFERENCES katalog_uniformart(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Detailtypen Uniform, Kopfbedeckung, Zubehoer';

CREATE TABLE exponat_dienstgradabzeichen (
  exponat_id BIGINT UNSIGNED PRIMARY KEY,
  traeger_id BIGINT UNSIGNED NULL,
  ist_paar   TINYINT(1) NULL,
  seite      ENUM('links','rechts') NULL COMMENT 'nur relevant wenn ist_paar = 0',
  CONSTRAINT chk_dga_seite CHECK (seite IS NULL OR ist_paar IS NULL OR ist_paar = 0),
  CONSTRAINT fk_dt_dga_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_dga_traeger FOREIGN KEY (traeger_id) REFERENCES katalog_abzeichentraeger(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dienstgrade selbst ueber exponat_dienstgrad (Mehrfachnennung)';

CREATE TABLE exponat_ausruestung (
  exponat_id    BIGINT UNSIGNED PRIMARY KEY,
  taschenart_id BIGINT UNSIGNED NULL COMMENT 'nur wenn Art = Taschen',
  CONSTRAINT fk_dt_aus_exponat FOREIGN KEY (exponat_id)    REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_aus_tasche  FOREIGN KEY (taschenart_id) REFERENCES katalog_taschenart(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Arten selbst ueber exponat_ausruestungsart (Mehrfachnennung)';

CREATE TABLE exponat_bewaffnung (
  exponat_id   BIGINT UNSIGNED PRIMARY KEY,
  waffenart_id BIGINT UNSIGNED NULL,
  CONSTRAINT fk_dt_bew_exponat FOREIGN KEY (exponat_id)   REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_bew_art     FOREIGN KEY (waffenart_id) REFERENCES katalog_waffenart(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exponat_inventar (
  exponat_id     BIGINT UNSIGNED PRIMARY KEY,
  inventarart_id BIGINT UNSIGNED NULL,
  CONSTRAINT fk_dt_inv_exponat FOREIGN KEY (exponat_id)     REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_inv_art     FOREIGN KEY (inventarart_id) REFERENCES katalog_inventarart(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exponat_druckwerk (
  exponat_id       BIGINT UNSIGNED PRIMARY KEY,
  werktitel        VARCHAR(255) NULL COMMENT 'Titel des Buchs/der Zeitschrift, nicht des Exponats',
  autor            VARCHAR(255) NULL,
  erscheinungsjahr SMALLINT UNSIGNED NULL,
  auflage          VARCHAR(100) NULL,
  ausgabe_nr_monat VARCHAR(100) NULL COMMENT 'nur Zeitung/Zeitschrift (Sheet F187)',
  ist_gebunden     TINYINT(1) NULL   COMMENT 'nur Zeitung/Zeitschrift (Sheet G187)',
  sachzuordnung_id BIGINT UNSIGNED NULL,
  CONSTRAINT chk_druckwerk_jahr CHECK (erscheinungsjahr IS NULL OR erscheinungsjahr BETWEEN 1500 AND 2200),
  CONSTRAINT fk_dt_dw_exponat FOREIGN KEY (exponat_id)       REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_dw_sach    FOREIGN KEY (sachzuordnung_id) REFERENCES katalog_sachzuordnung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Detailtypen Buch und Zeitung/Zeitschrift (gleiche Feldstruktur)';

CREATE TABLE exponat_chronik (
  exponat_id           BIGINT UNSIGNED PRIMARY KEY,
  dienststelle_id      BIGINT UNSIGNED NULL,
  band                 VARCHAR(100) NULL,
  -- NICHT "beilagen": das meint hier eingelegte Karten/Fotos IM Band und
  -- hat nichts mit der Tabelle exponat_beilage (Uploads) zu tun.
  enthaltene_beilagen  VARCHAR(255) NULL COMMENT 'Im Band enthaltene Karten, Fotos etc. (Sheet I164)',
  ist_original         TINYINT(1) NULL   COMMENT '1 = Original, 0 = Kopie',
  CONSTRAINT fk_dt_chr_exponat FOREIGN KEY (exponat_id)      REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_chr_dst     FOREIGN KEY (dienststelle_id) REFERENCES katalog_dienststelle(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exponat_akte (
  exponat_id  BIGINT UNSIGNED PRIMARY KEY,
  aktenzahl   INT UNSIGNED NULL COMMENT 'FK auf Aktenplan der Bundesgendarmerie',
  aktennummer VARCHAR(100) NULL COMMENT 'Freitext laut Sheet L169',
  KEY idx_akte_aktenplan (aktenzahl),
  CONSTRAINT fk_dt_akt_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_akt_plan    FOREIGN KEY (aktenzahl)  REFERENCES aktenplan(aktenzahl)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exponat_bildmedium (
  exponat_id BIGINT UNSIGNED PRIMARY KEY,
  ist_farbe  TINYINT(1) NULL COMMENT '1 = Farbe, 0 = Schwarzweiss',
  CONSTRAINT fk_dt_bild_exponat FOREIGN KEY (exponat_id) REFERENCES exponat(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Epoche ueber exponat_epoche, Darstellung ueber exponat_darstellung';

CREATE TABLE exponat_datentraeger (
  exponat_id         BIGINT UNSIGNED PRIMARY KEY,
  datentraegerart_id BIGINT UNSIGNED NULL,
  CONSTRAINT fk_dt_dtr_exponat FOREIGN KEY (exponat_id)         REFERENCES exponat(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_dtr_art     FOREIGN KEY (datentraegerart_id) REFERENCES katalog_datentraegerart(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- 8  VIEWS
--
--    Rueckgrat der Qualitaetssicherung. Sie laufen als Wartungs- und
--    Reportabfragen, nicht im Erfassungspfad; UNION-Views werden von
--    MariaDB als TEMPTABLE materialisiert, was bei wenigen tausend
--    Datensaetzen unkritisch ist.
--
--    Die frueheren Zweige "freitext_ohne_erlaubnis" und
--    "sonstiges_ohne_freitext" sowie die Hilfsview v_freitext_belegung
--    entfallen ersatzlos: Ohne Freitext-Ventile gibt es nichts zu pruefen.
-- =====================================================================

-- --- Hilfsview: wo liegt tatsaechlich eine Detailzeile? ---------------
CREATE VIEW v_exponat_detailzeile AS
  SELECT exponat_id, 'exponat_abzeichen'            AS tabelle FROM exponat_abzeichen
  UNION ALL SELECT exponat_id, 'exponat_uniform'              FROM exponat_uniform
  UNION ALL SELECT exponat_id, 'exponat_dienstgradabzeichen'  FROM exponat_dienstgradabzeichen
  UNION ALL SELECT exponat_id, 'exponat_ausruestung'          FROM exponat_ausruestung
  UNION ALL SELECT exponat_id, 'exponat_bewaffnung'           FROM exponat_bewaffnung
  UNION ALL SELECT exponat_id, 'exponat_inventar'             FROM exponat_inventar
  UNION ALL SELECT exponat_id, 'exponat_druckwerk'            FROM exponat_druckwerk
  UNION ALL SELECT exponat_id, 'exponat_chronik'              FROM exponat_chronik
  UNION ALL SELECT exponat_id, 'exponat_akte'                 FROM exponat_akte
  UNION ALL SELECT exponat_id, 'exponat_bildmedium'           FROM exponat_bildmedium
  UNION ALL SELECT exponat_id, 'exponat_datentraeger'         FROM exponat_datentraeger;

-- --- Aktueller Schaetzwert je Exponat ---------------------------------
-- Eindeutigkeit durch Tie-Breaker: Jahr, dann Erfassungszeitpunkt, dann id.
CREATE VIEW v_exponat_aktueller_wert AS
SELECT w.*
FROM exponat_wert_historie w
WHERE w.id = (
  SELECT w2.id
  FROM exponat_wert_historie w2
  WHERE w2.exponat_id = w.exponat_id
  ORDER BY w2.bewertungsjahr DESC, w2.created_at DESC, w2.id DESC
  LIMIT 1
);

-- --- Vollstaendigkeit ABGESCHLOSSENER Datensaetze ---------------------
-- Entwuerfe duerfen unvollstaendig sein - das ist ihr Zweck.
-- fehlende_felder = fachlich zwingend, hinweise = empfohlen.
CREATE VIEW v_exponat_unvollstaendig AS
SELECT
  e.id,
  e.objektnummer,
  e.bezeichnung,
  dt.bezeichnung AS detailtyp,
  CONCAT_WS(', ',
    IF(e.bezeichnung IS NULL OR e.bezeichnung = '', 'Bezeichnung', NULL),
    IF(e.standort_id     IS NULL, 'Standort', NULL),
    IF(e.zustand_id      IS NULL, 'Zustand',  NULL),
    IF(e.herkunftsart_id IS NULL, 'Herkunft', NULL),
    IF(NOT EXISTS (SELECT 1 FROM exponat_epoche ee WHERE ee.exponat_id = e.id), 'Epoche', NULL),
    IF(dt.detail_tabelle IS NOT NULL
       AND NOT EXISTS (SELECT 1 FROM v_exponat_detailzeile dz WHERE dz.exponat_id = e.id),
       'Detaildaten', NULL),
    CASE dt.code
      WHEN 'dt_abzeichen'           THEN IF(ab.abzeichenart_id IS NULL, 'Art des Abzeichens', NULL)
      WHEN 'dt_uniform'             THEN IF(un.uniformart_id IS NULL, 'Art der Uniform', NULL)
      WHEN 'dt_kopfbedeckung'       THEN IF(un.uniformart_id IS NULL, 'Art der Kopfbedeckung', NULL)
      WHEN 'dt_uniformzubehoer'     THEN IF(un.uniformart_id IS NULL, 'Art des Zubehoers', NULL)
      WHEN 'dt_dienstgradabzeichen' THEN CONCAT_WS(', ',
             IF(dga.traeger_id IS NULL, 'Traeger', NULL),
             IF(dga.ist_paar IS NULL, 'Paar ja/nein', NULL),
             IF(NOT EXISTS (SELECT 1 FROM exponat_dienstgrad x WHERE x.exponat_id = e.id), 'Dienstgrad', NULL))
      WHEN 'dt_ausruestung' THEN IF(NOT EXISTS (SELECT 1 FROM exponat_ausruestungsart x WHERE x.exponat_id = e.id), 'Art der Ausruestung', NULL)
      WHEN 'dt_bewaffnung'   THEN IF(bw.waffenart_id   IS NULL, 'Art der Waffe', NULL)
      WHEN 'dt_inventar'     THEN IF(iv.inventarart_id IS NULL, 'Art des Inventars', NULL)
      WHEN 'dt_buch'         THEN IF(dw.werktitel IS NULL OR dw.werktitel = '', 'Titel des Buchs', NULL)
      WHEN 'dt_zeitung'      THEN IF(dw.erscheinungsjahr IS NULL, 'Jahr', NULL)
      WHEN 'dt_chronik'      THEN IF(ch.dienststelle_id IS NULL, 'Dienststelle', NULL)
      WHEN 'dt_akte'         THEN IF(ak.aktenzahl IS NULL AND (ak.aktennummer IS NULL OR ak.aktennummer = ''), 'Aktenzahl oder Nummer', NULL)
      WHEN 'dt_foto'         THEN IF(bm.ist_farbe IS NULL, 'Farbe/SW', NULL)
      WHEN 'dt_karte'        THEN IF(bm.ist_farbe IS NULL, 'Farbe/SW', NULL)
      WHEN 'dt_datentraeger' THEN IF(dtr.datentraegerart_id IS NULL, 'Art des Datentraegers', NULL)
      -- Detailtypen ohne eigene Tabelle: die Beschreibung steht in den Grunddaten
      WHEN 'dt_fahrzeug'          THEN IF((e.modell IS NULL OR e.modell = '') AND (e.anmerkung IS NULL OR e.anmerkung = ''), 'Beschreibung des Fahrzeugs', NULL)
      WHEN 'dt_sonstiges'         THEN IF(e.anmerkung IS NULL OR e.anmerkung = '', 'Beschreibung', NULL)
      WHEN 'dt_papier_sonstiges'  THEN IF(e.anmerkung IS NULL OR e.anmerkung = '', 'Beschreibung', NULL)
      ELSE NULL
    END
  ) AS fehlende_felder,
  CONCAT_WS(', ',
    IF(NOT EXISTS (SELECT 1 FROM exponat_beilage b
                    WHERE b.exponat_id = e.id AND b.ist_titelbild = 1 AND b.deleted_at IS NULL),
       'kein Titelbild', NULL),
    IF(NOT EXISTS (SELECT 1 FROM exponat_wert_historie w WHERE w.exponat_id = e.id),
       'keine Bewertung', NULL)
  ) AS hinweise
FROM exponat e
JOIN katalog_detailtyp dt ON dt.id = e.detailtyp_id
LEFT JOIN exponat_abzeichen            ab  ON ab.exponat_id  = e.id
LEFT JOIN exponat_uniform              un  ON un.exponat_id  = e.id
LEFT JOIN exponat_dienstgradabzeichen  dga ON dga.exponat_id = e.id
LEFT JOIN exponat_bewaffnung           bw  ON bw.exponat_id  = e.id
LEFT JOIN exponat_inventar             iv  ON iv.exponat_id  = e.id
LEFT JOIN exponat_druckwerk            dw  ON dw.exponat_id  = e.id
LEFT JOIN exponat_chronik              ch  ON ch.exponat_id  = e.id
LEFT JOIN exponat_akte                 ak  ON ak.exponat_id  = e.id
LEFT JOIN exponat_bildmedium           bm  ON bm.exponat_id  = e.id
LEFT JOIN exponat_datentraeger         dtr ON dtr.exponat_id = e.id
WHERE e.deleted_at IS NULL
  AND e.erfassungs_status = 'abgeschlossen'
HAVING fehlende_felder <> '' OR hinweise <> '';

-- --- Fachliche Konsistenz --------------------------------------------
-- Deckt alle Invarianten ab, die weder Fremdschluessel noch CHECK
-- erzwingen koennen. Muss im Normalbetrieb leer sein.
CREATE VIEW v_exponat_konsistenz AS
  -- 1  Zuordnung passt nicht zum Detailtyp
  SELECT e.id AS exponat_id, e.objektnummer, 'zuordnung_passt_nicht_zum_detailtyp' AS pruefung,
         CONCAT('exponat.zuordnung_id=', e.zuordnung_id, ' vs. detailtyp.zuordnung_id=', d.zuordnung_id) AS befund
    FROM exponat e JOIN katalog_detailtyp d ON d.id = e.detailtyp_id
   WHERE e.deleted_at IS NULL AND e.zuordnung_id <> d.zuordnung_id
  UNION ALL
  -- 2  Raum gehoert nicht zum gewaehlten Standort
  SELECT e.id, e.objektnummer, 'raum_gehoert_nicht_zum_standort',
         CONCAT('raum_id=', e.raum_id, ' liegt in standort_id=', r.standort_id)
    FROM exponat e JOIN katalog_raum r ON r.id = e.raum_id
   WHERE e.deleted_at IS NULL AND e.standort_id IS NOT NULL AND r.standort_id <> e.standort_id
  UNION ALL
  -- 3  Ablage gehoert nicht zum gewaehlten Raum
  SELECT e.id, e.objektnummer, 'ablage_gehoert_nicht_zum_raum',
         CONCAT('ablage_id=', e.ablage_id, ' liegt in raum_id=', a.raum_id)
    FROM exponat e JOIN katalog_ablage a ON a.id = e.ablage_id
   WHERE e.deleted_at IS NULL AND e.raum_id IS NOT NULL AND a.raum_id <> e.raum_id
  UNION ALL
  -- 4  Luecke in der Kaskade: tiefere Ebene ohne die daruberliegende
  SELECT e.id, e.objektnummer, 'standortkaskade_unvollstaendig',
         CONCAT_WS(' ', IF(e.raum_id   IS NOT NULL AND e.standort_id IS NULL, 'Raum ohne Standort;',   NULL),
                        IF(e.ablage_id IS NOT NULL AND e.raum_id     IS NULL, 'Ablage ohne Raum;',     NULL))
    FROM exponat e
   WHERE e.deleted_at IS NULL
     AND ((e.raum_id IS NOT NULL AND e.standort_id IS NULL)
       OR (e.ablage_id IS NOT NULL AND e.raum_id IS NULL))
  UNION ALL
  -- 5  Detailzeile fehlt, obwohl der Detailtyp eine verlangt
  SELECT e.id, e.objektnummer, 'detailzeile_fehlt', d.detail_tabelle
    FROM exponat e JOIN katalog_detailtyp d ON d.id = e.detailtyp_id
   WHERE e.deleted_at IS NULL AND e.erfassungs_status = 'abgeschlossen'
     AND d.detail_tabelle IS NOT NULL
     AND NOT EXISTS (SELECT 1 FROM v_exponat_detailzeile dz WHERE dz.exponat_id = e.id)
  UNION ALL
  -- 6  Detailzeile vorhanden, obwohl der Detailtyp keine kennt, oder in
  --    der falschen Tabelle
  SELECT e.id, e.objektnummer, 'detailzeile_in_falscher_tabelle',
         CONCAT('gefunden in ', dz.tabelle, ', erwartet ', COALESCE(d.detail_tabelle, 'keine'))
    FROM exponat e
    JOIN katalog_detailtyp d ON d.id = e.detailtyp_id
    JOIN v_exponat_detailzeile dz ON dz.exponat_id = e.id
   WHERE e.deleted_at IS NULL
     AND (d.detail_tabelle IS NULL OR dz.tabelle <> d.detail_tabelle)
  UNION ALL
  -- 7  Exponat hat Zeilen in mehreren Detailtabellen
  SELECT e.id, e.objektnummer, 'mehrere_detailzeilen', GROUP_CONCAT(dz.tabelle ORDER BY dz.tabelle)
    FROM exponat e JOIN v_exponat_detailzeile dz ON dz.exponat_id = e.id
   WHERE e.deleted_at IS NULL
   GROUP BY e.id, e.objektnummer
  HAVING COUNT(*) > 1
  UNION ALL
  -- 8  Uniformart gehoert nicht zum Detailtyp des Exponats
  SELECT e.id, e.objektnummer, 'uniformart_passt_nicht_zum_detailtyp',
         CONCAT('uniformart gehoert zu detailtyp_id=', ua.detailtyp_id, ', Exponat hat ', e.detailtyp_id)
    FROM exponat e
    JOIN exponat_uniform u ON u.exponat_id = e.id
    JOIN katalog_uniformart ua ON ua.id = u.uniformart_id
   WHERE e.deleted_at IS NULL AND ua.detailtyp_id <> e.detailtyp_id
  UNION ALL
  -- 9  Taschenart gesetzt, obwohl "Taschen" nicht ausgewaehlt ist
  SELECT e.id, e.objektnummer, 'taschenart_ohne_auswahl_taschen',
         CONCAT('taschenart_id=', a.taschenart_id)
    FROM exponat e JOIN exponat_ausruestung a ON a.exponat_id = e.id
   WHERE e.deleted_at IS NULL AND a.taschenart_id IS NOT NULL
     AND NOT EXISTS (
       SELECT 1 FROM exponat_ausruestungsart x
        JOIN katalog_ausruestungsart k ON k.id = x.ausruestungsart_id
       WHERE x.exponat_id = e.id AND k.hat_unterart = 1)
  UNION ALL
  -- 10 Abzeichenmaterial gesetzt, obwohl kein Funktionsabzeichen
  SELECT e.id, e.objektnummer, 'material_ohne_funktionsabzeichen', k.bezeichnung
    FROM exponat e
    JOIN exponat_abzeichen ab ON ab.exponat_id = e.id
    JOIN katalog_abzeichenart k ON k.id = ab.abzeichenart_id
   WHERE e.deleted_at IS NULL AND ab.material_id IS NOT NULL AND k.code <> 'ab_funktionsabzeichen'
  UNION ALL
  -- 11 Dienstgrad passt zu keiner Verwendungsgruppe des Exponats
  SELECT e.id, e.objektnummer, 'dienstgrad_passt_nicht_zur_verwendungsgruppe', dg.bezeichnung
    FROM exponat e
    JOIN exponat_dienstgrad ed ON ed.exponat_id = e.id
    JOIN katalog_dienstgrad dg ON dg.id = ed.dienstgrad_id
   WHERE e.deleted_at IS NULL
     AND EXISTS (SELECT 1 FROM exponat_verwendungsgruppe v WHERE v.exponat_id = e.id)
     AND NOT EXISTS (
       SELECT 1 FROM exponat_verwendungsgruppe v
        JOIN katalog_dienstgrad_gruppe g
          ON g.verwendungsgruppe_id = v.verwendungsgruppe_id AND g.dienstgrad_id = dg.id
       WHERE v.exponat_id = e.id)
  UNION ALL
  -- 12 Katalogwert stillgelegt oder soft geloescht, aber noch referenziert
  --    (kein Fehler, sondern Pflegehinweis)
  SELECT e.id, e.objektnummer, 'referenzierter_katalogwert_inaktiv', 'exponat.detailtyp_id'
    FROM exponat e JOIN katalog_detailtyp d ON d.id = e.detailtyp_id
   WHERE e.deleted_at IS NULL AND (d.aktiv = 0 OR d.deleted_at IS NOT NULL);
