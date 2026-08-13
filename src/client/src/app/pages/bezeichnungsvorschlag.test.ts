import { describe, expect, it } from 'vitest';

import { buildBezeichnungsvorschlag, type BezeichnungsQuellen } from './bezeichnungsvorschlag';
import { DETAIL_TYPE_CODES } from './v2DetailForm';

describe('buildBezeichnungsvorschlag', () => {
  it('bildet je Detailtyp einen sprechenden Namen', () => {
    const faelle: [string, BezeichnungsQuellen, string][] = [
      ['dt_abzeichen', { abzeichenart: 'Funktionsabzeichen', material: 'Metall' }, 'Funktionsabzeichen, Metall'],
      ['dt_uniform', { uniformart: 'Dienstjacke', dienstgrade: ['Inspektor'], epochen: ['1945–2005'] }, 'Dienstjacke, Inspektor, 1945–2005'],
      ['dt_kopfbedeckung', { uniformart: 'Tellerkappe', dienstgrade: ['Inspektor', 'Revierinspektor'] }, 'Tellerkappe, Inspektor/Revierinspektor'],
      ['dt_uniformzubehoer', { uniformart: 'Schuhe', epochen: ['1938–1945'] }, 'Schuhe, 1938–1945'],
      ['dt_dienstgradabzeichen', { dienstgrade: ['Inspektor'], traeger: 'Schulterklappe' }, 'Inspektor, Schulterklappe'],
      ['dt_ausruestung', { ausruestungsarten: ['Fesselung'], taschenart: 'Gürteltasche' }, 'Fesselung, Gürteltasche'],
      ['dt_bewaffnung', { waffenart: 'Pistole', modell: 'Glock 17' }, 'Pistole, Glock 17'],
      ['dt_inventar', { inventarart: 'Schreibmaschine', modell: 'Olympia' }, 'Schreibmaschine, Olympia'],
      ['dt_fahrzeug', { modell: 'VW Käfer 1300' }, 'VW Käfer 1300'],
      ['dt_buch', { werktitel: 'Handbuch der Gendarmerie', autor: 'Muster, Anton', erscheinungsjahr: '1954' }, 'Handbuch der Gendarmerie — Muster, Anton (1954)'],
      ['dt_chronik', { dienststelle: 'PI Nenzing', band: '3' }, 'PI Nenzing, Band 3'],
      ['dt_akte', { aktenTitel: 'Historische Dokumente', aktennummer: '12/1997' }, 'Historische Dokumente, 12/1997'],
      ['dt_foto', { darstellungen: ['Ausbildung'], epochen: ['Monarchie'], istFarbe: 'false' }, 'Ausbildung, Monarchie, SW'],
      ['dt_karte', { modell: 'Lageplan Bregenz', epochen: ['1918–1938'], istFarbe: 'true' }, 'Lageplan Bregenz, 1918–1938, Farbe'],
      ['dt_zeitung', { sachzuordnung: 'Kriminaldienst', ausgabeNrMonat: '3', erscheinungsjahr: '1954' }, 'Kriminaldienst, Ausgabe 3, 1954'],
      ['dt_datentraeger', { datentraegerart: 'Diskette', modell: '3,5 Zoll' }, 'Diskette, 3,5 Zoll'],
      ['dt_papier_sonstiges', { anmerkung: 'Handgeschriebener Zettel aus dem Nachlass. Fundort unklar.' }, 'Handgeschriebener Zettel aus dem Nachlass'],
      ['dt_sonstiges', { modell: 'Kuriosum' }, 'Kuriosum'],
    ];

    faelle.forEach(([code, quellen, erwartet]) => {
      expect(buildBezeichnungsvorschlag(code, quellen), code).toBe(erwartet);
    });
  });

  it('deckt alle 18 Detailtyp-Codes ab', () => {
    // Waechter: ein neuer Detailtyp ohne eigene Vorlage faellt in den
    // default-Zweig und liefert dem Erfasser stumm nichts. Mit vollstaendig
    // belegten Quellen muss jeder Code etwas ergeben.
    const alles: BezeichnungsQuellen = {
      abzeichenart: 'Art', material: 'Material', uniformart: 'Uniformart',
      dienstgrade: ['Dienstgrad'], traeger: 'Traeger', ausruestungsarten: ['Ausruestungsart'],
      taschenart: 'Taschenart', waffenart: 'Waffenart', inventarart: 'Inventarart',
      werktitel: 'Werktitel', autor: 'Autor', erscheinungsjahr: '1954', ausgabeNrMonat: '3',
      sachzuordnung: 'Sachzuordnung', dienststelle: 'Dienststelle', band: '1',
      aktenTitel: 'Aktentitel', aktennummer: '12/1997', darstellungen: ['Darstellung'],
      datentraegerart: 'Datentraegerart', istFarbe: 'true', epochen: ['Epoche'],
      modell: 'Modell', anmerkung: 'Anmerkung',
    };
    const ohneVorlage = DETAIL_TYPE_CODES.filter((code) => buildBezeichnungsvorschlag(code, alles) === '');
    expect(ohneVorlage).toEqual([]);
    expect(DETAIL_TYPE_CODES).toHaveLength(18);
    // Ein unbekannter Code darf nicht raten, sondern schweigen.
    expect(buildBezeichnungsvorschlag('dt_gibtsnicht', alles)).toBe('');
  });

  it('lässt leere Bausteine weg statt Kommas zu hinterlassen', () => {
    expect(buildBezeichnungsvorschlag('dt_bewaffnung', { waffenart: 'Pistole' })).toBe('Pistole');
    expect(buildBezeichnungsvorschlag('dt_bewaffnung', { modell: ' Glock 17 ' })).toBe('Glock 17');
    expect(buildBezeichnungsvorschlag('dt_uniform', { uniformart: 'Dienstjacke', dienstgrade: [] })).toBe('Dienstjacke');
  });

  it('liefert nichts, wenn die Quellen nichts hergeben', () => {
    expect(buildBezeichnungsvorschlag('dt_abzeichen', {})).toBe('');
    expect(buildBezeichnungsvorschlag('dt_buch', {})).toBe('');
    expect(buildBezeichnungsvorschlag('dt_sonstiges', {})).toBe('');
  });

  it('nennt beim Buch auch Teilangaben sinnvoll', () => {
    expect(buildBezeichnungsvorschlag('dt_buch', { werktitel: 'Chronik' })).toBe('Chronik');
    expect(buildBezeichnungsvorschlag('dt_buch', { autor: 'Muster', erscheinungsjahr: '1954' })).toBe('Muster (1954)');
    expect(buildBezeichnungsvorschlag('dt_buch', { erscheinungsjahr: '1954' })).toBe('');
  });

  it('bleibt innerhalb der Spaltenbreite von 255 Zeichen', () => {
    const lang = 'W'.repeat(400);
    expect(buildBezeichnungsvorschlag('dt_buch', { werktitel: lang }).length).toBe(255);
  });

  it('nimmt bei tabellenlosen Typen nur den Anfang der Anmerkung', () => {
    const lang = 'Ein sehr ausfuehrlicher Vermerk ohne jeden Satzpunkt der immer weiter geht und nicht endet';
    const vorschlag = buildBezeichnungsvorschlag('dt_sonstiges', { anmerkung: lang });
    expect(vorschlag.length).toBeLessThanOrEqual(60);
    expect(lang.startsWith(vorschlag)).toBe(true);
  });
});
