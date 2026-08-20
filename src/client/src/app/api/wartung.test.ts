import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { fuehreWartungAus, ladeBetriebsprotokoll, ladeSicherung, ladeSpeicherHealth, ladeSpeicherstatus, ladeWartungsbericht } from './wartung';

const echterFetch = global.fetch;

function antwort(body: BodyInit, init: ResponseInit & { headers?: Record<string, string> } = {}): Response {
  return new Response(body, init);
}

describe('ladeSicherung', () => {
  beforeEach(() => {
    // jsdom kennt keine Object-URLs.
    global.URL.createObjectURL = vi.fn(() => 'blob:test');
    global.URL.revokeObjectURL = vi.fn();
  });

  afterEach(() => {
    global.fetch = echterFetch;
    vi.restoreAllMocks();
  });

  it('speichert die Datei unter dem Namen aus dem Header', async () => {
    global.fetch = vi.fn(async () =>
      antwort('-- SQL', {
        headers: { 'Content-Disposition': 'attachment; filename="museum_export_20260814.sql"' },
      }),
    ) as unknown as typeof fetch;
    const klick = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    const ergebnis = await ladeSicherung('/admin/db-export', 'rueckfall.sql');

    expect(ergebnis.name).toBe('museum_export_20260814.sql');
    expect(ergebnis.bytes).toBeGreaterThan(0);
    expect(klick).toHaveBeenCalled();
  });

  it('faellt auf den vorgegebenen Namen zurueck, wenn der Header fehlt', async () => {
    global.fetch = vi.fn(async () => antwort('-- SQL')) as unknown as typeof fetch;
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    const ergebnis = await ladeSicherung('/admin/db-export', 'rueckfall.sql');

    expect(ergebnis.name).toBe('rueckfall.sql');
  });

  // Der Kern der Aenderung: Frueher meldete die Oberflaeche "Download
  // gestartet", waehrend im neuen Fenster eine Fehlerseite stand. Ein Fehler
  // muss den Vorgang abbrechen und lesbar sein.
  it('meldet eine unvollstaendige Sicherung als Fehler statt als Erfolg', async () => {
    global.fetch = vi.fn(async () =>
      antwort(JSON.stringify({ error: 'backup_incomplete', fehlend: ['v_exponat_konsistenz (View)'] }), {
        status: 500,
      }),
    ) as unknown as typeof fetch;
    const klick = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await expect(ladeSicherung('/admin/db-export', 'rueckfall.sql')).rejects.toThrow(
      /unvollstaendig.*v_exponat_konsistenz/s,
    );
    expect(klick).not.toHaveBeenCalled();
  });

  it('verwirft eine leere Antwort', async () => {
    global.fetch = vi.fn(async () => antwort('')) as unknown as typeof fetch;
    const klick = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await expect(ladeSicherung('/admin/db-export', 'rueckfall.sql')).rejects.toThrow(/leer/);
    expect(klick).not.toHaveBeenCalled();
  });
});

describe('ladeWartungsbericht', () => {
  afterEach(() => {
    global.fetch = echterFetch;
  });

  it('liefert den Bericht', async () => {
    global.fetch = vi.fn(async () =>
      antwort(
        JSON.stringify({
          geprueft_am: '2026-08-14T10:00:00+02:00',
          konsistenz: { befunde: 0, items: [], abgeschnitten: false },
          unvollstaendig: { datensaetze: 3, abgeschnitten: false },
          beilagen: { befunde: 0, nach_typ: {}, items: [] },
        }),
      ),
    ) as unknown as typeof fetch;

    const bericht = await ladeWartungsbericht();

    expect(bericht.unvollstaendig.datensaetze).toBe(3);
  });

  it('wirft bei fehlender Berechtigung', async () => {
    global.fetch = vi.fn(async () =>
      antwort(JSON.stringify({ error: 'forbidden' }), { status: 403 }),
    ) as unknown as typeof fetch;

    await expect(ladeWartungsbericht()).rejects.toThrow('forbidden');
  });
});

describe('ladeBetriebsprotokoll', () => {
  afterEach(() => { global.fetch = echterFetch; });

  it('validiert Status und bereinigte Ereignisse', async () => {
    global.fetch = vi.fn(async () => antwort(JSON.stringify({
      logging: { enabled: true, readable: true, writable: true, size_bytes: 42, last_event_at: null, retention_days: 30, last_write_failed: false },
      events: [{ ts: '2026-08-21T10:00:00Z', level: 'error', event: 'internal_server_error', request_id: 'req-1', status: 500 }],
    }), { headers: { 'Content-Type': 'application/json' } })) as unknown as typeof fetch;

    await expect(ladeBetriebsprotokoll()).resolves.toMatchObject({ events: [{ request_id: 'req-1' }] });
  });

  it('weist mehr als 100 Ereignisse als schemawidrig ab', async () => {
    const event = { ts: '2026-08-21T10:00:00Z', level: 'info', event: 'auth_login', request_id: 'req' };
    global.fetch = vi.fn(async () => antwort(JSON.stringify({
      logging: { enabled: true, readable: true, writable: true, size_bytes: 42, last_event_at: null, retention_days: 30, last_write_failed: false },
      events: Array.from({ length: 101 }, () => event),
    }), { headers: { 'Content-Type': 'application/json' } })) as unknown as typeof fetch;

    await expect(ladeBetriebsprotokoll()).rejects.toThrow();
  });
});

describe('Speicherstatus', () => {
  afterEach(() => {
    global.fetch = echterFetch;
  });

  it('validiert die Belegungsdaten', async () => {
    global.fetch = vi.fn(async () => antwort(JSON.stringify({
      mode: 'remote', used_bytes: 8, available_bytes: 2, capacity_bytes: 10,
      usage_ratio: 0.8, warning: true, source: 'webdav_quota', estimated: false,
    }), { headers: { 'Content-Type': 'application/json' } })) as unknown as typeof fetch;

    await expect(ladeSpeicherstatus()).resolves.toMatchObject({ source: 'webdav_quota', warning: true });
  });

  it('zeigt den Diagnosebefund auch bei HTTP 503 an', async () => {
    global.fetch = vi.fn(async () => antwort(JSON.stringify({
      ok: false, mode: 'remote', status: 401, error: '', duration_ms: 81,
    }), { status: 503 })) as unknown as typeof fetch;

    await expect(ladeSpeicherHealth()).resolves.toMatchObject({ mode: 'remote', status: 401, ok: false });
  });
});

describe('fuehreWartungAus', () => {
  afterEach(() => {
    global.fetch = echterFetch;
    vi.restoreAllMocks();
  });

  /** Beantwortet die CSRF-Abfrage und danach den eigentlichen Aufruf. */
  function mockeLauf(körper: unknown, status = 200) {
    return vi.fn(async (eingabe: RequestInfo | URL) => {
      const url = String(eingabe);
      if (url.includes('csrf-token')) {
        return antwort(JSON.stringify({ csrf_token: 'x'.repeat(64) }), {
          headers: { 'Content-Type': 'application/json' },
        });
      }
      return antwort(JSON.stringify(körper), {
        status,
        headers: { 'Content-Type': 'application/json' },
      });
    }) as unknown as typeof fetch;
  }

  it('sendet einen POST und liefert die Zusammenfassung', async () => {
    global.fetch = mockeLauf({
      ausgefuehrt_am: '2026-08-14T10:00:00+02:00',
      befunde: 2,
      nach_typ: { aufbewahrung_abgelaufen: 1, alte_tempdatei: 1 },
      items: [
        { typ: 'aufbewahrung_abgelaufen', path: 'beilagen/000/000001/a.jpg', beilage_id: 7, aktion: 'geloescht' },
        { typ: 'alte_tempdatei', path: 'beilagen/000/000001/b.jpg.tmp', aktion: 'geloescht' },
      ],
      abgebrochen: false,
      pruefung: {
        metadaten_geprueft: 4,
        pruefsummen_geprueft: 1,
        vollpruefung: false,
        quarantaene: {
          dateien: 2, bytes: 30, abgelaufen: 1, abgelaufene_bytes: 12,
          aufbewahrung_tage: 90, loesch_token: 'next-token', vollstaendig: true,
          inventar_erstellt_am: '2026-08-14T10:00:00+02:00',
        },
      },
    });

    const lauf = await fuehreWartungAus('quarantine-token');

    expect(lauf.befunde).toBe(2);
    expect(lauf.abgebrochen).toBe(false);
    expect(lauf.pruefung?.quarantaene).toMatchObject({ vollstaendig: true, loesch_token: 'next-token' });
    const aufrufe = (global.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls;
    const lauffAufruf = aufrufe.find(([url]) => String(url).includes('wartung-ausfuehren'));
    expect(lauffAufruf?.[1]).toMatchObject({ method: 'POST', body: JSON.stringify({ quarantaene_token: 'quarantine-token' }) });
  });

  // Der Lauf beendet sich bei knapper Serverlaufzeit selbst. Wird das
  // verschluckt, haelt der Benutzer eine halbe Bereinigung fuer eine ganze.
  it('reicht einen abgebrochenen Lauf durch', async () => {
    global.fetch = mockeLauf({
      ausgefuehrt_am: '2026-08-14T10:00:00+02:00',
      befunde: 40,
      nach_typ: { alte_tempdatei: 40 },
      items: [],
      abgebrochen: true,
    });

    const lauf = await fuehreWartungAus();

    expect(lauf.abgebrochen).toBe(true);
  });

  // Der haeufigste Fall ueberhaupt: nichts zu tun. Die Antwort muss dabei ein
  // leeres Objekt liefern, kein leeres Array - sonst scheitert die Pruefung
  // ausgerechnet dann, wenn alles in Ordnung ist.
  it('nimmt einen Lauf ohne Befunde an', async () => {
    global.fetch = mockeLauf({
      ausgefuehrt_am: '2026-08-14T10:00:00+02:00',
      befunde: 0,
      nach_typ: {},
      items: [],
      abgebrochen: false,
    });

    const lauf = await fuehreWartungAus();

    expect(lauf.befunde).toBe(0);
    expect(lauf.nach_typ).toEqual({});
  });

  it('meldet einen nicht erreichbaren Speicher als Fehler', async () => {
    global.fetch = mockeLauf({ error: 'storage_unavailable' }, 503);

    await expect(fuehreWartungAus()).rejects.toThrow('storage_unavailable');
  });
});
