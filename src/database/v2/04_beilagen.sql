-- Ausbaustufe C: persistenter Befund des Beilagen-Prueflaufs.
-- IF NOT EXISTS macht die Migration fuer Neuinstallationen und Wiederholungen sicher.
ALTER TABLE exponat_beilage
  ADD COLUMN IF NOT EXISTS datei_fehlt TINYINT(1) NOT NULL DEFAULT 0
  COMMENT 'Vom Reparaturjob gesetzter physischer Fehlstatus'
  AFTER deleted_at;
