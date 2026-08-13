import { QueryClient } from '@tanstack/react-query';
import { describe, expect, it } from 'vitest';

import { CATALOG_QUERY_PREFIXES, CATALOG_STALE_TIME, invalidateCatalogQueries } from './catalogs';

describe('Katalog-Caches', () => {
  it('verwirft nach einer Katalogänderung jeden Katalog-Cache, nicht nur den der Verwaltung', async () => {
    const queryClient = new QueryClient();
    // Je Präfix einen Eintrag setzen, wie ihn die jeweilige Seite anlegt.
    const keys = [
      ['catalog-admin', 'standorte'],
      ['wizard-catalog', 'zuordnungen'],
      ['wizard-detail-catalog', 'uniformarten', 3],
      ['v2-list-catalog', 'epochen'],
      ['v2-catalog', 'schaetzer'],
    ];
    keys.forEach((key) => queryClient.setQueryData(key, [{ id: 1, bezeichnung: 'alt' }]));
    // Ein fremder Cache darf unangetastet bleiben.
    queryClient.setQueryData(['exponate', ''], { items: [] });

    await invalidateCatalogQueries(queryClient);

    keys.forEach((key) => {
      const state = queryClient.getQueryState(key);
      expect(state?.isInvalidated, `${key[0]} wurde nicht invalidiert`).toBe(true);
    });
    expect(queryClient.getQueryState(['exponate', ''])?.isInvalidated).toBe(false);
  });

  it('hält die Präfixliste und die Haltbarkeit an einer Stelle', () => {
    // Wächter gegen ein neues Katalog-Präfix, das jemand nur lokal einführt:
    // steht es nicht hier, wird es nach einer Umbenennung nicht neu geladen.
    expect(CATALOG_QUERY_PREFIXES).toEqual([
      'catalog-admin',
      'wizard-catalog',
      'wizard-detail-catalog',
      'v2-list-catalog',
      'v2-catalog',
    ]);
    expect(CATALOG_STALE_TIME).toBeGreaterThan(0);
    expect(CATALOG_STALE_TIME).toBeLessThanOrEqual(10 * 60 * 1000);
  });
});
