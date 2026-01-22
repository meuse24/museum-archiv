export function passwordPolicyError(password: string, required: boolean): string {
  const value = String(password ?? '');
  if (!value) return required ? 'Passwort erforderlich.' : '';
  if (value.length < 8) return 'Passwort zu kurz (min. 8 Zeichen).';
  if (!/[A-Za-z]/.test(value) || !/\d/.test(value)) {
    return 'Passwort muss Buchstaben und Zahlen enthalten.';
  }
  return '';
}

export function getPasswordStrength(password: string) {
  const value = String(password ?? '');
  if (!value) return { score: 0, label: '-' };
  let score = 0;
  if (value.length >= 8) score += 1;
  if (value.length >= 12) score += 1;
  if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score += 1;
  if (/\d/.test(value)) score += 1;
  if (/[^A-Za-z0-9]/.test(value)) score += 1;
  score = Math.min(score, 4);
  const labels = ['sehr schwach', 'schwach', 'mittel', 'gut', 'stark'];
  return { score, label: labels[score] || '-' };
}
