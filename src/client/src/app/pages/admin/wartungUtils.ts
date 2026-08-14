import type { WartungsBericht } from '../../api/wartung';

export function formatiereBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** Klartext fuer die Befundtypen des Beilagenpruefers. */
export const BEFUND_TEXTE: Record<string, string> = {
  fehlende_datei: 'Eintrag ohne Datei',
  verwaiste_datei: 'Datei ohne Eintrag',
  groesse_abweichend: 'Groesse weicht ab',
  pruefsumme_abweichend: 'Pruefsumme weicht ab',
};

export function befundText(typ: string): string {
  return BEFUND_TEXTE[typ] ?? typ;
}

export type WartungsAmpel = {
  severity: 'success' | 'warning' | 'error';
  text: string;
};

/**
 * Fasst den Bericht zu einer Aussage zusammen.
 *
 * Ein nicht erreichbarer Speicher ist ein Fehler, kein Befund: die Zahlen
 * daneben sagen dann nichts ueber die Beilagen aus, und das darf nicht als
 * "alles in Ordnung" durchgehen.
 */
export function bewerteWartung(bericht: WartungsBericht): WartungsAmpel {
  if (bericht.beilagen.fehler) {
    return { severity: 'error', text: `Beilagen nicht pruefbar: ${bericht.beilagen.fehler}` };
  }

  const beilagen = bericht.beilagen.befunde ?? 0;
  const konsistenz = bericht.konsistenz.befunde;
  if (konsistenz === 0 && beilagen === 0) {
    return { severity: 'success', text: 'Keine Befunde. Datenbank und Beilagen stimmen ueberein.' };
  }

  const teile: string[] = [];
  if (konsistenz > 0) {
    teile.push(`${konsistenz} ${konsistenz === 1 ? 'Widerspruch' : 'Widersprueche'} in den Daten`);
  }
  if (beilagen > 0) {
    teile.push(`${beilagen} ${beilagen === 1 ? 'Befund' : 'Befunde'} bei den Beilagen`);
  }
  return { severity: 'warning', text: teile.join(', ') };
}
