-- =====================================================================
-- Exponatverwaltung Polizeimuseum Vorarlberg
-- Seed aller Katalogtabellen mit den Werten aus dem Excel-Sheet
-- Voraussetzung: 01_ddl.sql wurde gegen dieselbe Datenbank ausgefuehrt.
-- Die Datenbank wird beim Aufruf bestimmt, nicht im Skript festgelegt.
--
-- KEINE "Sonstiges"-Ventile. Das Sheet vermerkt sie an vielen Stellen,
-- weil der Auftraggeber beim Notieren nicht wusste, dass die Listen in
-- der Anwendung jederzeit erweitert werden koennen. Fehlt ein Wert, wird
-- er in der Liste angelegt - damit bleibt er auswertbar.
--
-- Zwei Ausnahmen, die KEINE Ventile sind, sondern echte Restkategorien:
--   katalog_zuordnung 'Sonstiges'  (Sheet B27)
--   katalog_detailtyp 'Sonstiges'  (Sheet B138) und
--                     'Sonstiges (Papier/Daten)' (Sheet C201)
-- Eine Sammlung braucht ein Fach fuer Kuriositaeten; man legt nicht fuer
-- jedes Einzelstueck eine neue Zuordnung mit eigener Detailtabelle an.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Nummernkreis
-- ---------------------------------------------------------------------
INSERT INTO nummernkreis (kreis, praefix, letzter_wert, stellen) VALUES
  ('objekt-2026', 'EXP-2026-', 0, 4);

-- ---------------------------------------------------------------------
-- Zuordnung (Sheet A21-B28) - oberste Gliederungsebene
-- ---------------------------------------------------------------------
INSERT INTO katalog_zuordnung (code, bezeichnung, sortierung) VALUES
  ('ehre_abzeichen', 'Ehren/Abzeichen', 10),
  ('uniformierung',  'Uniformierung',  20),
  ('ausruestung',    'Ausrüstung',     30),
  ('bewaffnung',     'Bewaffnung',     40),
  ('inventar',       'Inventar',       50),
  ('fahrzeuge',      'Fahrzeuge',      60),
  ('papier_daten',   'Papier/Daten',   70),
  ('sonstiges',      'Sonstiges',      80);   -- Restkategorie, kein Ventil

-- ---------------------------------------------------------------------
-- Detailtyp - CTI-Diskriminator, steuert die Zieltabelle
-- detail_tabelle NULL = keine eigenen Fachfelder, keine Detailzeile
-- ---------------------------------------------------------------------
INSERT INTO katalog_detailtyp (zuordnung_id, code, bezeichnung, detail_tabelle, sortierung)
SELECT z.id, v.code, v.bezeichnung, v.detail_tabelle, v.sortierung
FROM (
  SELECT 'ehre_abzeichen' AS zcode, 'dt_abzeichen' AS code, 'Ehren/Abzeichen' AS bezeichnung, 'exponat_abzeichen' AS detail_tabelle, 10 AS sortierung UNION ALL
  SELECT 'uniformierung', 'dt_uniform',            'Uniform',                 'exponat_uniform',            10 UNION ALL
  SELECT 'uniformierung', 'dt_kopfbedeckung',      'Kopfbedeckung',           'exponat_uniform',            20 UNION ALL
  SELECT 'uniformierung', 'dt_dienstgradabzeichen','Dienstgradabzeichen',     'exponat_dienstgradabzeichen',30 UNION ALL
  SELECT 'uniformierung', 'dt_uniformzubehoer',    'Zubehör',                 'exponat_uniform',            40 UNION ALL
  SELECT 'ausruestung',   'dt_ausruestung',        'Ausrüstung',              'exponat_ausruestung',        10 UNION ALL
  SELECT 'bewaffnung',    'dt_bewaffnung',         'Bewaffnung',              'exponat_bewaffnung',         10 UNION ALL
  SELECT 'inventar',      'dt_inventar',           'Inventar',                'exponat_inventar',           10 UNION ALL
  -- Fahrzeuge: Sheet D136 kennt nur Freitext -> keine eigenen Fachfelder
  SELECT 'fahrzeuge',     'dt_fahrzeug',           'Fahrzeug',                NULL,                         10 UNION ALL
  SELECT 'papier_daten',  'dt_buch',               'Buch',                    'exponat_druckwerk',          10 UNION ALL
  SELECT 'papier_daten',  'dt_chronik',            'Chronik',                 'exponat_chronik',            20 UNION ALL
  SELECT 'papier_daten',  'dt_akte',               'Akten',                   'exponat_akte',               30 UNION ALL
  SELECT 'papier_daten',  'dt_foto',               'Fotos',                   'exponat_bildmedium',         40 UNION ALL
  SELECT 'papier_daten',  'dt_karte',              'Karten/Pläne',            'exponat_bildmedium',         50 UNION ALL
  SELECT 'papier_daten',  'dt_zeitung',            'Zeitung/Zeitschrift',     'exponat_druckwerk',          60 UNION ALL
  SELECT 'papier_daten',  'dt_datentraeger',       'Daten/Datenträger',       'exponat_datentraeger',       70 UNION ALL
  -- Sheet C201: steht in Spalte C, also Geschwister von Buch/Chronik/...
  SELECT 'papier_daten',  'dt_papier_sonstiges',   'Sonstiges (Papier/Daten)',NULL,                         80 UNION ALL
  -- Sheet D139: reiner Freitext -> Grunddaten genuegen
  SELECT 'sonstiges',     'dt_sonstiges',          'Sonstiges',               NULL,                         10
) v
JOIN katalog_zuordnung z ON z.code = v.zcode;

-- ---------------------------------------------------------------------
-- Epoche (Sheet A15-C18), zusammengefuehrt mit der Foto-/Kartenskala
-- (Sheet G172-G175: Monarchie / 1918-1938 / 1938-1945 / ab 1945)
-- ---------------------------------------------------------------------
INSERT INTO katalog_epoche (parent_id, code, bezeichnung, sortierung) VALUES
  (NULL, 'ep_1848_1918', '1848–1918 (Monarchie)', 10),
  (NULL, 'ep_1918_1938', '1918–1938',             20),
  (NULL, 'ep_1938_1945', '1938–1945',             30),
  (NULL, 'ep_1945_2005', '1945–2005',             40),
  (NULL, 'ep_ab_2006',   'ab 2006',               50);

SET @ep_1848 = (SELECT id FROM katalog_epoche WHERE code = 'ep_1848_1918');
SET @ep_1918 = (SELECT id FROM katalog_epoche WHERE code = 'ep_1918_1938');
SET @ep_1945 = (SELECT id FROM katalog_epoche WHERE code = 'ep_1945_2005');

INSERT INTO katalog_epoche (parent_id, code, bezeichnung, sortierung) VALUES
  (@ep_1848, 'ep_bis_1899',    'bis 1899',     10),
  (@ep_1848, 'ep_ab_1899',     'ab 1899',      20),
  (@ep_1918, 'ep_1_republik',  '1. Republik',  10),
  (@ep_1918, 'ep_staendestaat','Ständestaat',  20),
  (@ep_1945, 'ep_1945_1949',   '1945–1949',    10),
  (@ep_1945, 'ep_1950er',      '1950er Jahre', 20),
  (@ep_1945, 'ep_1960er',      '1960er Jahre', 30),
  (@ep_1945, 'ep_1970er',      '1970er Jahre', 40),
  (@ep_1945, 'ep_1980er',      '1980er Jahre', 50),
  (@ep_1945, 'ep_1990er',      '1990er Jahre', 60),
  (@ep_1945, 'ep_2000_2005',   '2000–2005',    70);

-- ---------------------------------------------------------------------
-- Standort / Raum / Ablage (Sheet B30-J33, G30-G35)
-- "Leihgabe" und "Restauration" wandern nach katalog_verfuegbarkeit.
-- Weitere Standorte, Raeume oder Kaesten werden in der Katalogverwaltung
-- angelegt - Gebaeude und Moebel sind dadurch eindeutig und abzaehlbar.
-- ---------------------------------------------------------------------
INSERT INTO katalog_standort (code, bezeichnung, sortierung) VALUES
  ('st_frastanz',  'Vorarlberger Museumswelt Frastanz - Ausstellung', 5),
  ('st_bregenz',   'Bregenz LPD',        10),
  ('st_feldkirch', 'Feldkirch Gisingen', 20),
  ('st_nenzing',   'Nenzing PI',         30);

INSERT INTO katalog_raum (standort_id, code, bezeichnung, sortierung)
SELECT s.id, CONCAT(s.code, '__', r.suffix), r.bezeichnung, r.sortierung
FROM katalog_standort s
CROSS JOIN (
  SELECT 'archiv'      AS suffix, 'Archiv'      AS bezeichnung, 10 AS sortierung UNION ALL
  SELECT 'depot',      'Depot',      20 UNION ALL
  SELECT 'ausstellung','Ausstellung',30
) r
-- Fuer Frastanz sind keine eigenen Raum- oder Ablagewerte vorgegeben.
WHERE s.code IN ('st_bregenz', 'st_feldkirch', 'st_nenzing');

INSERT INTO katalog_ablage (raum_id, code, bezeichnung, sortierung)
SELECT r.id, CONCAT(r.code, '__', a.suffix), a.bezeichnung, a.sortierung
FROM katalog_raum r
CROSS JOIN (
  SELECT 'kasten' AS suffix, 'Kasten/Vitrine' AS bezeichnung, 10 AS sortierung UNION ALL
  SELECT 'regal',  'Regal', 20
) a;

-- ---------------------------------------------------------------------
-- Verfuegbarkeit (aus dem Raum-Katalog des Sheets herausgeloest)
-- ---------------------------------------------------------------------
INSERT INTO katalog_verfuegbarkeit (code, bezeichnung, sortierung) VALUES
  ('vf_bestand',      'Im Bestand',            10),
  ('vf_leihgabe',     'Leihgabe (verliehen)',  20),
  ('vf_restauration', 'In Restauration',       30);

-- ---------------------------------------------------------------------
-- Herkunft (Sheet B38-B44)
-- ---------------------------------------------------------------------
INSERT INTO katalog_herkunftsart (code, bezeichnung, sortierung) VALUES
  ('hk_bestand',     'Bestand',     10),
  ('hk_schenkung',   'Schenkung',   20),
  ('hk_ankauf',      'Ankauf',      30),
  ('hk_tausch',      'Tausch',      40),
  ('hk_leihgabe',    'Leihgabe',    50),
  ('hk_ueberlassung','Überlassung', 60);

-- ---------------------------------------------------------------------
-- Zustand (Sheet J37-J40) und Zustandsanmerkung (Sheet M37-M39)
-- ---------------------------------------------------------------------
INSERT INTO katalog_zustand (code, bezeichnung, sortierung) VALUES
  ('zu_1', 'I',   10),
  ('zu_2', 'II',  20),
  ('zu_3', 'III', 30),
  ('zu_4', 'IV',  40);

INSERT INTO katalog_zustandsanmerkung (code, bezeichnung, sortierung) VALUES
  ('za_restaurierung', 'Restauration erforderlich', 10),  -- Wortlaut Sheet M37
  ('za_schimmel',      'Schimmelbefall',            20),
  ('za_fehlstuecke',   'Fehlstücke',                30);

-- ---------------------------------------------------------------------
-- Schaetzer (Sheet G47-G48)
-- ---------------------------------------------------------------------
INSERT INTO katalog_schaetzer (code, bezeichnung, sortierung) VALUES
  ('sch_beyrer', 'Beyrer', 10),
  ('sch_mesmer', 'Mesmer', 20);

-- ---------------------------------------------------------------------
-- Verwendungsgruppe (Sheet E60/E67/E76: "Untergliederung hier immer")
-- ---------------------------------------------------------------------
INSERT INTO katalog_verwendungsgruppe (code, bezeichnung, sortierung) VALUES
  ('vg_mannschaft',    'Mannschaft',    10),
  ('vg_dienstfuehrung','Dienstführung', 20),
  ('vg_offizier',      'Offizier',      30);

-- ---------------------------------------------------------------------
-- Dienstgrade (Sheet I77-I83, L77-L81, L86-L89)
-- GrInsp wird nur einmal gefuehrt und beiden Gruppen zugeordnet.
-- ---------------------------------------------------------------------
INSERT INTO katalog_dienstgrad (code, bezeichnung, langtext, sortierung) VALUES
  ('dg_lt',        'Lt',        'Leutnant',            10),
  ('dg_oblt',      'Oblt',      'Oberleutnant',        20),
  ('dg_hptm',      'Hptm',      'Hauptmann',           30),
  ('dg_mjr',       'Mjr',       'Major',               40),
  ('dg_obstlt',    'Obstlt',    'Oberstleutnant',      50),
  ('dg_obst',      'Obst',      'Oberst',              60),
  ('dg_gen',       'Gen',       'General',             70),
  ('dg_grinsp',    'GrInsp',    'Gruppeninspektor',    80),
  ('dg_bezinsp',   'BezInsp',   'Bezirksinspektor',    90),
  ('dg_abtinsp',   'AbtInsp',   'Abteilungsinspektor', 100),
  ('dg_kontrinsp', 'KontrInsp', 'Kontrollinspektor',   110),
  ('dg_chefinsp',  'ChefInsp',  'Chefinspektor',       120),
  ('dg_asp',       'Asp',       'Aspirant',            130),
  ('dg_insp',      'Insp',      'Inspektor',           140),
  ('dg_revinsp',   'RevInsp',   'Revierinspektor',     150);

INSERT INTO katalog_dienstgrad_gruppe (dienstgrad_id, verwendungsgruppe_id, sortierung)
SELECT d.id, g.id, v.sortierung
FROM (
  SELECT 'dg_lt' AS dcode, 'vg_offizier' AS gcode, 10 AS sortierung UNION ALL
  SELECT 'dg_oblt',      'vg_offizier',       20 UNION ALL
  SELECT 'dg_hptm',      'vg_offizier',       30 UNION ALL
  SELECT 'dg_mjr',       'vg_offizier',       40 UNION ALL
  SELECT 'dg_obstlt',    'vg_offizier',       50 UNION ALL
  SELECT 'dg_obst',      'vg_offizier',       60 UNION ALL
  SELECT 'dg_gen',       'vg_offizier',       70 UNION ALL
  SELECT 'dg_grinsp',    'vg_dienstfuehrung', 10 UNION ALL
  SELECT 'dg_bezinsp',   'vg_dienstfuehrung', 20 UNION ALL
  SELECT 'dg_abtinsp',   'vg_dienstfuehrung', 30 UNION ALL
  SELECT 'dg_kontrinsp', 'vg_dienstfuehrung', 40 UNION ALL
  SELECT 'dg_chefinsp',  'vg_dienstfuehrung', 50 UNION ALL
  SELECT 'dg_asp',       'vg_mannschaft',     10 UNION ALL
  SELECT 'dg_insp',      'vg_mannschaft',     20 UNION ALL
  SELECT 'dg_revinsp',   'vg_mannschaft',     30 UNION ALL
  SELECT 'dg_grinsp',    'vg_mannschaft',     40   -- historisch auch Mannschaft
) v
JOIN katalog_dienstgrad d        ON d.code = v.dcode
JOIN katalog_verwendungsgruppe g ON g.code = v.gcode;

-- ---------------------------------------------------------------------
-- Ehren/Abzeichen (Sheet C53-C56, E54)
-- ---------------------------------------------------------------------
INSERT INTO katalog_abzeichenart (code, bezeichnung, sortierung) VALUES
  ('ab_orden',             'Orden/Ehrenzeichen', 10),
  ('ab_funktionsabzeichen','Funktionsabzeichen', 20),
  ('ab_taschenkokarden',   'Taschenkokarden',    30),
  ('ab_preise_pokale',     'Preise/Pokale',      40);

INSERT INTO katalog_abzeichenmaterial (code, bezeichnung, sortierung) VALUES
  ('am_metall', 'Metall', 10),
  ('am_stoff',  'Stoff',  20);

-- ---------------------------------------------------------------------
-- Uniformarten je Detailtyp (Sheet E61-E64, E68-E73, E92-E94)
-- ---------------------------------------------------------------------
INSERT INTO katalog_uniformart (detailtyp_id, code, bezeichnung, sortierung)
SELECT d.id, v.code, v.bezeichnung, v.sortierung
FROM (
  SELECT 'dt_uniform' AS dcode, 'ua_waffenrock' AS code, 'Waffen-/Uniformrock' AS bezeichnung, 10 AS sortierung UNION ALL
  SELECT 'dt_uniform',        'ua_mantel',      'Mantel/Umhang',   20 UNION ALL
  SELECT 'dt_uniform',        'ua_blouson',     'Blouson/Weste',   30 UNION ALL
  SELECT 'dt_uniform',        'ua_hose',        'Hose/Rock',       40 UNION ALL
  SELECT 'dt_kopfbedeckung',  'kb_tellerkappe', 'Tellerkappe',     10 UNION ALL
  SELECT 'dt_kopfbedeckung',  'kb_hohekappe',   'hohe Kappe',      20 UNION ALL
  SELECT 'dt_kopfbedeckung',  'kb_barett',      'Barett',          30 UNION ALL
  SELECT 'dt_kopfbedeckung',  'kb_schiffchen',  'Schiffchen',      40 UNION ALL
  SELECT 'dt_kopfbedeckung',  'kb_muetze',      'Mütze',           50 UNION ALL
  SELECT 'dt_kopfbedeckung',  'kb_helm',        'Helm',            60 UNION ALL
  SELECT 'dt_uniformzubehoer','uz_schuhe',      'Schuhe',          10 UNION ALL
  SELECT 'dt_uniformzubehoer','uz_guertel',     'Gürtel',          20 UNION ALL
  SELECT 'dt_uniformzubehoer','uz_krawatte',    'Krawatte/Kragen', 30
) v
JOIN katalog_detailtyp d ON d.code = v.dcode;

-- Traeger des Dienstgradabzeichens (Sheet E77-E81)
-- "Zubehoer" ist ein regulaerer Wert, kein Ventil; Praezisierungen
-- gehoeren nach exponat.anmerkung.
INSERT INTO katalog_abzeichentraeger (code, bezeichnung, sortierung) VALUES
  ('tr_kragen',   'Kragen',  10),
  ('tr_hemd',     'Hemd',    20),
  ('tr_mantel',   'Mantel',  30),
  ('tr_zubehoer', 'Zubehör', 40);

-- ---------------------------------------------------------------------
-- Ausruestung (Sheet C101-C117) und Taschen (Sheet E101-E105)
-- ---------------------------------------------------------------------
INSERT INTO katalog_ausruestungsart (code, bezeichnung, hat_unterart, sortierung) VALUES
  ('ar_taschen',           'Taschen',          1, 10),
  ('ar_beleuchtung',       'Beleuchtung',      0, 20),
  ('ar_fesselung',         'Fesselung',        0, 30),
  ('ar_schreibzeug',       'Schreibzeug',      0, 40),
  ('ar_kommunikation',     'Kommunikation',    0, 50),
  ('ar_alpindienst',       'Alpindienst',      0, 60),
  ('ar_kriminaldienst',    'Kriminaldienst',   0, 70),
  ('ar_verkehrsdienst',    'Verkehrsdienst',   0, 80),
  ('ar_sonderverwendung',  'Sonderverwendung', 0, 90),
  ('ar_schutzausruestung', 'Schutzausrüstung', 0, 100);

INSERT INTO katalog_taschenart (code, bezeichnung, sortierung) VALUES
  ('ta_umhaenge', 'Umhängetasche',  10),
  ('ta_rucksack', 'Rucksack',       20),
  ('ta_koffer',   'Koffer',         30),
  ('ta_waffen',   'Waffentasche',   40),
  ('ta_patronen', 'Patronentasche', 50);

-- ---------------------------------------------------------------------
-- Bewaffnung (Sheet C121-C126)
-- ---------------------------------------------------------------------
INSERT INTO katalog_waffenart (code, bezeichnung, sortierung) VALUES
  ('wa_bajonett', 'Bajonett', 10),
  ('wa_saebel',   'Säbel',    20),
  ('wa_messer',   'Messer',   30),
  ('wa_stock',    'Stock',    40),
  ('wa_gas',      'Gas',      50),
  ('wa_zubehoer', 'Zubehör',  60);

-- ---------------------------------------------------------------------
-- Inventar (Sheet C130-C132)
-- ---------------------------------------------------------------------
INSERT INTO katalog_inventarart (code, bezeichnung, sortierung) VALUES
  ('iv_moebel',      'Möbel',           10),
  ('iv_einrichtung', 'Einrichtung',     20),
  ('iv_schilder',    'Schilder/Bilder', 30);

-- ---------------------------------------------------------------------
-- Papier/Daten: Sachzuordnung (Sheet K153-K160, identisch I188-I194)
-- ---------------------------------------------------------------------
INSERT INTO katalog_sachzuordnung (code, bezeichnung, sortierung) VALUES
  ('sz_recht',               'Recht',               10),
  ('sz_kriminaldienst',      'Kriminaldienst',      20),
  ('sz_verkehrsdienst',      'Verkehrsdienst',      30),
  ('sz_alpindienst',         'Alpindienst',         40),
  ('sz_sonderverwendung',    'Sonderverwendung',    50),
  ('sz_unterricht',          'Unterricht',          60),
  ('sz_geschichte_politik',  'Geschichte/Politik',  70),
  ('sz_geisteswissenschaft', 'Geisteswissenschaft', 80);

-- Chronik: Dienststelle (Sheet F163-F166)
INSERT INTO katalog_dienststelle (code, bezeichnung, sortierung) VALUES
  ('ds_gp',  'GP',       10),
  ('ds_bgk', 'BGK',      20),
  ('ds_gak', 'GAK',      30),
  ('ds_lgk', 'LGK/Abt.', 40);

-- Fotos: Darstellung (Sheet K172-K178)
INSERT INTO katalog_darstellung (code, bezeichnung, sortierung) VALUES
  ('da_ausbildung',    'Ausbildung',                  10),
  ('da_einsatz',       'Einsatz',                     20),
  ('da_feierlichkeit', 'Feierlichkeit/Repräsentation',30),
  ('da_ausruestung',   'Ausrüstung/Bewaffnung',       40),
  ('da_dienststellen', 'Dienststellen',               50),
  ('da_portraet',      'Porträt',                     60),
  ('da_fuhrpark',      'Fuhrpark',                    70);

-- Datentraeger (Sheet E197-E199; "EDV ???" laut Freigabe aufgeloest)
-- Praefix dtr_ statt dt_: dt_ ist der Codebereich von katalog_detailtyp.
INSERT INTO katalog_datentraegerart (code, bezeichnung, sortierung) VALUES
  ('dtr_film',       'Film',       10),
  ('dtr_video',      'Video',      20),
  ('dtr_diskette',   'Diskette',   30),
  ('dtr_cd_dvd',     'CD/DVD',     40),
  ('dtr_festplatte', 'Festplatte', 50),
  ('dtr_usb',        'USB-Stick',  60);

-- ---------------------------------------------------------------------
-- Aktenplan: wird vom Museum aus der Kanzleiordnung der Bundesgendarmerie
-- NACHERFASST (Entscheidung vom 12.08.2026). Bis dahin genuegt dieser
-- Dummy-Eintrag: Akten lassen sich damit erfassen, die Aktenzahl bleibt
-- offen und die Nummer steht als Freitext in exponat_akte.aktennummer.
--
-- Beim Nacherfassen: echte Eintraege ergaenzen, danach die auf 0
-- gesetzten Exponate umhaengen. Der Dummy bleibt als Auffang bestehen.
-- ---------------------------------------------------------------------
INSERT INTO aktenplan (aktenzahl, titel, bemerkung) VALUES
  (0, 'Nicht zugeordnet', 'Dummy bis zur Nacherfassung des Aktenplans');
