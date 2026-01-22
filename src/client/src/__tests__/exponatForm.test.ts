import type { UseFormSetError } from 'react-hook-form';
import { describe, expect, it, vi } from 'vitest';

import {
  EMPTY_DETAIL,
  applyExponatFieldErrors,
  buildExponatPayload,
  createEmptyFormValues,
  mapValidationMessage,
  type FormValues,
} from '../app/pages/exponatForm';

describe('exponatForm helpers', () => {
  it('builds payload with trimmed and normalized values', () => {
    const values = createEmptyFormValues();
    values.titel = '  Titel ';
    values.objekt_typ = 'uniform';
    values.inventarnummer = ' INV-1 ';
    values.kategorie_id = '12';
    values.aktenzahl = '7';
    values.wert = '12,50';
    values.detail = { ...EMPTY_DETAIL, art: 'Jacke' };

    const payload = buildExponatPayload(values);

    expect(payload.titel).toBe('Titel');
    expect(payload.inventarnummer).toBe('INV-1');
    expect(payload.kategorie_id).toBe(12);
    expect(payload.aktenzahl).toBe(7);
    expect(payload.wert).toBe('12.50');
    expect(payload.detail).toMatchObject({ art: 'Jacke' });
  });

  it('maps validation messages to display strings', () => {
    expect(mapValidationMessage('required')).toBe('Pflichtfeld');
    expect(mapValidationMessage('duplicate')).toBe('Bereits vorhanden');
    expect(mapValidationMessage('custom')).toBe('custom');
  });

  it('applies field errors and respects ignore keys', () => {
    const setError = vi.fn() as unknown as UseFormSetError<FormValues>;
    const fields = { titel: 'required', art: 'invalid', beschreibung: 'duplicate' };

    const applied = applyExponatFieldErrors(fields, setError, { ignoreKeys: ['beschreibung'] });

    expect(applied).toBe(true);
    expect(setError).toHaveBeenCalledTimes(2);
    expect(setError).toHaveBeenCalledWith('titel', { message: 'Pflichtfeld' });
    expect(setError).toHaveBeenCalledWith('detail.art', { message: 'Ung\u00fcltig' });
  });
});
