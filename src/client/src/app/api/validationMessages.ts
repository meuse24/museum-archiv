/**
 * Übersetzt die Fehlercodes der REST-API in kurze deutsche Meldungen.
 * Unbekannte Codes bleiben unverändert stehen, damit ein neuer Code sichtbar
 * wird statt still zu verschwinden.
 */
export function mapValidationMessage(value: string): string {
  if (value === 'required') return 'Pflichtfeld';
  if (value === 'invalid') return 'Ungültig';
  if (value === 'not_found') return 'Nicht gefunden';
  if (value === 'duplicate') return 'Bereits vorhanden';
  if (value === 'duplicate_email') return 'E-Mail-Adresse bereits vergeben';
  if (value === 'duplicate_username') return 'Benutzername bereits vergeben';
  if (value === 'not_allowed') return 'Dieses Feld ist hier nicht zulässig';
  if (value === 'empty') return 'Keine Änderungen';
  return value;
}
