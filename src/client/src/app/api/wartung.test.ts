import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { ladeSicherung, ladeWartungsbericht } from './wartung';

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
