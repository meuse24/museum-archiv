import { describe, expect, it } from 'vitest';

import type { CatalogItem } from '../api/catalogs';
import { CATALOG_RESOURCES, mergeTargets } from './catalogAdminUtils';

const item = (id: number, active = true, parent_id: number | null = null): CatalogItem => ({
  id,
  code: `C${id}`,
  bezeichnung: `Eintrag ${id}`,
  sortierung: id,
  active,
  parent_id,
});

describe('catalogAdminUtils', () => {
  it('enthält alle 24 schreibbaren Ressourcen', () => {
    expect(CATALOG_RESOURCES).toHaveLength(24);
  });

  it('bietet nur aktive Ziele derselben Hierarchieebene an', () => {
    expect(mergeTargets([item(1, true, 10), item(2, true, 10), item(3, false, 10), item(4, true, 11)], item(1, true, 10)))
      .toEqual([item(2, true, 10)]);
  });
});
