import { describe, expect, it } from 'vitest';

import { parseFieldErrors } from '../app/pages/referenceData/referenceDataUtils';

describe('referenceDataUtils', () => {
  it('maps payload field errors', () => {
    const payload = { fields: { name: 'required', note: 'custom' } };

    expect(parseFieldErrors(payload)).toEqual({ name: 'Pflichtfeld', note: 'custom' });
  });

  it('returns null for invalid payloads', () => {
    expect(parseFieldErrors(null)).toBeNull();
    expect(parseFieldErrors({})).toBeNull();
    expect(parseFieldErrors({ fields: undefined })).toEqual({});
  });
});
