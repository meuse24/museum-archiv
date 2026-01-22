-- Museumsdatenbank - Seed-Daten
-- Ziel: Beispiel-Initialdaten für Kategorien und Aktenplan

SET FOREIGN_KEY_CHECKS = 0;

TRUNCATE TABLE exponat_uniform;
TRUNCATE TABLE exponat_bewaffnung;
TRUNCATE TABLE exponat_ausruestung;
TRUNCATE TABLE exponat_fahrzeug;
TRUNCATE TABLE exponat_inventar;
TRUNCATE TABLE exponat_abzeichen;
TRUNCATE TABLE exponat_sonstiges;
TRUNCATE TABLE exponat_media;
TRUNCATE TABLE exponat;
TRUNCATE TABLE kategorie;
TRUNCATE TABLE aktenplan;
TRUNCATE TABLE `user`;

SET FOREIGN_KEY_CHECKS = 1;

START TRANSACTION;

INSERT INTO kategorie (name, beschreibung) VALUES
  ('Uniformen', 'Dienst- und Einsatzuniformen'),
  ('Bewaffnung', 'Dienstwaffen und historische Bewaffnung'),
  ('Ausrüstung', 'Ausrüstungsgegenstände (z. B. Funk, Beleuchtung, Fesselung)'),
  ('Fahrzeuge', 'Dienstfahrzeuge und Sonderfahrzeuge'),
  ('Inventar', 'Mobiliar, Büro- und Werkstattinventar'),
  ('Abzeichen', 'Abzeichen, Orden, Ehrenzeichen'),
  ('Sonstiges', 'Nicht eindeutig zuordenbare Exponate')
ON DUPLICATE KEY UPDATE
  beschreibung = VALUES(beschreibung);

INSERT INTO aktenplan (aktenzahl, titel, bemerkung) VALUES
  (1000, 'Allgemeines', NULL),
  (1100, 'Organisation / Dienststellen', NULL),
  (1200, 'Uniformierung', NULL),
  (1300, 'Bewaffnung', NULL),
  (1400, 'Ausrüstung', NULL),
  (1500, 'Fahrzeuge', NULL),
  (1600, 'Ausbildung', NULL),
  (1700, 'Einsatz / Veranstaltungen', NULL),
  (1800, 'Historische Dokumente', NULL)
ON DUPLICATE KEY UPDATE
  titel = VALUES(titel),
  bemerkung = VALUES(bemerkung);

INSERT INTO `user` (username, password_hash, role) VALUES
  ('admin', '$2y$10$.hqGyUKUjE5rq3fTDQ6AP.AuohVRJFUES8kOchiNnNkAQmdciBGNe', 'admin')
ON DUPLICATE KEY UPDATE
  password_hash = VALUES(password_hash),
  role = VALUES(role);

SET @kat_uniformen = (SELECT id FROM kategorie WHERE name = 'Uniformen');
SET @kat_bewaffnung = (SELECT id FROM kategorie WHERE name = 'Bewaffnung');
SET @kat_ausruestung = (SELECT id FROM kategorie WHERE name = 'Ausrüstung');
SET @kat_fahrzeuge = (SELECT id FROM kategorie WHERE name = 'Fahrzeuge');
SET @kat_inventar = (SELECT id FROM kategorie WHERE name = 'Inventar');
SET @kat_abzeichen = (SELECT id FROM kategorie WHERE name = 'Abzeichen');
SET @kat_sonstiges = (SELECT id FROM kategorie WHERE name = 'Sonstiges');

-- Beispiel-Exponate (50 Datensätze)
INSERT INTO exponat (
  inventarnummer,
  titel,
  beschreibung,
  objekt_typ,
  kategorie_id,
  aktenzahl,
  epoche,
  herkunft,
  herkunft_jahr,
  herkunft_notiz,
  standort,
  raum,
  raum_detail,
  zustand,
  zustand_notiz,
  wert,
  wert_jahr,
  wert_schaetzer,
  wert_notiz,
  wert_versicherung
) VALUES
  ('INV-0001', 'Dienstuniform Sommer 1985', 'Sommerjacke und Hose, vollständig.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Polizeidirektion Mitte', 1985, 'Aussonderung 2005', 'Depot A', 'Regal 1', 'Box U1', 'gut', NULL, 250.00, 2020, 'Vereinsgutachten', 'Komplett', 'Sammlungspolice 2021'),
  ('INV-0002', 'Dienstuniform Winter 1992', 'Wintermantel mit Innenfutter.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Nord', 1992, NULL, 'Depot A', 'Regal 1', 'Box U2', 'gut', NULL, 280.00, 2020, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0003', 'Einsatzanzug Bereitschaft 2003', 'Einsatzjacke, Hose und Handschuhe.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Bereitschaftspolizei', 2003, NULL, 'Depot A', 'Regal 2', 'Box U3', 'sehr gut', NULL, 320.00, 2022, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0004', 'Historischer Polizeimantel 1905', 'Dunkelblaür Mantel mit Zierknöpfen.', 'uniform', @kat_uniformen, 1200, '1848-1918', 'Stadtpolizei Altstadt', 1905, 'Übernahme aus Nachlass', 'Depot B', 'Regal 3', 'Box U4', 'mittel', 'Leichte Mottenstellen', 450.00, 2019, 'Externer Sachverständiger', 'Originalknopfleiste vorhanden', 'Sammlungspolice 2021'),
  ('INV-0005', 'Verkehrspolizei Mütze 1970', 'Mütze mit Kokarde und Kordel.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Verkehrsdienst', 1970, NULL, 'Depot A', 'Regal 2', 'Box U5', 'gut', NULL, 120.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0006', 'Paradeuniform 1936', 'Zweiteilig, mit Schulterstücken.', 'uniform', @kat_uniformen, 1200, '1918-1938', 'Landespolizei', 1936, NULL, 'Depot B', 'Regal 4', 'Box U6', 'mittel', 'Nähte fragil', 600.00, 2017, 'Externer Sachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0007', 'Kraduniform Leder 1960', 'Lederjacke und Hose für Kradstreife.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Kradstreife', 1960, NULL, 'Depot A', 'Regal 3', 'Box U7', 'mittel', 'Leder trocken', 330.00, 2018, 'Vereinsgutachten', 'Pflegebedarf', 'Sammlungspolice 2021'),
  ('INV-0008', 'Regenmantel Streifendienst 1962', 'Gummierter Mantel, schwarz.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier West', 1962, NULL, 'Depot A', 'Regal 3', 'Box U8', 'gut', NULL, 180.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0009', 'Uniformhemd Ausbildung 1978', 'Hellblaüs Hemd aus der Polizeischule.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Polizeischule', 1978, NULL, 'Depot A', 'Regal 4', 'Box U9', 'sehr gut', NULL, 90.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0010', 'Feldjacke 1942', 'Historische Jacke der Schutzpolizei.', 'uniform', @kat_uniformen, 1200, '1938-1945', 'Archivübernahme', 1942, NULL, 'Depot B', 'Regal 5', 'Box U10', 'schlecht', 'Stoff stark beschädigt', 400.00, 2016, 'Externer Sachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0011', 'Dienstpistole Walther P5', 'Dienstwaffe, Seriennummer entfernt.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier Süd', 1982, NULL, 'Waffenkammer', 'Schrank 1', 'Fach B1', 'gut', 'Entladen, deaktiviert', 650.00, 2021, 'Waffensachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0012', 'Revolver S&W Model 10', 'Sechsschüsser, Lauf 4 Zoll.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Landespolizei', 1965, NULL, 'Waffenkammer', 'Schrank 1', 'Fach B2', 'mittel', 'Gebrauchsspuren', 520.00, 2021, 'Waffensachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0013', 'Karabiner 98k', 'Historisches Gewehr, deaktiviert.', 'bewaffnung', @kat_bewaffnung, 1300, '1938-1945', 'Archivübernahme', 1943, NULL, 'Waffenkammer', 'Schrank 2', 'Fach B3', 'mittel', 'Holz schärft Risse', 900.00, 2019, 'Waffensachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0014', 'Maschinenpistole MP5', 'Ausbildungswaffe, deaktiviert.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Polizeischule', 1989, NULL, 'Waffenkammer', 'Schrank 2', 'Fach B4', 'gut', NULL, 1200.00, 2021, 'Waffensachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0015', 'Signalpistole Leucht 1965', 'Leuchtpistole, ohne Munition.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Bereitschaftspolizei', 1965, NULL, 'Waffenkammer', 'Schrank 2', 'Fach B5', 'gut', NULL, 350.00, 2019, 'Waffensachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0016', 'Dienstgewehr G3', 'Standardgewehr, deaktiviert.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Bereitschaftspolizei', 1972, NULL, 'Waffenkammer', 'Schrank 3', 'Fach B6', 'gut', NULL, 980.00, 2020, 'Waffensachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0017', 'Sabel 1870', 'Deko-Sabel für Zeremonien.', 'bewaffnung', @kat_bewaffnung, 1300, '1848-1918', 'Stadtpolizei Altstadt', 1870, NULL, 'Depot B', 'Regal 6', 'Box B7', 'mittel', 'Klinge angelaufen', 700.00, 2018, 'Externer Sachverständiger', NULL, 'Sammlungspolice 2021'),
  ('INV-0018', 'Pfefferspray Modell 2008', 'Sprühgerät, entleert.', 'bewaffnung', @kat_bewaffnung, 1300, 'ab 2006', 'Revier Ost', 2008, NULL, 'Depot A', 'Regal 6', 'Box B8', 'gut', NULL, 80.00, 2022, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0019', 'Funkgerät SEM 25', 'Tragbares Funkgerät mit Antenne.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1970, NULL, 'Depot A', 'Regal 7', 'Box A1', 'mittel', 'Batteriefach korrodiert', 240.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0020', 'Handschellen Modell 1958', 'Metallhandschellen mit Schlüssel.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier Nord', 1958, NULL, 'Depot A', 'Regal 7', 'Box A2', 'gut', NULL, 90.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0021', 'Schutzhelm Einsatz 1980', 'Kunststoffhelm mit Visier.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1980, NULL, 'Depot A', 'Regal 8', 'Box A3', 'gut', NULL, 160.00, 2019, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0022', 'Schutzschild Plexi 1990', 'Transparentes Einsatzschild.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1990, NULL, 'Depot A', 'Regal 8', 'Box A4', 'mittel', 'Kratzer', 140.00, 2019, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0023', 'Taschenlampe Stab 1975', 'Metall-Stablampe, funktionstüchtig.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Streifendienst', 1975, NULL, 'Depot A', 'Regal 8', 'Box A5', 'gut', NULL, 60.00, 2019, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0024', 'Dienstkoppel Leder 1968', 'Gürtel mit Holsterhalterung.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier West', 1968, NULL, 'Depot A', 'Regal 9', 'Box A6', 'mittel', 'Leder ausgetrocknet', 110.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0025', 'Einsatzrucksack 2001', 'Rucksack für Einsatzkräfte.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 2001, NULL, 'Depot A', 'Regal 9', 'Box A7', 'gut', NULL, 95.00, 2019, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0026', 'Absperrband-Rolle 2010', 'Originalrolle für Absperrungen.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Ost', 2010, NULL, 'Depot A', 'Regal 9', 'Box A8', 'sehr gut', NULL, 30.00, 2022, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0027', 'Streifenwagen VW Käfer 1968', 'Historischer Streifenwagen, restauriert.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Süd', 1968, 'Außenstelle aufgelöst', 'Fahrzeughalle', 'Stellplatz 1', NULL, 'gut', NULL, 15000.00, 2020, 'KFZ-Gutachter', 'Originalzustand', 'Sammlungspolice 2021'),
  ('INV-0028', 'Mannschaftswagen VW T4 1998', 'Ehemaliger Transporter der Bereitschaft.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Bereitschaftspolizei', 1998, NULL, 'Fahrzeughalle', 'Stellplatz 2', NULL, 'mittel', 'Rost am Schweller', 6500.00, 2019, 'KFZ-Gutachter', NULL, 'Sammlungspolice 2021'),
  ('INV-0029', 'Streifenwagen BMW 525i 2005', 'Letzte Serie vor Modellwechsel.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Mitte', 2005, NULL, 'Fahrzeughalle', 'Stellplatz 3', NULL, 'gut', NULL, 12000.00, 2021, 'KFZ-Gutachter', NULL, 'Sammlungspolice 2021'),
  ('INV-0030', 'Streifenwagen BMW 320d 2012', 'Einsatzfahrzeug mit Blaulichtbalken.', 'fahrzeug', @kat_fahrzeuge, 1500, 'ab 2006', 'Revier Ost', 2012, NULL, 'Fahrzeughalle', 'Stellplatz 4', NULL, 'gut', NULL, 14000.00, 2022, 'KFZ-Gutachter', NULL, 'Sammlungspolice 2021'),
  ('INV-0031', 'Motorrad BMW R75 1941', 'Historisches Krad, teilrestauriert.', 'fahrzeug', @kat_fahrzeuge, 1500, '1938-1945', 'Archivübernahme', 1941, NULL, 'Fahrzeughalle', 'Stellplatz 5', NULL, 'schlecht', 'Motor nicht lauffähig', 9000.00, 2018, 'KFZ-Gutachter', NULL, 'Sammlungspolice 2021'),
  ('INV-0032', 'Geländewagen Mercedes G 1983', 'Funkstreifenwagen im Gelände.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Berg', 1983, NULL, 'Fahrzeughalle', 'Stellplatz 6', NULL, 'mittel', 'Lack matt', 11000.00, 2019, 'KFZ-Gutachter', NULL, 'Sammlungspolice 2021'),
  ('INV-0033', 'Schreibtisch Revierleiter 1954', 'Holzschreibtisch mit Schubladen.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Süd', 1954, NULL, 'Depot B', 'Regal 10', 'Box I1', 'mittel', 'Kratzer auf Platte', 420.00, 2017, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0034', 'Aktenschrank Stahl 1972', 'Doppeltüriger Stahlaktenschrank.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Nord', 1972, NULL, 'Depot B', 'Regal 10', 'Box I2', 'gut', NULL, 260.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0035', 'Funkleitstelle Bedienpult 1989', 'Bedienpult mit Schaltern und Anzeigen.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 1989, NULL, 'Depot B', 'Regal 11', 'Box I3', 'mittel', 'Anzeigen ohne Strom', 800.00, 2019, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0036', 'Dienststempel Metall 1930', 'Stempel mit Dienstsiegel.', 'inventar', @kat_inventar, 1100, '1918-1938', 'Stadtpolizei Altstadt', 1930, NULL, 'Depot B', 'Regal 11', 'Box I4', 'gut', NULL, 150.00, 2016, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0037', 'Schreibmaschine Olympia 1965', 'Mechanische Schreibmaschine.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier West', 1965, NULL, 'Depot B', 'Regal 11', 'Box I5', 'gut', NULL, 210.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0038', 'Karteinsatzwand 2002', 'Magnetwand für Lagekarten.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 2002, NULL, 'Depot B', 'Regal 12', 'Box I6', 'gut', NULL, 300.00, 2019, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0039', 'Dienstabzeichen Messing 1950', 'Ovales Dienstabzeichen mit Nummer.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Mitte', 1950, NULL, 'Depot B', 'Regal 12', 'Box A9', 'gut', NULL, 180.00, 2017, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0040', 'Ehrenzeichen 25 Jahre Dienst 1975', 'Verleihung für 25 Dienstjahre.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 1975, NULL, 'Depot B', 'Regal 12', 'Box A10', 'sehr gut', NULL, 220.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0041', 'Polizeistern Tracht 1890', 'Gestickter Polizeistern für Tracht.', 'abzeichen', @kat_abzeichen, 1200, '1848-1918', 'Stadtpolizei Altstadt', 1890, NULL, 'Depot B', 'Regal 13', 'Box A11', 'mittel', 'Faden locker', 300.00, 2016, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0042', 'Leistungsabzeichen Schiessen 1995', 'Abzeichen für Schiessleistung.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Polizeischule', 1995, NULL, 'Depot B', 'Regal 13', 'Box A12', 'gut', NULL, 160.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0043', 'Uniformknopf Satz 1938', 'Satz Metallknöpfe, 12 Stück.', 'abzeichen', @kat_abzeichen, 1200, '1938-1945', 'Archivübernahme', 1938, NULL, 'Depot B', 'Regal 13', 'Box A13', 'gut', NULL, 90.00, 2017, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0044', 'Anstecknadel Jubiläum 2006', 'Jubiläumsnadel 100 Jahre Polizei.', 'abzeichen', @kat_abzeichen, 1200, 'ab 2006', 'Landespolizei', 2006, NULL, 'Depot B', 'Regal 13', 'Box A14', 'sehr gut', NULL, 75.00, 2021, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0045', 'Dienstbuch 1912', 'Dienstbuch mit Einträgen und Stempeln.', 'sonstiges', @kat_sonstiges, 1800, '1848-1918', 'Stadtpolizei Altstadt', 1912, NULL, 'Archiv', 'Schrank 1', 'Fach S1', 'mittel', 'Papier vergilbt', 500.00, 2016, 'Archivgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0046', 'Wandtafel Verkehrsregeln 1960', 'Schulungstafel für Verkehrserziehung.', 'sonstiges', @kat_sonstiges, 1600, '1945-2005', 'Polizeischule', 1960, NULL, 'Archiv', 'Schrank 1', 'Fach S2', 'gut', NULL, 140.00, 2018, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0047', 'Protokollmappe Einsatz 1987', 'Mappe mit Einsatzprotokollen.', 'sonstiges', @kat_sonstiges, 1700, '1945-2005', 'Revier Nord', 1987, NULL, 'Archiv', 'Schrank 2', 'Fach S3', 'gut', NULL, 220.00, 2019, 'Archivgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0048', 'Schulungsfilm auf DVD 2009', 'DVD mit Ausbildungsfilm.', 'sonstiges', @kat_sonstiges, 1600, 'ab 2006', 'Polizeischule', 2009, NULL, 'Archiv', 'Schrank 2', 'Fach S4', 'gut', NULL, 60.00, 2021, 'Vereinsgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0049', 'Einsatzlageplan 1944', 'Grosser Lageplan auf Papier.', 'sonstiges', @kat_sonstiges, 1700, '1938-1945', 'Archivübernahme', 1944, NULL, 'Archiv', 'Schrank 3', 'Fach S5', 'mittel', 'Papier brüchig', 420.00, 2017, 'Archivgutachten', NULL, 'Sammlungspolice 2021'),
  ('INV-0050', 'Spendenurkunde 1922', 'Urkunde für Spender der Polizeistiftung.', 'sonstiges', @kat_sonstiges, 1800, '1918-1938', 'Archivübernahme', 1922, NULL, 'Archiv', 'Schrank 3', 'Fach S6', 'gut', NULL, 180.00, 2017, 'Archivgutachten', NULL, 'Sammlungspolice 2021')

ON DUPLICATE KEY UPDATE
  titel = VALUES(titel),
  beschreibung = VALUES(beschreibung),
  objekt_typ = VALUES(objekt_typ),
  kategorie_id = VALUES(kategorie_id),
  aktenzahl = VALUES(aktenzahl),
  epoche = VALUES(epoche),
  herkunft = VALUES(herkunft),
  herkunft_jahr = VALUES(herkunft_jahr),
  herkunft_notiz = VALUES(herkunft_notiz),
  standort = VALUES(standort),
  raum = VALUES(raum),
  raum_detail = VALUES(raum_detail),
  zustand = VALUES(zustand),
  zustand_notiz = VALUES(zustand_notiz),
  wert = VALUES(wert),
  wert_jahr = VALUES(wert_jahr),
  wert_schaetzer = VALUES(wert_schaetzer),
  wert_notiz = VALUES(wert_notiz),
  wert_versicherung = VALUES(wert_versicherung);

INSERT INTO exponat_uniform (exponat_id, art, rang, mannschaft, modell, anmerkung)
SELECT id, 'Dienstuniform', 'Inspektor', 0, 'Sommer 1985', 'Jacke und Hose' FROM exponat WHERE inventarnummer = 'INV-0001'
UNION ALL SELECT id, 'Dienstuniform', 'Inspektor', 0, 'Winter 1992', 'Mantel' FROM exponat WHERE inventarnummer = 'INV-0002'
UNION ALL SELECT id, 'Einsatzanzug', 'Bereitschaft', 1, 'Einsatz 2003', NULL FROM exponat WHERE inventarnummer = 'INV-0003'
UNION ALL SELECT id, 'Mantel', 'Historisch', 0, '1905', 'Zierknöpfe' FROM exponat WHERE inventarnummer = 'INV-0004'
UNION ALL SELECT id, 'Mütze', 'Verkehrsdienst', 1, '1970', NULL FROM exponat WHERE inventarnummer = 'INV-0005'
UNION ALL SELECT id, 'Paradeuniform', 'Offizier', 0, '1936', NULL FROM exponat WHERE inventarnummer = 'INV-0006'
UNION ALL SELECT id, 'Kraduniform', 'Streifendienst', 1, '1960', NULL FROM exponat WHERE inventarnummer = 'INV-0007'
UNION ALL SELECT id, 'Regenmantel', 'Streifendienst', 1, '1962', NULL FROM exponat WHERE inventarnummer = 'INV-0008'
UNION ALL SELECT id, 'Hemd', 'Ausbildung', 1, '1978', NULL FROM exponat WHERE inventarnummer = 'INV-0009'
UNION ALL SELECT id, 'Feldjacke', 'Historisch', 0, '1942', NULL FROM exponat WHERE inventarnummer = 'INV-0010'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  rang = VALUES(rang),
  mannschaft = VALUES(mannschaft),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_bewaffnung (exponat_id, art, modell, anmerkung)
SELECT id, 'Pistole', 'Walther P5', 'Deaktiviert' FROM exponat WHERE inventarnummer = 'INV-0011'
UNION ALL SELECT id, 'Revolver', 'S&W Model 10', NULL FROM exponat WHERE inventarnummer = 'INV-0012'
UNION ALL SELECT id, 'Karabiner', '98k', 'Deaktiviert' FROM exponat WHERE inventarnummer = 'INV-0013'
UNION ALL SELECT id, 'Maschinenpistole', 'MP5', 'Ausbildungswaffe' FROM exponat WHERE inventarnummer = 'INV-0014'
UNION ALL SELECT id, 'Signalpistole', 'Leucht 1965', NULL FROM exponat WHERE inventarnummer = 'INV-0015'
UNION ALL SELECT id, 'Gewehr', 'G3', 'Deaktiviert' FROM exponat WHERE inventarnummer = 'INV-0016'
UNION ALL SELECT id, 'Sabel', '1870', 'Zeremoniell' FROM exponat WHERE inventarnummer = 'INV-0017'
UNION ALL SELECT id, 'Sprühgerät', 'Pfefferspray 2008', 'Entleert' FROM exponat WHERE inventarnummer = 'INV-0018'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_ausruestung (
  exponat_id,
  tasche,
  beleuchtung,
  fesselung,
  kommunikation,
  schutzausruestung,
  sonstiges,
  anmerkung
)
SELECT id, 0, 0, 0, 1, 0, 0, 'Tragbares Funkgerät' FROM exponat WHERE inventarnummer = 'INV-0019'
UNION ALL SELECT id, 0, 0, 1, 0, 0, 0, 'Mit Schlüssel' FROM exponat WHERE inventarnummer = 'INV-0020'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Helm mit Visier' FROM exponat WHERE inventarnummer = 'INV-0021'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Transparentes Schild' FROM exponat WHERE inventarnummer = 'INV-0022'
UNION ALL SELECT id, 0, 1, 0, 0, 0, 0, 'Stablampe' FROM exponat WHERE inventarnummer = 'INV-0023'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Gürtel mit Halterungen' FROM exponat WHERE inventarnummer = 'INV-0024'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 0, 'Einsatzrucksack' FROM exponat WHERE inventarnummer = 'INV-0025'
UNION ALL SELECT id, 0, 0, 0, 0, 0, 1, 'Absperrband' FROM exponat WHERE inventarnummer = 'INV-0026'
ON DUPLICATE KEY UPDATE
  tasche = VALUES(tasche),
  beleuchtung = VALUES(beleuchtung),
  fesselung = VALUES(fesselung),
  kommunikation = VALUES(kommunikation),
  schutzausruestung = VALUES(schutzausruestung),
  sonstiges = VALUES(sonstiges),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_fahrzeug (exponat_id, modell, anmerkung)
SELECT id, 'VW Käfer 1300', 'Streifenwagen' FROM exponat WHERE inventarnummer = 'INV-0027'
UNION ALL SELECT id, 'VW T4', 'Mannschaftswagen' FROM exponat WHERE inventarnummer = 'INV-0028'
UNION ALL SELECT id, 'BMW 525i', 'Streifenwagen' FROM exponat WHERE inventarnummer = 'INV-0029'
UNION ALL SELECT id, 'BMW 320d', 'Streifenwagen' FROM exponat WHERE inventarnummer = 'INV-0030'
UNION ALL SELECT id, 'BMW R75', 'Historisches Krad' FROM exponat WHERE inventarnummer = 'INV-0031'
UNION ALL SELECT id, 'Mercedes G', 'Geländefahrzeug' FROM exponat WHERE inventarnummer = 'INV-0032'
ON DUPLICATE KEY UPDATE
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_inventar (exponat_id, art, modell, anmerkung)
SELECT id, 'Schreibtisch', 'Holz, 1954', 'Revierleiter' FROM exponat WHERE inventarnummer = 'INV-0033'
UNION ALL SELECT id, 'Aktenschrank', 'Stahl, 1972', NULL FROM exponat WHERE inventarnummer = 'INV-0034'
UNION ALL SELECT id, 'Bedienpult', 'Funkleitstelle 1989', NULL FROM exponat WHERE inventarnummer = 'INV-0035'
UNION ALL SELECT id, 'Dienststempel', 'Metall, 1930', 'Siegel' FROM exponat WHERE inventarnummer = 'INV-0036'
UNION ALL SELECT id, 'Schreibmaschine', 'Olympia 1965', NULL FROM exponat WHERE inventarnummer = 'INV-0037'
UNION ALL SELECT id, 'Karteinsatzwand', 'Magnetwand 2002', NULL FROM exponat WHERE inventarnummer = 'INV-0038'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_abzeichen (exponat_id, art, material, etui, urkunde, anmerkung)
SELECT id, 'Dienstabzeichen', 'Messing', 1, 0, NULL FROM exponat WHERE inventarnummer = 'INV-0039'
UNION ALL SELECT id, 'Ehrenzeichen', 'Silber', 1, 1, 'Verleihung 25 Jahre' FROM exponat WHERE inventarnummer = 'INV-0040'
UNION ALL SELECT id, 'Polizeistern', 'Textil', 0, 0, 'Gestickt' FROM exponat WHERE inventarnummer = 'INV-0041'
UNION ALL SELECT id, 'Leistungsabzeichen', 'Metall', 0, 1, 'Schiessen' FROM exponat WHERE inventarnummer = 'INV-0042'
UNION ALL SELECT id, 'Uniformknöpfe', 'Metall', 0, 0, 'Satz zu 12' FROM exponat WHERE inventarnummer = 'INV-0043'
UNION ALL SELECT id, 'Anstecknadel', 'Emaille', 1, 0, 'Jubiläum 2006' FROM exponat WHERE inventarnummer = 'INV-0044'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  material = VALUES(material),
  etui = VALUES(etui),
  urkunde = VALUES(urkunde),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_sonstiges (exponat_id, beschreibung)
SELECT id, 'Dienstbuch mit Einträgen und Stempeln.' FROM exponat WHERE inventarnummer = 'INV-0045'
UNION ALL SELECT id, 'Schulungstafel für Verkehrserziehung.' FROM exponat WHERE inventarnummer = 'INV-0046'
UNION ALL SELECT id, 'Mappe mit Einsatzprotokollen.' FROM exponat WHERE inventarnummer = 'INV-0047'
UNION ALL SELECT id, 'DVD mit Ausbildungsfilm.' FROM exponat WHERE inventarnummer = 'INV-0048'
UNION ALL SELECT id, 'Lageplan auf Papier.' FROM exponat WHERE inventarnummer = 'INV-0049'
UNION ALL SELECT id, 'Urkunde für Spender der Polizeistiftung.' FROM exponat WHERE inventarnummer = 'INV-0050'
ON DUPLICATE KEY UPDATE
  beschreibung = VALUES(beschreibung);

INSERT INTO exponat (
  inventarnummer,
  titel,
  beschreibung,
  objekt_typ,
  kategorie_id,
  aktenzahl,
  epoche,
  herkunft,
  herkunft_jahr,
  herkunft_notiz,
  standort,
  raum,
  raum_detail,
  zustand,
  zustand_notiz,
  wert,
  wert_jahr,
  wert_schaetzer,
  wert_notiz,
  wert_versicherung
) VALUES
  ('FUN-0001', 'Uniform "Kaffeepause 1974"', 'Dienstjacke mit diskreter Kaffeefleck-Patina und Notiz im Futter: "Nur eine Tasse".', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Mitte', 1974, 'Aus dem Schrank "Freitag" gerettet', 'Depot A', 'Regal 20', 'Box FU1', 'gut', 'Fleck ist historisch dokumentiert', 140.00, 2021, 'Vereinsgutachten', 'Symbol für Dienstalltag', 'Sammlungspolice 2021'),
  ('FUN-0002', 'Uniformhemd "Sommerhitze 1988"', 'Hemd mit extra grossen Achselbelüftungen, laut Legende selbst ausgeschnitten.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Süd', 1988, 'Spende eines pensionierten Beamten', 'Depot A', 'Regal 20', 'Box FU2', 'mittel', 'Naht am Kragen locker', 90.00, 2020, 'Vereinsgutachten', 'Anekdote: "Fühlte sich wie Urlaub an"', 'Sammlungspolice 2021'),
  ('FUN-0003', 'Einsatzjacke "Verkehrskontrolle 1999"', 'Jacke mit reflektierenden Streifen und Rückentasche für 12 Kellen.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Verkehrsdienst', 1999, 'Aussonderung nach Umstellung', 'Depot A', 'Regal 21', 'Box FU3', 'gut', 'Reflektoren leicht matt', 160.00, 2021, 'Vereinsgutachten', 'Rückentasche voller Rückfragen', 'Sammlungspolice 2021'),
  ('FUN-0004', 'Paradeuniform "Glanz und Gloria 1932"', 'Uniform mit Zierknöpfen, die nie ganz symmetrisch sässen.', 'uniform', @kat_uniformen, 1200, '1918-1938', 'Landespolizei', 1932, 'Übernahme aus Nachlass', 'Depot B', 'Regal 21', 'Box FU4', 'mittel', 'Knöpfe leicht schief', 520.00, 2018, 'Externer Sachverständiger', 'Der Humor steckt in den Details', 'Sammlungspolice 2021'),
  ('FUN-0005', 'Dienstmütze "Der Wind gewinnt"', 'Mütze mit verbogener Krempe, angeblich nach Einsatz bei Sturm.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Nord', 1977, 'Ein Geschenk mit Augenzwinkern', 'Depot A', 'Regal 22', 'Box FU5', 'mittel', 'Krempe gewellt', 70.00, 2019, 'Vereinsgutachten', 'Tragender Kommentar: "Hat gewonnen"', 'Sammlungspolice 2021'),
  ('FUN-0006', 'Regenmantel "Wolkenbruch 1966"', 'Regenmantel, der angeblich nie dicht war, aber immer dabei.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier West', 1966, 'Spende aus Familienbesitz', 'Depot A', 'Regal 22', 'Box FU6', 'mittel', 'Material spritzwasser-tolerant', 110.00, 2018, 'Vereinsgutachten', 'Zum Humor gehört die Geduld', 'Sammlungspolice 2021'),
  ('FUN-0007', 'Kraduniform "Leder und Lächeln"', 'Lederjacke mit eingeritztem Smiley am Innenkragen.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Kradstreife', 1969, 'Fundstück aus Werkstatt', 'Depot A', 'Regal 23', 'Box FU7', 'gut', 'Leder gepflegt', 190.00, 2020, 'Vereinsgutachten', 'Smiley ist Original', 'Sammlungspolice 2021'),
  ('FUN-0008', 'Uniformhemd "Nachtschicht 2004"', 'Hemd mit reflektierenden Knopfleisten, damit niemand die Nachtschicht vergisst.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Ost', 2004, 'Letzte Serie vor Modellwechsel', 'Depot A', 'Regal 23', 'Box FU8', 'sehr gut', 'Kaum getragen', 95.00, 2022, 'Vereinsgutachten', 'Text im Kragen: "Nicht einschlafen"', 'Sammlungspolice 2021'),
  ('FUN-0009', 'Dienstpistole "Schreibfehler 1982"', 'Deaktivierte Dienstpistole mit falsch gestanzter Seriennummer.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier Süd', 1982, 'Rückrufaktion wegen Stanzfehler', 'Waffenkammer', 'Schrank 4', 'Fach FB1', 'gut', 'Nur Ausstellungsstück', 640.00, 2021, 'Waffensachverständiger', 'Falsche Nummer macht sie berühmt', 'Sammlungspolice 2021'),
  ('FUN-0010', 'Revolver "Sechs Schüsse Glück"', 'Revolver, der im Dienst nie benutzt wurde, aber oft erzählt wird.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier Nord', 1959, 'Ehemaliger Streifendienst', 'Waffenkammer', 'Schrank 4', 'Fach FB2', 'mittel', 'Gebrauchsspuren an Griff', 410.00, 2019, 'Waffensachverständiger', 'Anekdote: "Ging immer gut"', 'Sammlungspolice 2021'),
  ('FUN-0011', 'Karabiner "Schützenfest 1939"', 'Deaktiviertes Gewehr, das angeblich mehr Salut als Einsatz sah.', 'bewaffnung', @kat_bewaffnung, 1300, '1938-1945', 'Archivübernahme', 1939, 'Festumzug-Protokoll liegt bei', 'Waffenkammer', 'Schrank 5', 'Fach FB3', 'mittel', 'Holz leicht rissig', 880.00, 2018, 'Waffensachverständiger', 'Sorgt für Diskussionen bei Führungen', 'Sammlungspolice 2021'),
  ('FUN-0012', 'Signalpistole "Wetterbericht 1971"', 'Signalpistole, berühmt für Verwechslung von Farbpatronen.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Bereitschaftspolizei', 1971, 'Hinweiszettel am Holster', 'Waffenkammer', 'Schrank 5', 'Fach FB4', 'gut', 'Deaktiviert', 300.00, 2019, 'Waffensachverständiger', 'Zettel: "Rot heisst Rot"', 'Sammlungspolice 2021'),
  ('FUN-0013', 'Maschinenpistole "Trainingsheld"', 'Ausbildungswaffe, mehr geputzt als geschossen.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Polizeischule', 1991, 'Ausbildungsetat', 'Waffenkammer', 'Schrank 5', 'Fach FB5', 'gut', 'Lauf poliert', 1100.00, 2020, 'Waffensachverständiger', 'Lächelt auf jedem Foto', 'Sammlungspolice 2021'),
  ('FUN-0014', 'Dienstgewehr "Gewichtheber"', 'Gewehr, bekannt für harte übungen im Ausbildungsparcours.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Bereitschaftspolizei', 1978, 'Aussonderung nach Umbau', 'Waffenkammer', 'Schrank 6', 'Fach FB6', 'gut', 'Deaktiviert', 960.00, 2020, 'Waffensachverständiger', 'Kommentar: "Später waren alle stark"', 'Sammlungspolice 2021'),
  ('FUN-0015', 'Schutzhelm "Großkopf 1984"', 'Helm mit extra grosser Schale, angeblich für "starke Ideen".', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1984, 'Sondergrösse', 'Depot A', 'Regal 24', 'Box FA1', 'gut', 'Innenpolster intakt', 130.00, 2019, 'Vereinsgutachten', 'Sorgt für Lacher bei Führungen', 'Sammlungspolice 2021'),
  ('FUN-0016', 'Schutzschild "Kratzerkunde"', 'Schild mit dokumentierten Kratzern, jeder mit Datum.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1994, 'übungseinsatz', 'Depot A', 'Regal 24', 'Box FA2', 'mittel', 'Kratzer mit Klebeetiketten', 150.00, 2019, 'Vereinsgutachten', 'Etiketten bleiben dran', 'Sammlungspolice 2021'),
  ('FUN-0017', 'Handschellen "Klick und Klack"', 'Handschellen mit extra lauten Ratschen, beliebt im Training.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Polizeischule', 1982, 'Ausbildungsbestand', 'Depot A', 'Regal 25', 'Box FA3', 'gut', 'Schlüssel vorhanden', 85.00, 2018, 'Vereinsgutachten', 'Der Klang ist das halbe Erlebnis', 'Sammlungspolice 2021'),
  ('FUN-0018', 'Taschenlampe "Dunkelkammer 1973"', 'Lampe mit bemerkenswertem Gewicht und sehr kurzer Laufzeit.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Streifendienst', 1973, 'Ausgemusterte Technik', 'Depot A', 'Regal 25', 'Box FA4', 'mittel', 'Batteriefach korrodiert', 45.00, 2018, 'Vereinsgutachten', 'Ironie: Wurde selten genutzt', 'Sammlungspolice 2021'),
  ('FUN-0019', 'Funkgerät "Rauschen Deluxe"', 'Funkgerät mit daürhaftem Grundrauschen, "wie Meereswellen".', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1976, 'Spende mit Kommentar', 'Depot A', 'Regal 26', 'Box FA5', 'mittel', 'Antenne leicht verbogen', 180.00, 2018, 'Vereinsgutachten', 'Zettel: "Bitte auf Meer stellen"', 'Sammlungspolice 2021'),
  ('FUN-0020', 'Dienstkoppel "Alles dran"', 'Gürtel mit Halterungen für scheinbar alles, auch für Snacks.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier West', 1991, 'Aussonderung', 'Depot A', 'Regal 26', 'Box FA6', 'gut', 'Schnalle leicht poliert', 120.00, 2019, 'Vereinsgutachten', 'Humorvoll beschriftete Halter', 'Sammlungspolice 2021'),
  ('FUN-0021', 'Einsatzrucksack "To-Do 2003"', 'Rucksack mit innenliegender Checkliste: "Schlüssel, Funk, Keks".', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 2003, 'Ausbildungsbestand', 'Depot A', 'Regal 27', 'Box FA7', 'gut', 'Reissverschluss leicht schwergangig', 95.00, 2020, 'Vereinsgutachten', 'Checkliste laminiert', 'Sammlungspolice 2021'),
  ('FUN-0022', 'Absperrband "Knotenkönig 2011"', 'Rolle Absperrband, berühmt für komplizierte Knoten.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Ost', 2011, 'übungsbestand', 'Depot A', 'Regal 27', 'Box FA8', 'sehr gut', 'Fast unbenutzt', 35.00, 2022, 'Vereinsgutachten', 'Knoten zu Demonstrationszwecken', 'Sammlungspolice 2021'),
  ('FUN-0023', 'Einsatzweste "Patchwork 2007"', 'Weste mit vielen Aufnähern, mehr Story als Stoff.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Mitte', 2007, 'Spende mit Fotoalbum', 'Depot A', 'Regal 28', 'Box FA9', 'gut', 'Aufnäher fest', 150.00, 2022, 'Vereinsgutachten', 'Jeder Aufnäher erzählt was', 'Sammlungspolice 2021'),
  ('FUN-0024', 'Streifenwagen "Käfer Kult 1963"', 'Käfer mit Sirene, die mehr wie ein Fahrrad klingt.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Süd', 1963, 'Sonderlackierung erhalten', 'Fahrzeughalle', 'Stellplatz 10', NULL, 'mittel', 'Lack matt, Sirene eigenwillig', 12500.00, 2019, 'KFZ-Gutachter', 'Beliebtes Fotomotiv', 'Sammlungspolice 2021'),
  ('FUN-0025', 'Mannschaftswagen "Krümelbus 1996"', 'Transporter mit legendarem Bröselvorrat im Fußraum.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Bereitschaftspolizei', 1996, 'Ausgemustert nach Umbau', 'Fahrzeughalle', 'Stellplatz 11', NULL, 'mittel', 'Innenraum gereinigt, Geruch bleibt', 5400.00, 2018, 'KFZ-Gutachter', 'Gerücht: wurde "Krümelbus" genannt', 'Sammlungspolice 2021'),
  ('FUN-0026', 'Streifenwagen "Blitzerfreund 2008"', 'Fahrzeug mit rekordverdächtigen Blitzfotos auf der Tür.', 'fahrzeug', @kat_fahrzeuge, 1500, 'ab 2006', 'Revier Ost', 2008, 'Dokumentation der Fotos liegt bei', 'Fahrzeughalle', 'Stellplatz 12', NULL, 'gut', 'Türfolie leicht verblasst', 9800.00, 2021, 'KFZ-Gutachter', 'Humorvolle Beschriftung innen', 'Sammlungspolice 2021'),
  ('FUN-0027', 'Motorrad "Sonderklingel 1979"', 'Krad mit Klingel am Lenker, später offiziell erlaubt.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Kradstreife', 1979, 'Werkstattumbau', 'Fahrzeughalle', 'Stellplatz 13', NULL, 'mittel', 'Klingel funktionsfähig', 6200.00, 2019, 'KFZ-Gutachter', 'Sorgt für Gelächter', 'Sammlungspolice 2021'),
  ('FUN-0028', 'Geländewagen "Schlammmeister 1986"', 'Geländewagen mit dokumentierten Schlammleveln.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Berg', 1986, 'Einsatz im Waldgebiet', 'Fahrzeughalle', 'Stellplatz 14', NULL, 'schlecht', 'Karosserie rostig', 4300.00, 2017, 'KFZ-Gutachter', 'Foto vom Schlammrekord beigelegt', 'Sammlungspolice 2021'),
  ('FUN-0029', 'Fahrzeug "Schneepflug 1972"', 'Umbau eines Streifenwagens mit Schneeschaufel für Winterdienste.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Nord', 1972, 'Winterdienstprojekt', 'Fahrzeughalle', 'Stellplatz 15', NULL, 'mittel', 'Umbau rustikal', 7200.00, 2018, 'KFZ-Gutachter', 'Einzelstück', 'Sammlungspolice 2021'),
  ('FUN-0030', 'Schreibtisch "Akte oben drauf"', 'Schreibtisch mit eingebranntem Aktenstempel im Holz.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Mitte', 1958, 'Bürosanierung', 'Depot B', 'Regal 30', 'Box FI1', 'mittel', 'Kratzer und Stempelspuren', 380.00, 2018, 'Vereinsgutachten', 'Der Stempel war schneller', 'Sammlungspolice 2021'),
  ('FUN-0031', 'Aktenschrank "Klemmt immer"', 'Aktenschrank mit berühmter klemmeneder Türe.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier West', 1974, 'Aussonderung', 'Depot B', 'Regal 30', 'Box FI2', 'mittel', 'Scharnier braucht Liebe', 220.00, 2018, 'Vereinsgutachten', 'Hinweisschild "Mit Schwung"', 'Sammlungspolice 2021'),
  ('FUN-0032', 'Bedienpult "Blinklicht 1987"', 'Leitstellenpult mit Kontrolllämpchen, die nie alle ausgingen.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 1987, 'Technikmodernisierung', 'Depot B', 'Regal 31', 'Box FI3', 'mittel', 'Anzeige ohne Strom', 780.00, 2019, 'Vereinsgutachten', 'Blinkt in Erzählungen weiter', 'Sammlungspolice 2021'),
  ('FUN-0033', 'Schreibmaschine "Lautschrift"', 'Schreibmaschine mit lauter Typen, angeblich im ganzen Flur hörbar.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Süd', 1962, 'Archivfund', 'Depot B', 'Regal 31', 'Box FI4', 'gut', 'Mechanik intakt', 240.00, 2018, 'Vereinsgutachten', 'Wird bei Führungen demonstriert', 'Sammlungspolice 2021'),
  ('FUN-0034', 'Karteinsatzwand "Magnetmagie"', 'Magnetwand mit historischer Kreis-Karte und vielen Magneten.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 1999, 'Aussonderung nach Umbau', 'Depot B', 'Regal 32', 'Box FI5', 'gut', 'Magnete vorhanden', 310.00, 2019, 'Vereinsgutachten', 'Magnete sind beliebte Requisiten', 'Sammlungspolice 2021'),
  ('FUN-0035', 'Dienststempel "Alles genehmigt"', 'Stempel mit dem freundlichsten Abdruck der Behorde.', 'inventar', @kat_inventar, 1100, '1918-1938', 'Stadtpolizei Altstadt', 1934, 'Nachlass', 'Depot B', 'Regal 32', 'Box FI6', 'gut', 'Holzgriff poliert', 170.00, 2017, 'Vereinsgutachten', 'Stempeltext besonders wohlklingend', 'Sammlungspolice 2021'),
  ('FUN-0036', 'Bürostuhl "Knarrmeister 1981"', 'Drehstuhl mit charakteristischem Knarren, bekannt im ganzen Flur.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Nord', 1981, 'Büroumbau', 'Depot B', 'Regal 33', 'Box FI7', 'mittel', 'Polster abgenutzt', 90.00, 2018, 'Vereinsgutachten', 'Knarren ist Markenzeichen', 'Sammlungspolice 2021'),
  ('FUN-0037', 'Dienstabzeichen "Schief und stolz"', 'Abzeichen mit leicht schiefem Schriftzug, offiziell nie korrigiert.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Mitte', 1956, 'Spende eines Kollegen', 'Depot B', 'Regal 40', 'Box FA10', 'gut', 'Emaille intakt', 190.00, 2018, 'Vereinsgutachten', 'Schriftzug ist unverwechselbar', 'Sammlungspolice 2021'),
  ('FUN-0038', 'Ehrenzeichen "Kekspolizei 1979"', 'Ehrenzeichen mit augenzwinkernder Widmung für "beste Kekse".', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 1979, 'Privatstiftung', 'Depot B', 'Regal 40', 'Box FA11', 'sehr gut', 'Etui vorhanden', 230.00, 2019, 'Vereinsgutachten', 'Widmung sorgt für Lächeln', 'Sammlungspolice 2021'),
  ('FUN-0039', 'Polizeistern "Goldfaden 1901"', 'Gestickter Stern mit goldfarbenem Faden und schiefer Naht.', 'abzeichen', @kat_abzeichen, 1200, '1848-1918', 'Stadtpolizei Altstadt', 1901, 'Nachlass', 'Depot B', 'Regal 41', 'Box FA12', 'mittel', 'Faden locker', 280.00, 2017, 'Vereinsgutachten', 'Schief ist authentisch', 'Sammlungspolice 2021'),
  ('FUN-0040', 'Anstecknadel "Jubiläum 2001"', 'Nadel mit übersprudelndem Jubiläumsmotto.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 2001, 'Jubiläumsfeier', 'Depot B', 'Regal 41', 'Box FA13', 'sehr gut', 'Etui vorhanden', 80.00, 2021, 'Vereinsgutachten', 'Motto: "Mehr Polizei geht nicht"', 'Sammlungspolice 2021'),
  ('FUN-0041', 'Leistungsabzeichen "Schnellster Stempel"', 'Abzeichen für besonders schnelle Aktenbearbeitung.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Süd', 1993, 'Interne Ehrung', 'Depot B', 'Regal 42', 'Box FA14', 'gut', 'Metall poliert', 150.00, 2018, 'Vereinsgutachten', 'Humorvolle Ehrung', 'Sammlungspolice 2021'),
  ('FUN-0042', 'Uniformknopf "Wanderer 1940"', 'Ein einzelner Knopf, der durch alle Abteilungen wanderte.', 'abzeichen', @kat_abzeichen, 1200, '1938-1945', 'Archivübernahme', 1940, 'Einzelstück', 'Depot B', 'Regal 42', 'Box FA15', 'gut', 'Patina erhalten', 40.00, 2017, 'Vereinsgutachten', 'Begleitheft dokumentiert Reise', 'Sammlungspolice 2021'),
  ('FUN-0043', 'Dienstbuch "Der lange Montag"', 'Dienstbuch mit länger als üblich geratenem Montagsbericht.', 'sonstiges', @kat_sonstiges, 1800, '1945-2005', 'Revier West', 1971, 'Archivfund', 'Archiv', 'Schrank 10', 'Fach FS1', 'mittel', 'Papier vergilbt', 320.00, 2017, 'Archivgutachten', 'Eintrag beginnt mit "Es war... "', 'Sammlungspolice 2021'),
  ('FUN-0044', 'Einsatzprotokoll "Entlaufene Ente"', 'Protokoll einer Tier-Rettung, mit Skizze der Ente.', 'sonstiges', @kat_sonstiges, 1700, 'ab 2006', 'Revier Ost', 2014, 'Spende aus Revierarchiv', 'Archiv', 'Schrank 10', 'Fach FS2', 'gut', 'Papier stabil', 110.00, 2021, 'Archivgutachten', 'Skizze sorgt für Schmunzeln', 'Sammlungspolice 2021'),
  ('FUN-0045', 'Schulungsplakat "Korrekte Kappe"', 'Plakat zur richtigen Trageweise der Mütze, mit Comic.', 'sonstiges', @kat_sonstiges, 1600, '1945-2005', 'Polizeischule', 1988, 'Ausbildungsarchiv', 'Archiv', 'Schrank 11', 'Fach FS3', 'gut', 'Rand leicht gewellt', 130.00, 2019, 'Archivgutachten', 'Comic-Figuren mit Polizeistern', 'Sammlungspolice 2021'),
  ('FUN-0046', 'Notizblock "Ich war nicht da"', 'Block mit vorgedruckten Ausreden für verpasste Termine.', 'sonstiges', @kat_sonstiges, 1000, '1945-2005', 'Revier Mitte', 1990, 'Bürofund', 'Archiv', 'Schrank 11', 'Fach FS4', 'gut', 'Blattanzahl vollständig', 60.00, 2019, 'Archivgutachten', 'Humorvoller Bürostandard', 'Sammlungspolice 2021'),
  ('FUN-0047', 'Dienstanweisung "Kaffeemodus"', 'Interne Anweisung zur Kaffeemaschine, mit strengen Regeln.', 'sonstiges', @kat_sonstiges, 1000, '1945-2005', 'Revier Süd', 1983, 'Aushang gefunden', 'Archiv', 'Schrank 12', 'Fach FS5', 'gut', 'Laminiert', 90.00, 2018, 'Archivgutachten', 'Regel 3 ist berühmt', 'Sammlungspolice 2021'),
  ('FUN-0048', 'Einsatzlageplan "Konfettiparade"', 'Plan für einen Karnevalsumzug, mit Konfetti-Markierungen.', 'sonstiges', @kat_sonstiges, 1700, '1945-2005', 'Revier Nord', 1995, 'Aktenplan-Ordner', 'Archiv', 'Schrank 12', 'Fach FS6', 'gut', 'Farbstifte sichtbar', 150.00, 2019, 'Archivgutachten', 'Konfetti-Zonen markiert', 'Sammlungspolice 2021'),
  ('FUN-0049', 'Urkunde "Ehrenbürger 1925"', 'Urkunde für Unterstützung der Polizeimusikkapelle.', 'sonstiges', @kat_sonstiges, 1800, '1918-1938', 'Archivübernahme', 1925, 'Originalsiegel vorhanden', 'Archiv', 'Schrank 13', 'Fach FS7', 'mittel', 'Papier brüchig', 240.00, 2016, 'Archivgutachten', 'Schöne Kalligraphie', 'Sammlungspolice 2021'),
  ('FUN-0050', 'Aufkleber "Bitte warten"', 'Rollenset mit Varianten von "Bitte warten", in 12 Sprachen.', 'sonstiges', @kat_sonstiges, 1000, 'ab 2006', 'Revier Mitte', 2010, 'Service-Upgrade', 'Archiv', 'Schrank 13', 'Fach FS8', 'sehr gut', 'Fast neu', 55.00, 2021, 'Archivgutachten', 'Mehrsprachig, aber freundlich', 'Sammlungspolice 2021')
ON DUPLICATE KEY UPDATE
  titel = VALUES(titel),
  beschreibung = VALUES(beschreibung),
  objekt_typ = VALUES(objekt_typ),
  kategorie_id = VALUES(kategorie_id),
  aktenzahl = VALUES(aktenzahl),
  epoche = VALUES(epoche),
  herkunft = VALUES(herkunft),
  herkunft_jahr = VALUES(herkunft_jahr),
  herkunft_notiz = VALUES(herkunft_notiz),
  standort = VALUES(standort),
  raum = VALUES(raum),
  raum_detail = VALUES(raum_detail),
  zustand = VALUES(zustand),
  zustand_notiz = VALUES(zustand_notiz),
  wert = VALUES(wert),
  wert_jahr = VALUES(wert_jahr),
  wert_schaetzer = VALUES(wert_schaetzer),
  wert_notiz = VALUES(wert_notiz),
  wert_versicherung = VALUES(wert_versicherung);

INSERT INTO exponat_uniform (exponat_id, art, rang, mannschaft, modell, anmerkung)
SELECT id, 'Dienstuniform', 'Inspektor', 0, 'Kaffeepause 1974', 'Fleck als Zeitzeuge' FROM exponat WHERE inventarnummer = 'FUN-0001'
UNION ALL SELECT id, 'Hemd', 'Streifendienst', 1, 'Sommer 1988', 'Belüftung nachträglich' FROM exponat WHERE inventarnummer = 'FUN-0002'
UNION ALL SELECT id, 'Einsatzjacke', 'Verkehrsdienst', 1, '1999', 'Rückentasche für Kellen' FROM exponat WHERE inventarnummer = 'FUN-0003'
UNION ALL SELECT id, 'Paradeuniform', 'Offizier', 0, '1932', 'Knöpfe schief, stolz' FROM exponat WHERE inventarnummer = 'FUN-0004'
UNION ALL SELECT id, 'Mütze', 'Streifendienst', 1, '1977', 'Krempe vom Wind' FROM exponat WHERE inventarnummer = 'FUN-0005'
UNION ALL SELECT id, 'Regenmantel', 'Streifendienst', 1, '1966', 'Regen nein, Humor ja' FROM exponat WHERE inventarnummer = 'FUN-0006'
UNION ALL SELECT id, 'Kraduniform', 'Kradstreife', 1, '1969', 'Smiley innen' FROM exponat WHERE inventarnummer = 'FUN-0007'
UNION ALL SELECT id, 'Hemd', 'Nachtschicht', 1, '2004', 'Reflektorstreifen extra' FROM exponat WHERE inventarnummer = 'FUN-0008'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  rang = VALUES(rang),
  mannschaft = VALUES(mannschaft),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_bewaffnung (exponat_id, art, modell, anmerkung)
SELECT id, 'Pistole', 'Stanzfehler 1982', 'Nur Ausstellungsstück' FROM exponat WHERE inventarnummer = 'FUN-0009'
UNION ALL SELECT id, 'Revolver', 'Model 10', 'Sechs Schüsse Glück' FROM exponat WHERE inventarnummer = 'FUN-0010'
UNION ALL SELECT id, 'Karabiner', '1939', 'Mehr Salut als Einsatz' FROM exponat WHERE inventarnummer = 'FUN-0011'
UNION ALL SELECT id, 'Signalpistole', '1971', 'Farben verwechselt' FROM exponat WHERE inventarnummer = 'FUN-0012'
UNION ALL SELECT id, 'Maschinenpistole', 'Training', 'Viel geputzt' FROM exponat WHERE inventarnummer = 'FUN-0013'
UNION ALL SELECT id, 'Gewehr', 'Parcours', 'Gewichtheber-Effekt' FROM exponat WHERE inventarnummer = 'FUN-0014'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_ausruestung (
  exponat_id,
  tasche,
  beleuchtung,
  fesselung,
  kommunikation,
  schutzausruestung,
  sonstiges,
  anmerkung
)
SELECT id, 0, 0, 0, 0, 1, 0, 'Großkopf-Helm für Ideen' FROM exponat WHERE inventarnummer = 'FUN-0015'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Kratzerkunde dokumentiert' FROM exponat WHERE inventarnummer = 'FUN-0016'
UNION ALL SELECT id, 0, 0, 1, 0, 0, 0, 'Klick und Klack Ratsche' FROM exponat WHERE inventarnummer = 'FUN-0017'
UNION ALL SELECT id, 0, 1, 0, 0, 0, 0, 'Dunkelkammer-Lampe' FROM exponat WHERE inventarnummer = 'FUN-0018'
UNION ALL SELECT id, 0, 0, 0, 1, 0, 0, 'Rauschen Deluxe' FROM exponat WHERE inventarnummer = 'FUN-0019'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Alles dran, auch Snacks' FROM exponat WHERE inventarnummer = 'FUN-0020'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 0, 'Checkliste innen' FROM exponat WHERE inventarnummer = 'FUN-0021'
UNION ALL SELECT id, 0, 0, 0, 0, 0, 1, 'Knotenkönig-Absperrband' FROM exponat WHERE inventarnummer = 'FUN-0022'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Patchwork-Aufnäher' FROM exponat WHERE inventarnummer = 'FUN-0023'
ON DUPLICATE KEY UPDATE
  tasche = VALUES(tasche),
  beleuchtung = VALUES(beleuchtung),
  fesselung = VALUES(fesselung),
  kommunikation = VALUES(kommunikation),
  schutzausruestung = VALUES(schutzausruestung),
  sonstiges = VALUES(sonstiges),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_fahrzeug (exponat_id, modell, anmerkung)
SELECT id, 'VW Käfer 1963', 'Sirene wie Fahrrad' FROM exponat WHERE inventarnummer = 'FUN-0024'
UNION ALL SELECT id, 'VW Transporter 1996', 'Krümelbus' FROM exponat WHERE inventarnummer = 'FUN-0025'
UNION ALL SELECT id, 'BMW 5er 2008', 'Blitzerfreund' FROM exponat WHERE inventarnummer = 'FUN-0026'
UNION ALL SELECT id, 'BMW Krad 1979', 'Sonderklingel' FROM exponat WHERE inventarnummer = 'FUN-0027'
UNION ALL SELECT id, 'Mercedes G 1986', 'Schlammmeister' FROM exponat WHERE inventarnummer = 'FUN-0028'
UNION ALL SELECT id, 'Umbau 1972', 'Streifenwagen mit Schneepflug' FROM exponat WHERE inventarnummer = 'FUN-0029'
ON DUPLICATE KEY UPDATE
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_inventar (exponat_id, art, modell, anmerkung)
SELECT id, 'Schreibtisch', '1958', 'Aktenstempel im Holz' FROM exponat WHERE inventarnummer = 'FUN-0030'
UNION ALL SELECT id, 'Aktenschrank', '1974', 'Tür klemmt, Hinweis "Mit Schwung"' FROM exponat WHERE inventarnummer = 'FUN-0031'
UNION ALL SELECT id, 'Bedienpult', '1987', 'Blinklicht bleibt in Erinnerung' FROM exponat WHERE inventarnummer = 'FUN-0032'
UNION ALL SELECT id, 'Schreibmaschine', '1962', 'So laut, dass sie akustisch führt' FROM exponat WHERE inventarnummer = 'FUN-0033'
UNION ALL SELECT id, 'Karteinsatzwand', '1999', 'Magnete inklusive' FROM exponat WHERE inventarnummer = 'FUN-0034'
UNION ALL SELECT id, 'Dienststempel', '1934', 'Freundlichster Abdruck' FROM exponat WHERE inventarnummer = 'FUN-0035'
UNION ALL SELECT id, 'Bürostuhl', '1981', 'Knarrmeister' FROM exponat WHERE inventarnummer = 'FUN-0036'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_abzeichen (exponat_id, art, material, etui, urkunde, anmerkung)
SELECT id, 'Dienstabzeichen', 'Emaille', 1, 0, 'Schriftzug leicht schief' FROM exponat WHERE inventarnummer = 'FUN-0037'
UNION ALL SELECT id, 'Ehrenzeichen', 'Silber', 1, 1, 'Widmung "beste Kekse"' FROM exponat WHERE inventarnummer = 'FUN-0038'
UNION ALL SELECT id, 'Polizeistern', 'Textil', 0, 0, 'Goldfaden, Naht schief' FROM exponat WHERE inventarnummer = 'FUN-0039'
UNION ALL SELECT id, 'Anstecknadel', 'Emaille', 1, 0, 'Jubiläumsmotto' FROM exponat WHERE inventarnummer = 'FUN-0040'
UNION ALL SELECT id, 'Leistungsabzeichen', 'Metall', 0, 1, 'Schnellster Stempel' FROM exponat WHERE inventarnummer = 'FUN-0041'
UNION ALL SELECT id, 'Uniformknopf', 'Metall', 0, 0, 'Wanderer zwischen Abteilungen' FROM exponat WHERE inventarnummer = 'FUN-0042'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  material = VALUES(material),
  etui = VALUES(etui),
  urkunde = VALUES(urkunde),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_sonstiges (exponat_id, beschreibung)
SELECT id, 'Dienstbuch mit besonders langem Montagsbericht.' FROM exponat WHERE inventarnummer = 'FUN-0043'
UNION ALL SELECT id, 'Einsatzprotokoll mit gezeichneter Ente.' FROM exponat WHERE inventarnummer = 'FUN-0044'
UNION ALL SELECT id, 'Schulungsplakat zur Kappenkunde, Comicstil.' FROM exponat WHERE inventarnummer = 'FUN-0045'
UNION ALL SELECT id, 'Notizblock mit vorgedruckten Ausreden.' FROM exponat WHERE inventarnummer = 'FUN-0046'
UNION ALL SELECT id, 'Dienstanweisung zur Kaffeemaschine, laminiert.' FROM exponat WHERE inventarnummer = 'FUN-0047'
UNION ALL SELECT id, 'Lageplan eines Karnevalsumzugs mit Konfetti-Zonen.' FROM exponat WHERE inventarnummer = 'FUN-0048'
UNION ALL SELECT id, 'Urkunde für Polizeimusikkapelle, mit Siegel.' FROM exponat WHERE inventarnummer = 'FUN-0049'
UNION ALL SELECT id, 'Aufkleber-Set "Bitte warten" in 12 Sprachen.' FROM exponat WHERE inventarnummer = 'FUN-0050'
ON DUPLICATE KEY UPDATE
beschreibung = VALUES(beschreibung);

INSERT INTO exponat (
  inventarnummer,
  titel,
  beschreibung,
  objekt_typ,
  kategorie_id,
  aktenzahl,
  epoche,
  herkunft,
  herkunft_jahr,
  herkunft_notiz,
  standort,
  raum,
  raum_detail,
  zustand,
  zustand_notiz,
  wert,
  wert_jahr,
  wert_schaetzer,
  wert_notiz,
  wert_versicherung
) VALUES
  ('FUN2-0001', 'Uniform "Dienst nach Mondphase"', 'Uniform mit aufgenähten Mondphasen, für angeblich bessere Einsatzplanung.', 'uniform', @kat_uniformen, 1200, 'ab 2006', 'Revier Ost', 2012, 'Ehemalige Nachtschicht, humorvoll übergeben', 'Depot A', 'Regal 50', 'Box S1', 'gut', 'Aufnäher komplett', 180.00, 2022, 'Vereinsgutachten', 'Mondphasen mit Stift nachgezogen', 'Sammlungspolice 2021'),
  ('FUN2-0002', 'Uniformhemd "Aktenstaub 1979"', 'Hemd mit feiner Staubpatina, angeblich aus dem Archivzimmer.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Archiv', 1979, 'Notiz: "Bitte nicht ausklopfen"', 'Depot A', 'Regal 50', 'Box S2', 'mittel', 'Staub als Zeitzeuge', 95.00, 2019, 'Vereinsgutachten', 'Archivduft inklusive', 'Sammlungspolice 2021'),
  ('FUN2-0003', 'Mütze "Schiefe Kappe"', 'Mütze, die konseqünt nach links zeigt, laut Legende absichtlich.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Mitte', 1968, 'Ausgemustert, aber beliebt', 'Depot A', 'Regal 51', 'Box S3', 'gut', 'Krempe daürhaft schief', 70.00, 2018, 'Vereinsgutachten', 'Schief ist das neü korrekt', 'Sammlungspolice 2021'),
  ('FUN2-0004', 'Paradeuniform "Glitzerknopf 1927"', 'Uniform mit einem Knopf, der bewusst glitzert.', 'uniform', @kat_uniformen, 1200, '1918-1938', 'Landespolizei', 1927, 'Einzelknopf als Laune', 'Depot B', 'Regal 51', 'Box S4', 'mittel', 'Stoff leicht ausgeblichen', 480.00, 2017, 'Externer Sachverständiger', 'Glitzerknopf dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0005', 'Einsatzjacke "Wendejacke 2001"', 'Jacke mit innenliegendem Muster, angeblich für verdeckte Modetage.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Bereitschaftspolizei', 2001, 'Aussonderung nach Designwechsel', 'Depot A', 'Regal 52', 'Box S5', 'gut', 'Innenmuster intakt', 150.00, 2020, 'Vereinsgutachten', 'Nur für Feierabend sichtbar', 'Sammlungspolice 2021'),
  ('FUN2-0006', 'Dienstmantel "Klingelkragen 1955"', 'Mantel mit angenähtem Glöckchen am Kragen.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Süd', 1955, 'Ursprung unklar, aber beliebt', 'Depot A', 'Regal 52', 'Box S6', 'mittel', 'Glöckchen funktioniert', 130.00, 2018, 'Vereinsgutachten', 'Glöckchen ist Original', 'Sammlungspolice 2021'),
  ('FUN2-0007', 'Kradjacke "Windkanal 1973"', 'Lederjacke mit zusätzlichen Luftschlitzen, selbst gebohrt.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Kradstreife', 1973, 'Werkstattumbau', 'Depot A', 'Regal 53', 'Box S7', 'mittel', 'Schlitze sauber', 160.00, 2019, 'Vereinsgutachten', 'Windkanal auf zwei Rädern', 'Sammlungspolice 2021'),
  ('FUN2-0008', 'Uniform "Diensthund-Stolz 1990"', 'Jacke mit Pfotenaufnäher und kleiner Danksagung.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Hundestaffel', 1990, 'Spende der Staffel', 'Depot A', 'Regal 53', 'Box S8', 'gut', 'Aufnäher fest', 170.00, 2020, 'Vereinsgutachten', 'Danksagung im Innenfutter', 'Sammlungspolice 2021'),
  ('FUN2-0009', 'Pistole "Klick ohne Knall"', 'Deaktivierte Pistole, deren Abzug immer klickt.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier West', 1984, 'Ausbildungsbestand', 'Waffenkammer', 'Schrank 10', 'Fach S9', 'gut', 'Deaktiviert', 620.00, 2021, 'Waffensachverständiger', 'Klick als Markenzeichen', 'Sammlungspolice 2021'),
  ('FUN2-0010', 'Revolver "Trommelwirbel 1962"', 'Revolver, dessen Trommel beim Drehen ein musikalisches Klackern erzeugt.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier Nord', 1962, 'übungswaffe', 'Waffenkammer', 'Schrank 10', 'Fach S10', 'mittel', 'Gebrauchsspuren', 430.00, 2019, 'Waffensachverständiger', 'Trommelwirbel auf Wunsch', 'Sammlungspolice 2021'),
  ('FUN2-0011', 'Karabiner "Ruhe bitte 1941"', 'Deaktiviertes Gewehr mit Schild "Bitte leise".', 'bewaffnung', @kat_bewaffnung, 1300, '1938-1945', 'Archivübernahme', 1941, 'Schild war Beifang', 'Waffenkammer', 'Schrank 11', 'Fach S11', 'mittel', 'Holz leicht rissig', 860.00, 2018, 'Waffensachverständiger', 'Schild bleibt dran', 'Sammlungspolice 2021'),
  ('FUN2-0012', 'Signalpistole "Wolkenmaler 1970"', 'Signalpistole, angeblich für Wetterbotschaften genutzt.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Bereitschaftspolizei', 1970, 'Anekdote in Akte', 'Waffenkammer', 'Schrank 11', 'Fach S12', 'gut', 'Deaktiviert', 310.00, 2019, 'Waffensachverständiger', 'Wetterbotschaft unbestätigt', 'Sammlungspolice 2021'),
  ('FUN2-0013', 'Maschinenpistole "Schuhregal 1993"', 'Ausbildungswaffe, die im Schrank zwischen Schuhen lagerte.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Polizeischule', 1993, 'Fund in Spind', 'Waffenkammer', 'Schrank 11', 'Fach S13', 'gut', 'Deaktiviert', 1040.00, 2020, 'Waffensachverständiger', 'Spindaufschrift erhalten', 'Sammlungspolice 2021'),
  ('FUN2-0014', 'Dienstgewehr "Regenbogenlauf"', 'Gewehr mit farbig markierten Laufabschnitten für Unterricht.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Polizeischule', 1980, 'Unterrichtsmittel', 'Waffenkammer', 'Schrank 12', 'Fach S14', 'gut', 'Deaktiviert', 980.00, 2020, 'Waffensachverständiger', 'Farben bewusst', 'Sammlungspolice 2021'),
  ('FUN2-0015', 'Sabel "Parade-Quietsch 1888"', 'Zeremonieller Sabel mit leise quietschender Scheide.', 'bewaffnung', @kat_bewaffnung, 1300, '1848-1918', 'Stadtpolizei Altstadt', 1888, 'Museumskauf', 'Depot B', 'Regal 54', 'Box S15', 'mittel', 'Scheide trocken', 740.00, 2017, 'Externer Sachverständiger', 'Quietsch ist berühmt', 'Sammlungspolice 2021'),
  ('FUN2-0016', 'Pfefferspray "Zitronenduft 2009"', 'übungsgerät mit angeblichem Zitronenduft.', 'bewaffnung', @kat_bewaffnung, 1300, 'ab 2006', 'Revier Ost', 2009, 'Ausbildungshilfe', 'Depot A', 'Regal 55', 'Box S16', 'gut', 'Entleert', 60.00, 2022, 'Vereinsgutachten', 'Duft nur Legende', 'Sammlungspolice 2021'),
  ('FUN2-0017', 'Funkgerät "Karaoke 1985"', 'Funkgerät, das bei Tests immer eine Melodie rauschte.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1985, 'Werkstattnotiz vorhanden', 'Depot A', 'Regal 56', 'Box S17', 'mittel', 'Antenne verbogen', 170.00, 2018, 'Vereinsgutachten', 'Melodie als Witz', 'Sammlungspolice 2021'),
  ('FUN2-0018', 'Handschellen "Doppelklick 1977"', 'Handschellen mit extra lautem Doppelrast.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier Nord', 1977, 'Ausbildungsbestand', 'Depot A', 'Regal 56', 'Box S18', 'gut', 'Schlüssel vorhanden', 85.00, 2018, 'Vereinsgutachten', 'Doppelklick im Training beliebt', 'Sammlungspolice 2021'),
  ('FUN2-0019', 'Schutzhelm "Spiegelbild 1992"', 'Helm mit spiegelnder Lackschicht, für Selbstkontrolle.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1992, 'Sonderlack', 'Depot A', 'Regal 57', 'Box S19', 'gut', 'Lack klar', 140.00, 2019, 'Vereinsgutachten', 'Spiegelglanz', 'Sammlungspolice 2021'),
  ('FUN2-0020', 'Schutzschild "Autogrammwand"', 'Schild mit Signaturen von Kolleginnen und Kollegen.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Mitte', 2011, 'Abschiedsgeschenk', 'Depot A', 'Regal 57', 'Box S20', 'gut', 'Signaturen erhalten', 160.00, 2022, 'Vereinsgutachten', 'Namensliste in Akte', 'Sammlungspolice 2021'),
  ('FUN2-0021', 'Taschenlampe "Batterie-Drama 1971"', 'Lampe mit fachgerecht angeschmorten Kontakten.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Streifendienst', 1971, 'Defekt als Lehrstück', 'Depot A', 'Regal 58', 'Box S21', 'mittel', 'Batteriefach korrodiert', 35.00, 2018, 'Vereinsgutachten', 'Lehrstück im Umgang', 'Sammlungspolice 2021'),
  ('FUN2-0022', 'Dienstkoppel "Werkzeugband 1989"', 'Gürtel mit Werkzeughalter und kleinen Notizzetteln.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier West', 1989, 'Werkstattfund', 'Depot A', 'Regal 58', 'Box S22', 'gut', 'Schnalle intakt', 115.00, 2019, 'Vereinsgutachten', 'Notizzettel laminiert', 'Sammlungspolice 2021'),
  ('FUN2-0023', 'Einsatzrucksack "Wunderfach"', 'Rucksack mit Geheimfach, das niemand findet.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Bereitschaftspolizei', 2007, 'übungsbestand', 'Depot A', 'Regal 59', 'Box S23', 'gut', 'Reissverschluss ok', 95.00, 2021, 'Vereinsgutachten', 'Geheimfach dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0024', 'Absperrband "Spirale 2013"', 'Bandrolle mit besonders kunstvollen Spiralwicklungen.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Ost', 2013, 'übungsbestand', 'Depot A', 'Regal 59', 'Box S24', 'sehr gut', 'Unbenutzt', 40.00, 2022, 'Vereinsgutachten', 'Spiralen fotografiert', 'Sammlungspolice 2021'),
  ('FUN2-0025', 'Einsatzweste "Klett-Labyrinth"', 'Weste mit mehr Klett als Stoff, für Experimente.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Mitte', 2010, 'Testserie', 'Depot A', 'Regal 60', 'Box S25', 'gut', 'Klett stark', 150.00, 2022, 'Vereinsgutachten', 'Klettfelder beschriftet', 'Sammlungspolice 2021'),
  ('FUN2-0026', 'Streifenwagen "Hupe in Dur 1961"', 'Fahrzeug mit Hupe, die wie ein Dur-Akkord klingt.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Süd', 1961, 'Werkstattumbau', 'Fahrzeughalle', 'Stellplatz 20', NULL, 'mittel', 'Hupe klingt eigen', 11800.00, 2018, 'KFZ-Gutachter', 'Musikalische Hupe dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0027', 'Mannschaftswagen "Sitzkissen 1994"', 'Transporter mit legenderen Sitzkissen, handgenäht.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Bereitschaftspolizei', 1994, 'Ausgemustert', 'Fahrzeughalle', 'Stellplatz 21', NULL, 'mittel', 'Polster abgenutzt', 5200.00, 2018, 'KFZ-Gutachter', 'Kissen liegen bei', 'Sammlungspolice 2021'),
  ('FUN2-0028', 'Streifenwagen "Sticker-Edition 2006"', 'Fahrzeug mit internen Aufklebern für gute Laune.', 'fahrzeug', @kat_fahrzeuge, 1500, 'ab 2006', 'Revier Ost', 2006, 'Übergangsjahr', 'Fahrzeughalle', 'Stellplatz 22', NULL, 'gut', 'Aufkleber verblasst', 9400.00, 2021, 'KFZ-Gutachter', 'Aufkleber dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0029', 'Motorrad "Flüstermotor 1982"', 'Krad mit ungewöhnlich leiser Auspuffanlage.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Kradstreife', 1982, 'Umbau im Rahmen einer Wette', 'Fahrzeughalle', 'Stellplatz 23', NULL, 'mittel', 'Auspuff original im Lager', 6100.00, 2019, 'KFZ-Gutachter', 'Leise, aber schnell', 'Sammlungspolice 2021'),
  ('FUN2-0030', 'Geländewagen "Feldtest 1988"', 'Fahrzeug mit sichtbaren Feldspuren und humorvollem Schriftzug.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Berg', 1988, 'übungsfahrzeug', 'Fahrzeughalle', 'Stellplatz 24', NULL, 'schlecht', 'Rost und Dellen', 4100.00, 2017, 'KFZ-Gutachter', 'Schriftzug erhalten', 'Sammlungspolice 2021'),
  ('FUN2-0031', 'Fahrzeug "Weihnachtsdienst 1976"', 'Streifenwagen mit roter Deko aus dem Winterdienst.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Nord', 1976, 'Weihnachtseinsatz', 'Fahrzeughalle', 'Stellplatz 25', NULL, 'mittel', 'Deko konserviert', 6900.00, 2018, 'KFZ-Gutachter', 'Deko in Akte', 'Sammlungspolice 2021'),
  ('FUN2-0032', 'Schreibtisch "Zettelsturm 1960"', 'Schreibtisch mit eingeritzten Markierungen für Post-its.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Mitte', 1960, 'Büroumbau', 'Depot B', 'Regal 60', 'Box S32', 'mittel', 'Kratzer sichtbar', 360.00, 2018, 'Vereinsgutachten', 'Markierungen gelten als Kult', 'Sammlungspolice 2021'),
  ('FUN2-0033', 'Aktenschrank "Geheimfach 1978"', 'Aktenschrank mit verstecktem Fach hinter Rückwand.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier West', 1978, 'Umbauprojekt', 'Depot B', 'Regal 60', 'Box S33', 'gut', 'Schloss ok', 240.00, 2019, 'Vereinsgutachten', 'Geheimfach dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0034', 'Bedienpult "Lichtorgel 1984"', 'Pult mit Lampenreihe, die wie eine Lichtorgel aussieht.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 1984, 'Technikwechsel', 'Depot B', 'Regal 61', 'Box S34', 'mittel', 'Keine Stromversorgung', 700.00, 2019, 'Vereinsgutachten', 'Lampenfolge notiert', 'Sammlungspolice 2021'),
  ('FUN2-0035', 'Schreibmaschine "Tempo 1959"', 'Schreibmaschine mit extra schweren Tasten für schnellen Anschlag.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Süd', 1959, 'Archivfund', 'Depot B', 'Regal 61', 'Box S35', 'gut', 'Mechanik intakt', 220.00, 2018, 'Vereinsgutachten', 'Tastenfederung straff', 'Sammlungspolice 2021'),
  ('FUN2-0036', 'Karteinsatzwand "Magnetregen 2000"', 'Magnetwand mit Dutzenden winziger Magnete, farblich sortiert.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 2000, 'Aussonderung', 'Depot B', 'Regal 62', 'Box S36', 'gut', 'Magnete komplett', 320.00, 2020, 'Vereinsgutachten', 'Farbschema dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0037', 'Dienststempel "Kringel 1931"', 'Stempel mit dekorativem Kringel statt normalem Rand.', 'inventar', @kat_inventar, 1100, '1918-1938', 'Stadtpolizei Altstadt', 1931, 'Nachlass', 'Depot B', 'Regal 62', 'Box S37', 'gut', 'Holzgriff erhalten', 160.00, 2017, 'Vereinsgutachten', 'Kringel ist absichtlich', 'Sammlungspolice 2021'),
  ('FUN2-0038', 'Bürostuhl "Federglück 1986"', 'Stuhl mit besonders weicher Federung, fast wie Trampolin.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Nord', 1986, 'Büroumbau', 'Depot B', 'Regal 63', 'Box S38', 'mittel', 'Polster weich', 95.00, 2018, 'Vereinsgutachten', 'Federn quietschen leicht', 'Sammlungspolice 2021'),
  ('FUN2-0039', 'Dienstabzeichen "Knickkante 1952"', 'Abzeichen mit sauberer Knickkante, als Verwechslung gespeichert.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Mitte', 1952, 'Ausgabe mit Fehler', 'Depot B', 'Regal 70', 'Box S39', 'gut', 'Emaille intakt', 170.00, 2018, 'Vereinsgutachten', 'Knickkante dokumentiert', 'Sammlungspolice 2021'),
  ('FUN2-0040', 'Ehrenzeichen "Schnellster Stuhlkreis"', 'Ehrenzeichen für die schnellste Besprechung.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 1986, 'Interne Ehrung', 'Depot B', 'Regal 70', 'Box S40', 'sehr gut', 'Etui vorhanden', 210.00, 2019, 'Vereinsgutachten', 'Stuhlkreis-Anekdote beigelegt', 'Sammlungspolice 2021'),
  ('FUN2-0041', 'Polizeistern "Glitzerfolie 1904"', 'Stern mit dünnem Glitzerfilm, für Festtage.', 'abzeichen', @kat_abzeichen, 1200, '1848-1918', 'Stadtpolizei Altstadt', 1904, 'Festliche Variante', 'Depot B', 'Regal 71', 'Box S41', 'mittel', 'Glitzer leicht verblasst', 290.00, 2017, 'Vereinsgutachten', 'Festtagsnotiz vorhanden', 'Sammlungspolice 2021'),
  ('FUN2-0042', 'Anstecknadel "Ironie 2005"', 'Nadel mit Motto: "Bitte ruhig bleiben".', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 2005, 'Jubiläumsfeier', 'Depot B', 'Regal 71', 'Box S42', 'sehr gut', 'Etui vorhanden', 75.00, 2021, 'Vereinsgutachten', 'Motto beliebt', 'Sammlungspolice 2021'),
  ('FUN2-0043', 'Leistungsabzeichen "Nachtschicht 1998"', 'Abzeichen für die längste Nachtschicht, humorvoll verliehen.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Süd', 1998, 'Interne Ehrung', 'Depot B', 'Regal 72', 'Box S43', 'gut', 'Metall poliert', 140.00, 2018, 'Vereinsgutachten', 'Urkunde liegt bei', 'Sammlungspolice 2021'),
  ('FUN2-0044', 'Uniformknopf "Ersatzheld"', 'Ein einzelner Knopf mit eigener Inventarkarte.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Archivübernahme', 1966, 'Ersatzteilkiste', 'Depot B', 'Regal 72', 'Box S44', 'gut', 'Patina erhalten', 35.00, 2017, 'Vereinsgutachten', 'Eigenständiger Eintrag', 'Sammlungspolice 2021'),
  ('FUN2-0045', 'Dienstbuch "Keksnotizen"', 'Dienstbuch mit Randnotizen über Kekse und Kaffee.', 'sonstiges', @kat_sonstiges, 1800, '1945-2005', 'Revier West', 1974, 'Archivfund', 'Archiv', 'Schrank 20', 'Fach S45', 'mittel', 'Papier vergilbt', 280.00, 2017, 'Archivgutachten', 'Notizen sind harmlos', 'Sammlungspolice 2021'),
  ('FUN2-0046', 'Einsatzprotokoll "Verirrter Ballon"', 'Protokoll einer Rettung eines grossen Heliumballons.', 'sonstiges', @kat_sonstiges, 1700, 'ab 2006', 'Revier Ost', 2015, 'Spende aus Revierarchiv', 'Archiv', 'Schrank 20', 'Fach S46', 'gut', 'Papier stabil', 120.00, 2021, 'Archivgutachten', 'Skizze des Ballons', 'Sammlungspolice 2021'),
  ('FUN2-0047', 'Schulungsplakat "Funkdisziplin"', 'Plakat mit Comic-Figuren und Sprechblasen.', 'sonstiges', @kat_sonstiges, 1600, '1945-2005', 'Polizeischule', 1984, 'Ausbildungsarchiv', 'Archiv', 'Schrank 21', 'Fach S47', 'gut', 'Rand leicht gewellt', 140.00, 2019, 'Archivgutachten', 'Comicstil bewusst', 'Sammlungspolice 2021'),
  ('FUN2-0048', 'Notizblock "Einsatzpausen"', 'Block mit vorgedruckten Pausenzeiten und Smiley-Kästchen.', 'sonstiges', @kat_sonstiges, 1000, 'ab 2006', 'Revier Mitte', 2008, 'Bürofund', 'Archiv', 'Schrank 21', 'Fach S48', 'gut', 'Blattanzahl voll', 55.00, 2021, 'Archivgutachten', 'Smiley-Kästchen liebevoll', 'Sammlungspolice 2021'),
  ('FUN2-0049', 'Dienstanweisung "Tür auf oder zu"', 'Anweisung, die zwischen offen und geschlossen schwankt.', 'sonstiges', @kat_sonstiges, 1000, '1945-2005', 'Revier Süd', 1981, 'Aushang gefunden', 'Archiv', 'Schrank 22', 'Fach S49', 'gut', 'Laminiert', 85.00, 2018, 'Archivgutachten', 'Text mit Korrekturen', 'Sammlungspolice 2021'),
  ('FUN2-0050', 'Urkunde "Bester Aktenstapel 1937"', 'Urkunde für den ordentlichsten Aktenstapel, feierlich gestempelt.', 'sonstiges', @kat_sonstiges, 1800, '1918-1938', 'Archivübernahme', 1937, 'Originalsiegel vorhanden', 'Archiv', 'Schrank 22', 'Fach S50', 'mittel', 'Papier brüchig', 230.00, 2016, 'Archivgutachten', 'Siegel klar lesbar', 'Sammlungspolice 2021')
ON DUPLICATE KEY UPDATE
  titel = VALUES(titel),
  beschreibung = VALUES(beschreibung),
  objekt_typ = VALUES(objekt_typ),
  kategorie_id = VALUES(kategorie_id),
  aktenzahl = VALUES(aktenzahl),
  epoche = VALUES(epoche),
  herkunft = VALUES(herkunft),
  herkunft_jahr = VALUES(herkunft_jahr),
  herkunft_notiz = VALUES(herkunft_notiz),
  standort = VALUES(standort),
  raum = VALUES(raum),
  raum_detail = VALUES(raum_detail),
  zustand = VALUES(zustand),
  zustand_notiz = VALUES(zustand_notiz),
  wert = VALUES(wert),
  wert_jahr = VALUES(wert_jahr),
  wert_schaetzer = VALUES(wert_schaetzer),
  wert_notiz = VALUES(wert_notiz),
  wert_versicherung = VALUES(wert_versicherung);

INSERT INTO exponat_uniform (exponat_id, art, rang, mannschaft, modell, anmerkung)
SELECT id, 'Dienstuniform', 'Nachtschicht', 1, 'Mondphase 2012', 'Mondaufnäher' FROM exponat WHERE inventarnummer = 'FUN2-0001'
UNION ALL SELECT id, 'Hemd', 'Archiv', 0, 'Aktenstaub 1979', 'Staubpatina' FROM exponat WHERE inventarnummer = 'FUN2-0002'
UNION ALL SELECT id, 'Mütze', 'Streifendienst', 1, 'Schiefe Kappe', 'Krempe absichtlich' FROM exponat WHERE inventarnummer = 'FUN2-0003'
UNION ALL SELECT id, 'Paradeuniform', 'Offizier', 0, 'Glitzerknopf 1927', 'Ein Knopf glitzert' FROM exponat WHERE inventarnummer = 'FUN2-0004'
UNION ALL SELECT id, 'Einsatzjacke', 'Bereitschaft', 1, 'Wendejacke 2001', 'Innenmuster' FROM exponat WHERE inventarnummer = 'FUN2-0005'
UNION ALL SELECT id, 'Dienstmantel', 'Streifendienst', 1, 'Klingelkragen 1955', 'Glöckchen am Kragen' FROM exponat WHERE inventarnummer = 'FUN2-0006'
UNION ALL SELECT id, 'Kradjacke', 'Kradstreife', 1, 'Windkanal 1973', 'Luftschlitze' FROM exponat WHERE inventarnummer = 'FUN2-0007'
UNION ALL SELECT id, 'Dienstjacke', 'Hundestaffel', 1, 'Pfoten 1990', 'Pfotenaufnäher' FROM exponat WHERE inventarnummer = 'FUN2-0008'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  rang = VALUES(rang),
  mannschaft = VALUES(mannschaft),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_bewaffnung (exponat_id, art, modell, anmerkung)
SELECT id, 'Pistole', 'Klick ohne Knall', 'Abzug klickt' FROM exponat WHERE inventarnummer = 'FUN2-0009'
UNION ALL SELECT id, 'Revolver', 'Trommelwirbel 1962', 'Musikalisches Klackern' FROM exponat WHERE inventarnummer = 'FUN2-0010'
UNION ALL SELECT id, 'Karabiner', 'Ruhe bitte 1941', 'Schild am Gewehr' FROM exponat WHERE inventarnummer = 'FUN2-0011'
UNION ALL SELECT id, 'Signalpistole', 'Wolkenmaler 1970', 'Wetterbotschaft' FROM exponat WHERE inventarnummer = 'FUN2-0012'
UNION ALL SELECT id, 'Maschinenpistole', 'Schuhregal 1993', 'Spindfund' FROM exponat WHERE inventarnummer = 'FUN2-0013'
UNION ALL SELECT id, 'Gewehr', 'Regenbogenlauf 1980', 'Farbcodiert' FROM exponat WHERE inventarnummer = 'FUN2-0014'
UNION ALL SELECT id, 'Sabel', 'Parade-Quietsch 1888', 'Scheide quietscht' FROM exponat WHERE inventarnummer = 'FUN2-0015'
UNION ALL SELECT id, 'Sprühgerät', 'Zitronenduft 2009', 'übungsgerät' FROM exponat WHERE inventarnummer = 'FUN2-0016'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_ausruestung (
  exponat_id,
  tasche,
  beleuchtung,
  fesselung,
  kommunikation,
  schutzausruestung,
  sonstiges,
  anmerkung
)
SELECT id, 0, 0, 0, 1, 0, 0, 'Karaoke-Rauschen' FROM exponat WHERE inventarnummer = 'FUN2-0017'
UNION ALL SELECT id, 0, 0, 1, 0, 0, 0, 'Doppelklick-Ratsche' FROM exponat WHERE inventarnummer = 'FUN2-0018'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Spiegelhelm' FROM exponat WHERE inventarnummer = 'FUN2-0019'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Autogrammwand' FROM exponat WHERE inventarnummer = 'FUN2-0020'
UNION ALL SELECT id, 0, 1, 0, 0, 0, 0, 'Batterie-Drama' FROM exponat WHERE inventarnummer = 'FUN2-0021'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Werkzeugband mit Notizzetteln' FROM exponat WHERE inventarnummer = 'FUN2-0022'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 0, 'Geheimfach dokumentiert' FROM exponat WHERE inventarnummer = 'FUN2-0023'
UNION ALL SELECT id, 0, 0, 0, 0, 0, 1, 'Spiralenwicklungen' FROM exponat WHERE inventarnummer = 'FUN2-0024'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Klett-Labyrinth' FROM exponat WHERE inventarnummer = 'FUN2-0025'
ON DUPLICATE KEY UPDATE
  tasche = VALUES(tasche),
  beleuchtung = VALUES(beleuchtung),
  fesselung = VALUES(fesselung),
  kommunikation = VALUES(kommunikation),
  schutzausruestung = VALUES(schutzausruestung),
  sonstiges = VALUES(sonstiges),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_fahrzeug (exponat_id, modell, anmerkung)
SELECT id, 'Streifenwagen 1961', 'Hupe in Dur' FROM exponat WHERE inventarnummer = 'FUN2-0026'
UNION ALL SELECT id, 'Transporter 1994', 'Sitzkissen handgenäht' FROM exponat WHERE inventarnummer = 'FUN2-0027'
UNION ALL SELECT id, 'Streifenwagen 2006', 'Sticker-Edition' FROM exponat WHERE inventarnummer = 'FUN2-0028'
UNION ALL SELECT id, 'Krad 1982', 'Flüstermotor' FROM exponat WHERE inventarnummer = 'FUN2-0029'
UNION ALL SELECT id, 'Geländewagen 1988', 'Feldtest-Schriftzug' FROM exponat WHERE inventarnummer = 'FUN2-0030'
UNION ALL SELECT id, 'Streifenwagen 1976', 'Weihnachtsdeko' FROM exponat WHERE inventarnummer = 'FUN2-0031'
ON DUPLICATE KEY UPDATE
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_inventar (exponat_id, art, modell, anmerkung)
SELECT id, 'Schreibtisch', '1960', 'Markierungen für Zettel' FROM exponat WHERE inventarnummer = 'FUN2-0032'
UNION ALL SELECT id, 'Aktenschrank', '1978', 'Geheimfach vorhanden' FROM exponat WHERE inventarnummer = 'FUN2-0033'
UNION ALL SELECT id, 'Bedienpult', '1984', 'Lichtorgel-Lampen' FROM exponat WHERE inventarnummer = 'FUN2-0034'
UNION ALL SELECT id, 'Schreibmaschine', '1959', 'Schwere Tasten' FROM exponat WHERE inventarnummer = 'FUN2-0035'
UNION ALL SELECT id, 'Karteinsatzwand', '2000', 'Magnete farblich sortiert' FROM exponat WHERE inventarnummer = 'FUN2-0036'
UNION ALL SELECT id, 'Dienststempel', '1931', 'Kringelrand' FROM exponat WHERE inventarnummer = 'FUN2-0037'
UNION ALL SELECT id, 'Bürostuhl', '1986', 'Federung wie Trampolin' FROM exponat WHERE inventarnummer = 'FUN2-0038'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_abzeichen (exponat_id, art, material, etui, urkunde, anmerkung)
SELECT id, 'Dienstabzeichen', 'Emaille', 1, 0, 'Knickkante als Merkmal' FROM exponat WHERE inventarnummer = 'FUN2-0039'
UNION ALL SELECT id, 'Ehrenzeichen', 'Silber', 1, 1, 'Schnellster Stuhlkreis' FROM exponat WHERE inventarnummer = 'FUN2-0040'
UNION ALL SELECT id, 'Polizeistern', 'Textil', 0, 0, 'Glitzerfolie für Festtage' FROM exponat WHERE inventarnummer = 'FUN2-0041'
UNION ALL SELECT id, 'Anstecknadel', 'Emaille', 1, 0, 'Bitte ruhig bleiben' FROM exponat WHERE inventarnummer = 'FUN2-0042'
UNION ALL SELECT id, 'Leistungsabzeichen', 'Metall', 0, 1, 'Längste Nachtschicht' FROM exponat WHERE inventarnummer = 'FUN2-0043'
UNION ALL SELECT id, 'Uniformknopf', 'Metall', 0, 0, 'Ersatzheld' FROM exponat WHERE inventarnummer = 'FUN2-0044'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  material = VALUES(material),
  etui = VALUES(etui),
  urkunde = VALUES(urkunde),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_sonstiges (exponat_id, beschreibung)
SELECT id, 'Dienstbuch mit Randnotizen über Kekse und Kaffee.' FROM exponat WHERE inventarnummer = 'FUN2-0045'
UNION ALL SELECT id, 'Einsatzprotokoll einer Heliumballon-Rettung.' FROM exponat WHERE inventarnummer = 'FUN2-0046'
UNION ALL SELECT id, 'Schulungsplakat mit Comic-Figuren zur Funkdisziplin.' FROM exponat WHERE inventarnummer = 'FUN2-0047'
UNION ALL SELECT id, 'Notizblock mit Smiley-Kästchen für Pausen.' FROM exponat WHERE inventarnummer = 'FUN2-0048'
UNION ALL SELECT id, 'Dienstanweisung mit Korrekturen zu Tür auf oder zu.' FROM exponat WHERE inventarnummer = 'FUN2-0049'
UNION ALL SELECT id, 'Urkunde für den ordentlichsten Aktenstapel.' FROM exponat WHERE inventarnummer = 'FUN2-0050'
ON DUPLICATE KEY UPDATE
  beschreibung = VALUES(beschreibung);
  
INSERT INTO exponat (
  inventarnummer,
  titel,
  beschreibung,
  objekt_typ,
  kategorie_id,
  aktenzahl,
  epoche,
  herkunft,
  herkunft_jahr,
  herkunft_notiz,
  standort,
  raum,
  raum_detail,
  zustand,
  zustand_notiz,
  wert,
  wert_jahr,
  wert_schaetzer,
  wert_notiz,
  wert_versicherung
) VALUES
  ('FUN3-0001', 'Uniform "Dienst nach Wetterfahne"', 'Uniform mit aufgenähten Windrichtungen, angeblich für bessere Laune im Einsatz.', 'uniform', @kat_uniformen, 1200, 'ab 2006', 'Revier Ost', 2013, 'Notiz: "Zeigt immer Richtung Kantine"', 'Depot A', 'Regal 80', 'Box T1', 'gut', 'Aufnäher sauber', 190.00, 2022, 'Vereinsgutachten', 'Windrichtungen per Hand genäht', 'Sammlungspolice 2021'),
  ('FUN3-0002', 'Uniformhemd "Blätterwald 1976"', 'Hemd mit gestickten Blättern in den Nähten, als Tarnung für Papierstapel.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Archiv', 1976, 'Hemd roch nach Akten', 'Depot A', 'Regal 80', 'Box T2', 'mittel', 'Stoff leicht dünn', 85.00, 2019, 'Vereinsgutachten', 'Blätter gestickt, nicht echt', 'Sammlungspolice 2021'),
  ('FUN3-0003', 'Mütze "Schiefwinkel 1964"', 'Mütze mit festem Schiefwinkel von 12 Grad, laut Legende Norm.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Mitte', 1964, 'Aussage: "So gehört sich das"', 'Depot A', 'Regal 81', 'Box T3', 'gut', 'Krempe stabil', 75.00, 2018, 'Vereinsgutachten', 'Schiefwinkel dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0004', 'Paradeuniform "Knistern 1931"', 'Uniform mit leicht knisterndem Stoff, angeblich für Eindruck.', 'uniform', @kat_uniformen, 1200, '1918-1938', 'Landespolizei', 1931, 'Vermerk: "Knistern gewünscht"', 'Depot B', 'Regal 81', 'Box T4', 'mittel', 'Stoff sprde', 490.00, 2017, 'Externer Sachverständiger', 'Knistern wird vorgeführt', 'Sammlungspolice 2021'),
  ('FUN3-0005', 'Einsatzjacke "Wende-Drama 2002"', 'Jacke mit innenliegendem kariertem Muster, nur bei Mut.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Bereitschaftspolizei', 2002, 'Geplant als Spassprojekt', 'Depot A', 'Regal 82', 'Box T5', 'gut', 'Innenmuster intakt', 160.00, 2020, 'Vereinsgutachten', 'Kariert und stolz', 'Sammlungspolice 2021'),
  ('FUN3-0006', 'Dienstmantel "Klingelkonzert 1957"', 'Mantel mit drei kleinen Glöckchen, angeblich als Warnsignal.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Revier Süd', 1957, 'Umbau durch Schneider', 'Depot A', 'Regal 82', 'Box T6', 'mittel', 'Glöckchen klirren', 125.00, 2018, 'Vereinsgutachten', 'Glöckchen original', 'Sammlungspolice 2021'),
  ('FUN3-0007', 'Kradjacke "Luftloch 1971"', 'Lederjacke mit kunstvollen Luftlöcher-Bohren im Rücken.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Kradstreife', 1971, 'Eigenarbeit in der Werkstatt', 'Depot A', 'Regal 83', 'Box T7', 'mittel', 'Leder trocken', 150.00, 2019, 'Vereinsgutachten', 'Luftlöcher in Herzform', 'Sammlungspolice 2021'),
  ('FUN3-0008', 'Uniform "Diensthund-Orchester 1994"', 'Jacke mit Pfotenaufnähern und einer kleinen Notenlinie am Saum.', 'uniform', @kat_uniformen, 1200, '1945-2005', 'Hundestaffel', 1994, 'Spende mit Foto', 'Depot A', 'Regal 83', 'Box T8', 'gut', 'Aufnäher fest', 175.00, 2020, 'Vereinsgutachten', 'Notenlinie für "Wau-Walzer"', 'Sammlungspolice 2021'),
  ('FUN3-0009', 'Pistole "Ping statt Peng"', 'Deaktivierte Pistole mit Feder, die ein kleines "Ping" erzeugt.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier West', 1985, 'übungswaffe', 'Waffenkammer', 'Schrank 20', 'Fach T9', 'gut', 'Deaktiviert', 610.00, 2021, 'Waffensachverständiger', 'Ping als Showeffekt', 'Sammlungspolice 2021'),
  ('FUN3-0010', 'Revolver "Trommel-Samba 1960"', 'Revolver, dessen Trommel im Rhythmus klappert, wenn man sie dreht.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Revier Nord', 1960, 'übungsbestand', 'Waffenkammer', 'Schrank 20', 'Fach T10', 'mittel', 'Gebrauchsspuren', 420.00, 2019, 'Waffensachverständiger', 'Samba nur bei guter Laune', 'Sammlungspolice 2021'),
  ('FUN3-0011', 'Karabiner "Flüsterschild 1940"', 'Gewehr mit Schild "Bitte flüstern, schlafen in der Nähe".', 'bewaffnung', @kat_bewaffnung, 1300, '1938-1945', 'Archivübernahme', 1940, 'Schild war beigelegt', 'Waffenkammer', 'Schrank 21', 'Fach T11', 'mittel', 'Holz rissig', 850.00, 2018, 'Waffensachverständiger', 'Schild bleibt dran', 'Sammlungspolice 2021'),
  ('FUN3-0012', 'Signalpistole "Wolkenpöt 1972"', 'Signalpistole, angeblich für Gedichte am Himmel.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Bereitschaftspolizei', 1972, 'Anekdote in Akte', 'Waffenkammer', 'Schrank 21', 'Fach T12', 'gut', 'Deaktiviert', 320.00, 2019, 'Waffensachverständiger', 'Gedicht nicht belegt', 'Sammlungspolice 2021'),
  ('FUN3-0013', 'Maschinenpistole "Spindheld 1992"', 'Ausbildungswaffe, die jahrelang im Spind ruhte.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Polizeischule', 1992, 'Spindnummer 23', 'Waffenkammer', 'Schrank 21', 'Fach T13', 'gut', 'Deaktiviert', 1020.00, 2020, 'Waffensachverständiger', 'Spindnummer dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0014', 'Dienstgewehr "Regenbogenkurs"', 'Gewehr mit farbigen Aufklebern, als Unterrichtshilfe.', 'bewaffnung', @kat_bewaffnung, 1300, '1945-2005', 'Polizeischule', 1981, 'Unterrichtsmittel', 'Waffenkammer', 'Schrank 22', 'Fach T14', 'gut', 'Deaktiviert', 990.00, 2020, 'Waffensachverständiger', 'Farbcodierung erhalten', 'Sammlungspolice 2021'),
  ('FUN3-0015', 'Sabel "Parade-Zirp 1891"', 'Zeremonieller Sabel mit leise zirpender Scheide.', 'bewaffnung', @kat_bewaffnung, 1300, '1848-1918', 'Stadtpolizei Altstadt', 1891, 'Museumskauf', 'Depot B', 'Regal 84', 'Box T15', 'mittel', 'Scheide trocken', 760.00, 2017, 'Externer Sachverständiger', 'Zirp-Geräusch berühmt', 'Sammlungspolice 2021'),
  ('FUN3-0016', 'Pfefferspray "Lavendel 2010"', 'übungsgerät mit aufgeklebtem Lavendelbild.', 'bewaffnung', @kat_bewaffnung, 1300, 'ab 2006', 'Revier Ost', 2010, 'Ausbildungshilfe', 'Depot A', 'Regal 85', 'Box T16', 'gut', 'Entleert', 60.00, 2022, 'Vereinsgutachten', 'Lavendel nur optisch', 'Sammlungspolice 2021'),
  ('FUN3-0017', 'Funkgerät "Radio-Piraten"', 'Funkgerät, das ab und zu Musikgeräusche rauschte.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1986, 'Werkstattnotiz vorhanden', 'Depot A', 'Regal 86', 'Box T17', 'mittel', 'Antenne verbogen', 170.00, 2018, 'Vereinsgutachten', 'Musik nur Legende', 'Sammlungspolice 2021'),
  ('FUN3-0018', 'Handschellen "Dreiklick 1978"', 'Handschellen mit extra lauter Rastung, dreifach klickend.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier Nord', 1978, 'Ausbildungsbestand', 'Depot A', 'Regal 86', 'Box T18', 'gut', 'Schlüssel vorhanden', 85.00, 2018, 'Vereinsgutachten', 'Dreiklick als Markenzeichen', 'Sammlungspolice 2021'),
  ('FUN3-0019', 'Schutzhelm "Spiegelkugel 1993"', 'Helm mit kleinen Spiegelplaketten, reflektiert Licht.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Bereitschaftspolizei', 1993, 'Sonderlack', 'Depot A', 'Regal 87', 'Box T19', 'gut', 'Plaketten fest', 145.00, 2019, 'Vereinsgutachten', 'Reflektion dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0020', 'Schutzschild "Echowand"', 'Schild, das beim Draufklopfen immer gleich klingt.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Mitte', 2012, 'Abschiedsgeschenk', 'Depot A', 'Regal 87', 'Box T20', 'gut', 'Kratzer leicht', 155.00, 2022, 'Vereinsgutachten', 'Klangprobe dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0021', 'Taschenlampe "Batterieoper 1970"', 'Lampe mit dramatischem Flackern und kurzem Finale.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Streifendienst', 1970, 'Defekt als Lehrstück', 'Depot A', 'Regal 88', 'Box T21', 'mittel', 'Batteriefach korrodiert', 35.00, 2018, 'Vereinsgutachten', 'Finale wurde notiert', 'Sammlungspolice 2021'),
  ('FUN3-0022', 'Dienstkoppel "Werkzeugwald 1988"', 'Gürtel mit Haltern für kleine Werkzeuge und Snacks.', 'ausruestung', @kat_ausruestung, 1400, '1945-2005', 'Revier West', 1988, 'Werkstattfund', 'Depot A', 'Regal 88', 'Box T22', 'gut', 'Schnalle intakt', 120.00, 2019, 'Vereinsgutachten', 'Haltersystem erklärt', 'Sammlungspolice 2021'),
  ('FUN3-0023', 'Einsatzrucksack "Labyrinth 2008"', 'Rucksack mit extra vielen Fächer, keiner findet alles.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Bereitschaftspolizei', 2008, 'übungsbestand', 'Depot A', 'Regal 89', 'Box T23', 'gut', 'Reissverschluss ok', 100.00, 2021, 'Vereinsgutachten', 'Fachplan liegt bei', 'Sammlungspolice 2021'),
  ('FUN3-0024', 'Absperrband "Endlosschleife 2014"', 'Bandrolle mit besonders langen Enden, wirkt unendlich.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Ost', 2014, 'übungsbestand', 'Depot A', 'Regal 89', 'Box T24', 'sehr gut', 'Unbenutzt', 40.00, 2022, 'Vereinsgutachten', 'Ende-Ende-Fotos vorhanden', 'Sammlungspolice 2021'),
  ('FUN3-0025', 'Einsatzweste "Klett-Orchester"', 'Weste mit so viel Klett, dass sie beim Abziehen klingt.', 'ausruestung', @kat_ausruestung, 1400, 'ab 2006', 'Revier Mitte', 2011, 'Testserie', 'Depot A', 'Regal 90', 'Box T25', 'gut', 'Klett stark', 155.00, 2022, 'Vereinsgutachten', 'Klettklang dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0026', 'Streifenwagen "Hupe in Moll 1962"', 'Fahrzeug mit Hupe, die wie ein trauriger Akkord klingt.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Süd', 1962, 'Werkstattumbau', 'Fahrzeughalle', 'Stellplatz 30', NULL, 'mittel', 'Hupe eigen', 11500.00, 2018, 'KFZ-Gutachter', 'Mollakkord dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0027', 'Mannschaftswagen "Sitzkissenchor 1995"', 'Transporter mit bunten Sitzkissen, farblich sortiert.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Bereitschaftspolizei', 1995, 'Ausgemustert', 'Fahrzeughalle', 'Stellplatz 31', NULL, 'mittel', 'Polster abgenutzt', 5100.00, 2018, 'KFZ-Gutachter', 'Kissen vorhanden', 'Sammlungspolice 2021'),
  ('FUN3-0028', 'Streifenwagen "Sticker-Sturm 2007"', 'Fahrzeug mit vielen internen Aufklebern und Sprüchen.', 'fahrzeug', @kat_fahrzeuge, 1500, 'ab 2006', 'Revier Ost', 2007, 'Übergangsjahr', 'Fahrzeughalle', 'Stellplatz 32', NULL, 'gut', 'Aufkleber verblasst', 9200.00, 2021, 'KFZ-Gutachter', 'Spruchliste beigelegt', 'Sammlungspolice 2021'),
  ('FUN3-0029', 'Motorrad "Leise-Laune 1983"', 'Krad mit leiser Auspuffanlage, fast flüstert es.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Kradstreife', 1983, 'Umbau als Wette', 'Fahrzeughalle', 'Stellplatz 33', NULL, 'mittel', 'Auspuff original vorhanden', 6000.00, 2019, 'KFZ-Gutachter', 'Leise in jeder Lage', 'Sammlungspolice 2021'),
  ('FUN3-0030', 'Geländewagen "Spurenleser 1989"', 'Fahrzeug mit sichtbar eingedrückten Matschspuren.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Berg', 1989, 'übungsfahrzeug', 'Fahrzeughalle', 'Stellplatz 34', NULL, 'schlecht', 'Rost und Dellen', 4200.00, 2017, 'KFZ-Gutachter', 'Matschspuren dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0031', 'Fahrzeug "Sommerdienst 1977"', 'Streifenwagen mit gelber Sonnenblende aus Filz.', 'fahrzeug', @kat_fahrzeuge, 1500, '1945-2005', 'Revier Nord', 1977, 'Sommerdienstprojekt', 'Fahrzeughalle', 'Stellplatz 35', NULL, 'mittel', 'Blende erhalten', 6800.00, 2018, 'KFZ-Gutachter', 'Filzblende im Original', 'Sammlungspolice 2021'),
  ('FUN3-0032', 'Schreibtisch "Papierstau 1961"', 'Schreibtisch mit eingefrästen Linien für Papierstapel.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Mitte', 1961, 'Büroumbau', 'Depot B', 'Regal 90', 'Box T32', 'mittel', 'Kratzer sichtbar', 350.00, 2018, 'Vereinsgutachten', 'Linien als Legende', 'Sammlungspolice 2021'),
  ('FUN3-0033', 'Aktenschrank "Doppelboden 1979"', 'Aktenschrank mit zweitem Boden, als Geheimfach genutzt.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier West', 1979, 'Umbauprojekt', 'Depot B', 'Regal 90', 'Box T33', 'gut', 'Schloss ok', 245.00, 2019, 'Vereinsgutachten', 'Doppelboden dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0034', 'Bedienpult "Lichtleiter 1985"', 'Pult mit Lichterkette, die im Takt blinkt.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 1985, 'Technikwechsel', 'Depot B', 'Regal 91', 'Box T34', 'mittel', 'Keine Stromversorgung', 690.00, 2019, 'Vereinsgutachten', 'Blinkfolge notiert', 'Sammlungspolice 2021'),
  ('FUN3-0035', 'Schreibmaschine "Tipps-Turbine 1958"', 'Schreibmaschine mit besonders harten Tasten, macht fit.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Süd', 1958, 'Archivfund', 'Depot B', 'Regal 91', 'Box T35', 'gut', 'Mechanik intakt', 210.00, 2018, 'Vereinsgutachten', 'Tastenhub dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0036', 'Karteinsatzwand "Magnetgewitter 2001"', 'Magnetwand mit Dutzenden Magneten, wie ein Gewitter.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Leitstelle', 2001, 'Aussonderung', 'Depot B', 'Regal 92', 'Box T36', 'gut', 'Magnete komplett', 330.00, 2020, 'Vereinsgutachten', 'Magnete farblich sortiert', 'Sammlungspolice 2021'),
  ('FUN3-0037', 'Dienststempel "Schleifenrand 1932"', 'Stempel mit Zierlinie wie eine Schleife.', 'inventar', @kat_inventar, 1100, '1918-1938', 'Stadtpolizei Altstadt', 1932, 'Nachlass', 'Depot B', 'Regal 92', 'Box T37', 'gut', 'Holzgriff erhalten', 165.00, 2017, 'Vereinsgutachten', 'Schleifenrand absichtlich', 'Sammlungspolice 2021'),
  ('FUN3-0038', 'Bürostuhl "Federwippe 1987"', 'Stuhl mit besonders weicher Federung, wippt stark.', 'inventar', @kat_inventar, 1100, '1945-2005', 'Revier Nord', 1987, 'Büroumbau', 'Depot B', 'Regal 93', 'Box T38', 'mittel', 'Polster weich', 95.00, 2018, 'Vereinsgutachten', 'Wippbewegung dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0039', 'Dienstabzeichen "Knickstern 1953"', 'Abzeichen mit echter Knickfalte, als Fehler gesammelt.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Mitte', 1953, 'Ausgabe mit Fehler', 'Depot B', 'Regal 100', 'Box T39', 'gut', 'Emaille intakt', 175.00, 2018, 'Vereinsgutachten', 'Knickfalte dokumentiert', 'Sammlungspolice 2021'),
  ('FUN3-0040', 'Ehrenzeichen "Stuhlkreisrekord"', 'Ehrenzeichen für die kürzeste Sitzung aller Zeiten.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 1987, 'Interne Ehrung', 'Depot B', 'Regal 100', 'Box T40', 'sehr gut', 'Etui vorhanden', 215.00, 2019, 'Vereinsgutachten', 'Sitzungsprotokoll beigelegt', 'Sammlungspolice 2021'),
  ('FUN3-0041', 'Polizeistern "Konfetti 1905"', 'Stern mit kleinen Konfettipunkten in der Naht.', 'abzeichen', @kat_abzeichen, 1200, '1848-1918', 'Stadtpolizei Altstadt', 1905, 'Festliche Variante', 'Depot B', 'Regal 101', 'Box T41', 'mittel', 'Konfetti leicht verblasst', 295.00, 2017, 'Vereinsgutachten', 'Festtagsnotiz vorhanden', 'Sammlungspolice 2021'),
  ('FUN3-0042', 'Anstecknadel "Bitte warten 2004"', 'Nadel mit Text: "Bitte warten, Ordnung kommt gleich".', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Landespolizei', 2004, 'Jubiläumsfeier', 'Depot B', 'Regal 101', 'Box T42', 'sehr gut', 'Etui vorhanden', 75.00, 2021, 'Vereinsgutachten', 'Spruch beliebt', 'Sammlungspolice 2021'),
  ('FUN3-0043', 'Leistungsabzeichen "Kaffeedienst 1997"', 'Abzeichen für den schnellsten Kaffeedienst.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Revier Süd', 1997, 'Interne Ehrung', 'Depot B', 'Regal 102', 'Box T43', 'gut', 'Metall poliert', 135.00, 2018, 'Vereinsgutachten', 'Urkunde liegt bei', 'Sammlungspolice 2021'),
  ('FUN3-0044', 'Uniformknopf "Einzelstern"', 'Ein einzelner Knopf mit eigener Inventarkarte und Foto.', 'abzeichen', @kat_abzeichen, 1200, '1945-2005', 'Archivübernahme', 1967, 'Ersatzteilkiste', 'Depot B', 'Regal 102', 'Box T44', 'gut', 'Patina erhalten', 35.00, 2017, 'Vereinsgutachten', 'Foto beigelegt', 'Sammlungspolice 2021'),
  ('FUN3-0045', 'Dienstbuch "Keksnotizen 1975"', 'Dienstbuch mit Randnotizen über Kekse, Tee und Pausen.', 'sonstiges', @kat_sonstiges, 1800, '1945-2005', 'Revier West', 1975, 'Archivfund', 'Archiv', 'Schrank 30', 'Fach T45', 'mittel', 'Papier vergilbt', 285.00, 2017, 'Archivgutachten', 'Notizen sind harmlos', 'Sammlungspolice 2021'),
  ('FUN3-0046', 'Einsatzprotokoll "Verirrter Ballon II"', 'Protokoll zur Rettung eines riesigen Ballons mit Schleife.', 'sonstiges', @kat_sonstiges, 1700, 'ab 2006', 'Revier Ost', 2016, 'Spende aus Revierarchiv', 'Archiv', 'Schrank 30', 'Fach T46', 'gut', 'Papier stabil', 125.00, 2021, 'Archivgutachten', 'Skizze beigelegt', 'Sammlungspolice 2021'),
  ('FUN3-0047', 'Schulungsplakat "Funkdisziplin Deluxe"', 'Plakat mit Comic-Figuren und Sprechblasen, sehr bunt.', 'sonstiges', @kat_sonstiges, 1600, '1945-2005', 'Polizeischule', 1986, 'Ausbildungsarchiv', 'Archiv', 'Schrank 31', 'Fach T47', 'gut', 'Rand leicht gewellt', 145.00, 2019, 'Archivgutachten', 'Comicstil bewusst', 'Sammlungspolice 2021'),
  ('FUN3-0048', 'Notizblock "Pausenbarometer"', 'Block mit vorgedruckten Skalen für Pausenlänge.', 'sonstiges', @kat_sonstiges, 1000, 'ab 2006', 'Revier Mitte', 2009, 'Bürofund', 'Archiv', 'Schrank 31', 'Fach T48', 'gut', 'Blattanzahl voll', 55.00, 2021, 'Archivgutachten', 'Skalen humorvoll', 'Sammlungspolice 2021'),
  ('FUN3-0049', 'Dienstanweisung "Türpolitik 1982"', 'Anweisung mit handschriftlichen Korrekturen und Pfeilen.', 'sonstiges', @kat_sonstiges, 1000, '1945-2005', 'Revier Süd', 1982, 'Aushang gefunden', 'Archiv', 'Schrank 32', 'Fach T49', 'gut', 'Laminiert', 85.00, 2018, 'Archivgutachten', 'Pfeile in Rot', 'Sammlungspolice 2021'),
  ('FUN3-0050', 'Urkunde "Bester Aktenstapel 1938"', 'Urkunde für den ordentlichsten Aktenstapel, feierlich gestempelt.', 'sonstiges', @kat_sonstiges, 1800, '1918-1938', 'Archivübernahme', 1938, 'Originalsiegel vorhanden', 'Archiv', 'Schrank 32', 'Fach T50', 'mittel', 'Papier brüchig', 230.00, 2016, 'Archivgutachten', 'Siegel klar lesbar', 'Sammlungspolice 2021')
ON DUPLICATE KEY UPDATE
  titel = VALUES(titel),
  beschreibung = VALUES(beschreibung),
  objekt_typ = VALUES(objekt_typ),
  kategorie_id = VALUES(kategorie_id),
  aktenzahl = VALUES(aktenzahl),
  epoche = VALUES(epoche),
  herkunft = VALUES(herkunft),
  herkunft_jahr = VALUES(herkunft_jahr),
  herkunft_notiz = VALUES(herkunft_notiz),
  standort = VALUES(standort),
  raum = VALUES(raum),
  raum_detail = VALUES(raum_detail),
  zustand = VALUES(zustand),
  zustand_notiz = VALUES(zustand_notiz),
  wert = VALUES(wert),
  wert_jahr = VALUES(wert_jahr),
  wert_schaetzer = VALUES(wert_schaetzer),
  wert_notiz = VALUES(wert_notiz),
  wert_versicherung = VALUES(wert_versicherung);

INSERT INTO exponat_uniform (exponat_id, art, rang, mannschaft, modell, anmerkung)
SELECT id, 'Dienstuniform', 'Nachtschicht', 1, 'Wetterfahne 2013', 'Windrichtungen' FROM exponat WHERE inventarnummer = 'FUN3-0001'
UNION ALL SELECT id, 'Hemd', 'Archiv', 0, 'Blätterwald 1976', 'Gestickte Blätter' FROM exponat WHERE inventarnummer = 'FUN3-0002'
UNION ALL SELECT id, 'Mütze', 'Streifendienst', 1, 'Schiefwinkel 1964', 'Schiefwinkel fix' FROM exponat WHERE inventarnummer = 'FUN3-0003'
UNION ALL SELECT id, 'Paradeuniform', 'Offizier', 0, 'Knistern 1931', 'Stoff knistert' FROM exponat WHERE inventarnummer = 'FUN3-0004'
UNION ALL SELECT id, 'Einsatzjacke', 'Bereitschaft', 1, 'Wende-Drama 2002', 'Innenmuster kariert' FROM exponat WHERE inventarnummer = 'FUN3-0005'
UNION ALL SELECT id, 'Dienstmantel', 'Streifendienst', 1, 'Klingelkonzert 1957', 'Glöckchen am Kragen' FROM exponat WHERE inventarnummer = 'FUN3-0006'
UNION ALL SELECT id, 'Kradjacke', 'Kradstreife', 1, 'Luftloch 1971', 'Luftlöcher Herzform' FROM exponat WHERE inventarnummer = 'FUN3-0007'
UNION ALL SELECT id, 'Dienstjacke', 'Hundestaffel', 1, 'Orchester 1994', 'Pfoten und Noten' FROM exponat WHERE inventarnummer = 'FUN3-0008'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  rang = VALUES(rang),
  mannschaft = VALUES(mannschaft),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_bewaffnung (exponat_id, art, modell, anmerkung)
SELECT id, 'Pistole', 'Ping statt Peng', 'Feder-Ping' FROM exponat WHERE inventarnummer = 'FUN3-0009'
UNION ALL SELECT id, 'Revolver', 'Trommel-Samba 1960', 'Rhythmisches Klackern' FROM exponat WHERE inventarnummer = 'FUN3-0010'
UNION ALL SELECT id, 'Karabiner', 'Flüsterschild 1940', 'Schild am Gewehr' FROM exponat WHERE inventarnummer = 'FUN3-0011'
UNION ALL SELECT id, 'Signalpistole', 'Wolkenpöt 1972', 'Himmelsgedichte' FROM exponat WHERE inventarnummer = 'FUN3-0012'
UNION ALL SELECT id, 'Maschinenpistole', 'Spindheld 1992', 'Spindfund' FROM exponat WHERE inventarnummer = 'FUN3-0013'
UNION ALL SELECT id, 'Gewehr', 'Regenbogenkurs 1981', 'Farbcodiert' FROM exponat WHERE inventarnummer = 'FUN3-0014'
UNION ALL SELECT id, 'Sabel', 'Parade-Zirp 1891', 'Scheide zirpt' FROM exponat WHERE inventarnummer = 'FUN3-0015'
UNION ALL SELECT id, 'Sprühgerät', 'Lavendel 2010', 'Optische Lavendelhilfe' FROM exponat WHERE inventarnummer = 'FUN3-0016'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_ausruestung (
  exponat_id,
  tasche,
  beleuchtung,
  fesselung,
  kommunikation,
  schutzausruestung,
  sonstiges,
  anmerkung
)
SELECT id, 0, 0, 0, 1, 0, 0, 'Radio-Piraten-Rauschen' FROM exponat WHERE inventarnummer = 'FUN3-0017'
UNION ALL SELECT id, 0, 0, 1, 0, 0, 0, 'Dreiklick-Ratsche' FROM exponat WHERE inventarnummer = 'FUN3-0018'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Spiegelplaketten' FROM exponat WHERE inventarnummer = 'FUN3-0019'
UNION ALL SELECT id, 0, 0, 0, 0, 1, 0, 'Echowand-Klang' FROM exponat WHERE inventarnummer = 'FUN3-0020'
UNION ALL SELECT id, 0, 1, 0, 0, 0, 0, 'Flacker-Finale' FROM exponat WHERE inventarnummer = 'FUN3-0021'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Werkzeugwald' FROM exponat WHERE inventarnummer = 'FUN3-0022'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 0, 'Fachplan liegt bei' FROM exponat WHERE inventarnummer = 'FUN3-0023'
UNION ALL SELECT id, 0, 0, 0, 0, 0, 1, 'Endlosschleife' FROM exponat WHERE inventarnummer = 'FUN3-0024'
UNION ALL SELECT id, 1, 0, 0, 0, 0, 1, 'Klett-Orchester' FROM exponat WHERE inventarnummer = 'FUN3-0025'
ON DUPLICATE KEY UPDATE
  tasche = VALUES(tasche),
  beleuchtung = VALUES(beleuchtung),
  fesselung = VALUES(fesselung),
  kommunikation = VALUES(kommunikation),
  schutzausruestung = VALUES(schutzausruestung),
  sonstiges = VALUES(sonstiges),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_fahrzeug (exponat_id, modell, anmerkung)
SELECT id, 'Streifenwagen 1962', 'Hupe in Moll' FROM exponat WHERE inventarnummer = 'FUN3-0026'
UNION ALL SELECT id, 'Transporter 1995', 'Sitzkissenchor' FROM exponat WHERE inventarnummer = 'FUN3-0027'
UNION ALL SELECT id, 'Streifenwagen 2007', 'Sticker-Sturm' FROM exponat WHERE inventarnummer = 'FUN3-0028'
UNION ALL SELECT id, 'Krad 1983', 'Leise-Laune' FROM exponat WHERE inventarnummer = 'FUN3-0029'
UNION ALL SELECT id, 'Geländewagen 1989', 'Matschspuren' FROM exponat WHERE inventarnummer = 'FUN3-0030'
UNION ALL SELECT id, 'Streifenwagen 1977', 'Sonnenblende aus Filz' FROM exponat WHERE inventarnummer = 'FUN3-0031'
ON DUPLICATE KEY UPDATE
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_inventar (exponat_id, art, modell, anmerkung)
SELECT id, 'Schreibtisch', '1961', 'Linien für Stapel' FROM exponat WHERE inventarnummer = 'FUN3-0032'
UNION ALL SELECT id, 'Aktenschrank', '1979', 'Doppelboden' FROM exponat WHERE inventarnummer = 'FUN3-0033'
UNION ALL SELECT id, 'Bedienpult', '1985', 'Lichterkette' FROM exponat WHERE inventarnummer = 'FUN3-0034'
UNION ALL SELECT id, 'Schreibmaschine', '1958', 'Tasten hart' FROM exponat WHERE inventarnummer = 'FUN3-0035'
UNION ALL SELECT id, 'Karteinsatzwand', '2001', 'Magnetgewitter' FROM exponat WHERE inventarnummer = 'FUN3-0036'
UNION ALL SELECT id, 'Dienststempel', '1932', 'Schleifenrand' FROM exponat WHERE inventarnummer = 'FUN3-0037'
UNION ALL SELECT id, 'Bürostuhl', '1987', 'Federwippe' FROM exponat WHERE inventarnummer = 'FUN3-0038'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  modell = VALUES(modell),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_abzeichen (exponat_id, art, material, etui, urkunde, anmerkung)
SELECT id, 'Dienstabzeichen', 'Emaille', 1, 0, 'Knickstern' FROM exponat WHERE inventarnummer = 'FUN3-0039'
UNION ALL SELECT id, 'Ehrenzeichen', 'Silber', 1, 1, 'Stuhlkreisrekord' FROM exponat WHERE inventarnummer = 'FUN3-0040'
UNION ALL SELECT id, 'Polizeistern', 'Textil', 0, 0, 'Konfetti in Naht' FROM exponat WHERE inventarnummer = 'FUN3-0041'
UNION ALL SELECT id, 'Anstecknadel', 'Emaille', 1, 0, 'Bitte warten' FROM exponat WHERE inventarnummer = 'FUN3-0042'
UNION ALL SELECT id, 'Leistungsabzeichen', 'Metall', 0, 1, 'Kaffeedienst' FROM exponat WHERE inventarnummer = 'FUN3-0043'
UNION ALL SELECT id, 'Uniformknopf', 'Metall', 0, 0, 'Einzelstern' FROM exponat WHERE inventarnummer = 'FUN3-0044'
ON DUPLICATE KEY UPDATE
  art = VALUES(art),
  material = VALUES(material),
  etui = VALUES(etui),
  urkunde = VALUES(urkunde),
  anmerkung = VALUES(anmerkung);

INSERT INTO exponat_sonstiges (exponat_id, beschreibung)
SELECT id, 'Dienstbuch mit Randnotizen über Kekse, Tee und Pausen.' FROM exponat WHERE inventarnummer = 'FUN3-0045'
UNION ALL SELECT id, 'Einsatzprotokoll zur Rettung eines riesigen Ballons.' FROM exponat WHERE inventarnummer = 'FUN3-0046'
UNION ALL SELECT id, 'Schulungsplakat mit Comic-Figuren, sehr bunt.' FROM exponat WHERE inventarnummer = 'FUN3-0047'
UNION ALL SELECT id, 'Notizblock mit Skalen für Pausenlänge.' FROM exponat WHERE inventarnummer = 'FUN3-0048'
UNION ALL SELECT id, 'Dienstanweisung mit Pfeilen und Korrekturen.' FROM exponat WHERE inventarnummer = 'FUN3-0049'
UNION ALL SELECT id, 'Urkunde für den ordentlichsten Aktenstapel.' FROM exponat WHERE inventarnummer = 'FUN3-0050'
ON DUPLICATE KEY UPDATE
  beschreibung = VALUES(beschreibung);

COMMIT;
