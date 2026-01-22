-- Museumsdatenbank – Schema
-- Ziel: MariaDB / MySQL, REST-API-freundlich

CREATE DATABASE IF NOT EXISTS museum
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE museum;

-- Strikter SQL-Modus für saubere Daten
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE';

-- --------------------------------------------------
-- Referenztabellen
-- --------------------------------------------------

CREATE TABLE kategorie (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(255) NOT NULL,
  beschreibung TEXT NULL,

  UNIQUE KEY uq_kategorie_name (name)
) COMMENT='Klassifikation der Exponate';

CREATE TABLE aktenplan (
  aktenzahl INT PRIMARY KEY,
  titel     VARCHAR(255) NOT NULL,
  bemerkung TEXT NULL
) COMMENT='Archivische Ordnung (Aktenplan)';

CREATE TABLE `user` (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('user','admin') NOT NULL DEFAULT 'user',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_user_username (username)
) COMMENT='Benutzer fuer API-Zugriff';

-- --------------------------------------------------
-- Zentrale Exponat-Tabelle
-- --------------------------------------------------

CREATE TABLE exponat (
  id                INT AUTO_INCREMENT PRIMARY KEY,

  inventarnummer    VARCHAR(50) NULL,
  titel             VARCHAR(255) NOT NULL,
  beschreibung      TEXT NULL,

  objekt_typ ENUM(
    'uniform',
    'bewaffnung',
    'ausruestung',
    'fahrzeug',
    'inventar',
    'abzeichen',
    'sonstiges'
  ) NOT NULL COMMENT 'Objektart (Discriminator)',

  kategorie_id      INT NULL,
  aktenzahl         INT NULL,

  epoche ENUM(
    '1848-1918',
    '1918-1938',
    '1938-1945',
    '1945-2005',
    'ab 2006'
  ) NULL DEFAULT NULL COMMENT 'Historische Epoche',

  herkunft          VARCHAR(255) NULL,
  herkunft_jahr     SMALLINT NULL,
  herkunft_notiz    TEXT NULL,

  standort          VARCHAR(255) NULL,
  raum              VARCHAR(255) NULL,
  raum_detail       VARCHAR(255) NULL,

  zustand ENUM('sehr gut','gut','mittel','schlecht')
          NULL DEFAULT NULL COMMENT 'NULL = noch nicht bewertet',
  zustand_notiz     TEXT NULL,

  wert              DECIMAL(12,2) NULL,
  wert_jahr         SMALLINT NULL,
  wert_schaetzer    VARCHAR(255) NULL,
  wert_notiz        TEXT NULL,
  wert_versicherung VARCHAR(255) NULL,

  erstellt_am       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aktualisiert_am   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_exponat_inventarnummer (inventarnummer),

  KEY idx_exponat_objekt_typ (objekt_typ),
  KEY idx_exponat_epoche (epoche),
  KEY idx_exponat_zustand (zustand),
  KEY idx_exponat_kategorie (kategorie_id),
  KEY idx_exponat_aktenplan (aktenzahl),

  CONSTRAINT fk_exponat_kategorie
    FOREIGN KEY (kategorie_id)
    REFERENCES kategorie(id)
    ON DELETE SET NULL,

  CONSTRAINT fk_exponat_aktenplan
    FOREIGN KEY (aktenzahl)
    REFERENCES aktenplan(aktenzahl)
    ON DELETE SET NULL

) COMMENT='Zentrale Exponat-Tabelle';

-- --------------------------------------------------
-- Medien
-- --------------------------------------------------

CREATE TABLE exponat_media (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  exponat_id     INT NOT NULL,

  dateiname      VARCHAR(255) NOT NULL,
  titel          VARCHAR(255) NULL,
  beschreibung   TEXT NULL,

  ist_titelbild  BOOLEAN NOT NULL DEFAULT FALSE,
  titelbild_key  TINYINT AS (CASE WHEN ist_titelbild THEN 1 ELSE NULL END) STORED,
  sortierung     INT NOT NULL DEFAULT 0,

  mime_typ       VARCHAR(100) NULL,
  dateigroesse   INT NULL,

  hochgeladen_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_media_exponat (exponat_id),
  KEY idx_media_titelbild (exponat_id, ist_titelbild),
  UNIQUE KEY uq_media_titelbild (exponat_id, titelbild_key),

  CONSTRAINT fk_media_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE

) COMMENT='Medien (Fotos, Dateien) zu Exponaten';

-- --------------------------------------------------
-- Objektarten (1:1-Detailtabellen)
-- --------------------------------------------------

CREATE TABLE exponat_uniform (
  exponat_id INT PRIMARY KEY,
  art        VARCHAR(255) NULL,
  rang       VARCHAR(255) NULL,
  mannschaft BOOLEAN NULL,
  modell     VARCHAR(255) NULL,
  anmerkung  TEXT NULL,

  CONSTRAINT fk_uniform_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Detaildaten für Uniformen';

CREATE TABLE exponat_bewaffnung (
  exponat_id INT PRIMARY KEY,
  art        VARCHAR(255) NULL,
  modell     VARCHAR(255) NULL,
  anmerkung  TEXT NULL,

  CONSTRAINT fk_bewaffnung_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Detaildaten für Bewaffnung';

CREATE TABLE exponat_ausruestung (
  exponat_id INT PRIMARY KEY,
  tasche            BOOLEAN NULL,
  beleuchtung       BOOLEAN NULL,
  fesselung         BOOLEAN NULL,
  kommunikation     BOOLEAN NULL,
  schutzausruestung BOOLEAN NULL,
  sonstiges         BOOLEAN NULL,
  anmerkung         TEXT NULL,

  CONSTRAINT fk_ausruestung_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Detaildaten für Ausrüstung';

CREATE TABLE exponat_fahrzeug (
  exponat_id INT PRIMARY KEY,
  modell     VARCHAR(255) NULL,
  anmerkung  TEXT NULL,

  CONSTRAINT fk_fahrzeug_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Detaildaten für Fahrzeuge';

CREATE TABLE exponat_inventar (
  exponat_id INT PRIMARY KEY,
  art        VARCHAR(255) NULL,
  modell     VARCHAR(255) NULL,
  anmerkung  TEXT NULL,

  CONSTRAINT fk_inventar_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Detaildaten für Inventar';

CREATE TABLE exponat_abzeichen (
  exponat_id INT PRIMARY KEY,
  art        VARCHAR(255) NULL,
  material   VARCHAR(255) NULL,
  etui       BOOLEAN NULL,
  urkunde    BOOLEAN NULL,
  anmerkung  TEXT NULL,

  CONSTRAINT fk_abzeichen_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Detaildaten für Abzeichen';

CREATE TABLE exponat_sonstiges (
  exponat_id INT PRIMARY KEY,
  beschreibung TEXT NULL,

  CONSTRAINT fk_sonstiges_exponat
    FOREIGN KEY (exponat_id)
    REFERENCES exponat(id)
    ON DELETE CASCADE
) COMMENT='Sonstige Exponate';
