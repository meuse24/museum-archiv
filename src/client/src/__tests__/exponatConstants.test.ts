import { describe, expect, it } from 'vitest';

import { EPOCHEN, OBJ_TYP_OPTIONS, isDetailFieldBool } from '../app/constants/exponat';

describe('exponat constants', () => {
  it('exposes expected options', () => {
    expect(EPOCHEN.length).toBeGreaterThan(0);
    expect(OBJ_TYP_OPTIONS).toContain('uniform');
  });

  it('detects boolean detail fields', () => {
    expect(isDetailFieldBool('mannschaft')).toBe(true);
    expect(isDetailFieldBool('modell')).toBe(false);
  });
});
