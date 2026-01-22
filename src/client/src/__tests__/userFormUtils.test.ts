import { describe, expect, it } from 'vitest';

import { getPasswordStrength, passwordPolicyError } from '../app/pages/admin/userFormUtils';

describe('userFormUtils', () => {
  it('returns policy errors for missing or weak passwords', () => {
    expect(passwordPolicyError('', true)).toBe('Passwort erforderlich.');
    expect(passwordPolicyError('', false)).toBe('');
    expect(passwordPolicyError('abc', true)).toBe('Passwort zu kurz (min. 8 Zeichen).');
    expect(passwordPolicyError('abcdefgh', true)).toBe('Passwort muss Buchstaben und Zahlen enthalten.');
    expect(passwordPolicyError('abc12345', true)).toBe('');
  });

  it('calculates password strength buckets', () => {
    expect(getPasswordStrength('')).toEqual({ score: 0, label: '-' });
    expect(getPasswordStrength('abc12345')).toEqual({ score: 2, label: 'mittel' });
    expect(getPasswordStrength('Abc12345!')).toEqual({ score: 4, label: 'stark' });
  });
});
