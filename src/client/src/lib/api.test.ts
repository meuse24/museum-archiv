import { afterEach, describe, expect, it, vi } from 'vitest';

import { apiFetch } from './api';

/**
 * Ein Browser liefert eine noch "frische" Antwort aus seinem eigenen Cache
 * aus, ohne den Server zu fragen. Als der Katalogendpunkt einmal
 * `max-age=86400` gesendet hat, blieb ein umbenannter Katalogwert dadurch bis
 * zu 24 Stunden unsichtbar — und weder Strg+F5 noch ein Browser-Neustart
 * halfen, weil beide diesen Cache für fetch() nicht umgehen.
 *
 * `cache: 'no-cache'` erzwingt die Rückfrage. Dank ETag bleibt sie billig:
 * unverändert antwortet der Server mit 304.
 */
describe('apiFetch', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  function stubFetch() {
    const spy = vi.fn().mockResolvedValue(
      new Response('[]', { status: 200, headers: { 'Content-Type': 'application/json' } }),
    );
    vi.stubGlobal('fetch', spy);
    return spy;
  }

  it('erzwingt bei jedem Lesezugriff eine Rückfrage beim Server', async () => {
    const spy = stubFetch();
    await apiFetch('/kataloge/zuordnungen');
    expect(spy).toHaveBeenCalledTimes(1);
    expect(spy.mock.calls[0][1]).toMatchObject({ cache: 'no-cache', credentials: 'include' });
  });

  it('behandelt eine 304-Antwort wie einen Treffer', async () => {
    // Der Browser reicht bei 304 den zwischengespeicherten Rumpf mit Status
    // 200 durch - die Anwendung darf davon nichts merken.
    const spy = vi.fn().mockResolvedValue(
      new Response('[{"id":1}]', { status: 200, headers: { 'Content-Type': 'application/json' } }),
    );
    vi.stubGlobal('fetch', spy);
    await expect(apiFetch('/kataloge/zuordnungen')).resolves.toEqual([{ id: 1 }]);
  });
});
