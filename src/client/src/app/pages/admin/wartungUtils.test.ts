import { describe, expect, it } from 'vitest';

import type { WartungsBericht } from '../../api/wartung';
import { ApiError } from '../../../lib/api';
import { befundText, bewerteWartung, formatiereBytes, wartungsFehlerText } from './wartungUtils';

function bericht(overrides: Partial<WartungsBericht> = {}): WartungsBericht {
  return {
    geprueft_am: '2026-08-14T10:00:00+02:00',
    konsistenz: { befunde: 0, items: [], abgeschnitten: false },
    unvollstaendig: { datensaetze: 0, abgeschnitten: false },
    beilagen: { befunde: 0, nach_typ: {}, items: [] },
    ...overrides,
  };
}

describe('formatiereBytes', () => {
  it('bleibt bei kleinen Dateien bei Bytes', () => {
    expect(formatiereBytes(512)).toBe('512 B');
  });

  it('rechnet in KB und MB um', () => {
    expect(formatiereBytes(114708)).toBe('112.0 KiB');
    expect(formatiereBytes(5 * 1024 * 1024)).toBe('5.0 MiB');
  });

  it('weist grosse Speicherwerte in GiB aus', () => {
    expect(formatiereBytes(8 * 1024 * 1024 * 1024)).toBe('8.00 GiB');
  });
});

describe('wartungsFehlerText', () => {
  it('uebersetzt einen parallelen Lauf und einen Speicherausfall', () => {
    expect(wartungsFehlerText(new ApiError('maintenance_in_progress', 409, null))).toContain('bereits aktiv');
    expect(wartungsFehlerText(new ApiError('storage_unavailable', 503, null))).toContain('nicht erreichbar');
  });
});

describe('bewerteWartung', () => {
  it('meldet einen sauberen Stand', () => {
    const ampel = bewerteWartung(bericht());
    expect(ampel.severity).toBe('success');
    expect(ampel.text).toContain('Keine Befunde');
  });

  it('zaehlt Widersprueche und Beilagenbefunde zusammen', () => {
    const ampel = bewerteWartung(
      bericht({
        konsistenz: { befunde: 2, items: [], abgeschnitten: false },
        beilagen: { befunde: 1, nach_typ: { fehlende_datei: 1 }, items: [] },
      }),
    );
    expect(ampel.severity).toBe('warning');
    expect(ampel.text).toBe('2 Widersprueche in den Daten, 1 Befund bei den Beilagen');
  });

  it('nennt einen einzelnen Widerspruch in der Einzahl', () => {
    const ampel = bewerteWartung(
      bericht({ konsistenz: { befunde: 1, items: [], abgeschnitten: false } }),
    );
    expect(ampel.text).toBe('1 Widerspruch in den Daten');
  });

  // Der wichtigste Fall: Wenn der Speicher nicht antwortet, sind die Beilagen
  // ungeprueft. Das darf nicht als "keine Befunde" erscheinen - sonst haelt
  // man einen blinden Fleck fuer ein gutes Ergebnis.
  it('meldet einen nicht erreichbaren Speicher als Fehler statt als Erfolg', () => {
    const ampel = bewerteWartung(bericht({ beilagen: { fehler: 'webdav_config_missing' } }));
    expect(ampel.severity).toBe('error');
    expect(ampel.text).toContain('nicht pruefbar');
    expect(ampel.text).toContain('webdav_config_missing');
  });

  // v_exponat_unvollstaendig filtert auf erfassungs_status = 'abgeschlossen'.
  // Was hier gezaehlt wird, ist also fertig gemeldet und trotzdem lueckenhaft
  // - kein offener Entwurf.
  it('wertet abgeschlossene Datensaetze mit Luecken als Befund', () => {
    const ampel = bewerteWartung(
      bericht({ unvollstaendig: { datensaetze: 7, abgeschnitten: false } }),
    );
    expect(ampel.severity).toBe('warning');
    expect(ampel.text).toBe('7 abgeschlossene Datensaetze mit Luecken');
  });

  it('nennt einen einzelnen lueckenhaften Datensatz in der Einzahl', () => {
    const ampel = bewerteWartung(
      bericht({ unvollstaendig: { datensaetze: 1, abgeschnitten: false } }),
    );
    expect(ampel.text).toBe('1 abgeschlossener Datensatz mit Luecken');
  });
});

describe('befundText', () => {
  // Die Schluessel kommen aus BeilagenPruefer::pruefen(). Stimmen sie nicht,
  // sieht der Benutzer technische Bezeichner.
  it.each([
    ['datei_fehlt', 'Eintrag ohne Datei'],
    ['verwaiste_datei', 'Datei ohne Eintrag'],
    ['pruefsummenabweichung', 'Datei stimmt nicht mit dem Eintrag ueberein'],
    ['groessenabweichung', 'Dateigroesse stimmt nicht mit dem Eintrag ueberein'],
    ['aufbewahrung_abgelaufen', 'Aufbewahrungsfrist abgelaufen'],
    ['quarantaene_abgelaufen', 'Quarantaene-Aufbewahrung abgelaufen'],
    ['alte_tempdatei', 'Uebriggebliebene Zwischendatei'],
  ])('uebersetzt %s', (typ, erwartet) => {
    expect(befundText(typ)).toBe(erwartet);
  });

  it('gibt unbekannte Typen unveraendert zurueck', () => {
    expect(befundText('etwas_neues')).toBe('etwas_neues');
  });
});
