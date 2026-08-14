import type { WartungsBericht } from '../../api/wartung';
import { ApiError } from '../../../lib/api';

export function wartungsFehlerText(error: unknown): string {
  if (error instanceof ApiError && error.message === 'maintenance_in_progress') {
    return 'Ein anderer Wartungslauf ist bereits aktiv. Bitte kurz warten und erneut versuchen.';
  }
  if (error instanceof ApiError && error.message === 'storage_unavailable') {
    return 'Der Beilagenspeicher ist derzeit nicht erreichbar.';
  }
  return error instanceof Error ? error.message : 'Das Aufraeumen ist fehlgeschlagen';
}

export function formatiereBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KiB`;
  if (bytes < 1024 * 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MiB`;
  return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GiB`;
}

/**
 * Klartext fuer die Befundtypen des Beilagenpruefers.
 *
 * Die Schluessel stammen aus BeilagenPruefer::pruefen() - wer hier raet,
 * zeigt dem Benutzer am Ende technische Bezeichner.
 */
export const BEFUND_TEXTE: Record<string, string> = {
  datei_fehlt: 'Eintrag ohne Datei',
  verwaiste_datei: 'Datei ohne Eintrag',
  pruefsummenabweichung: 'Datei stimmt nicht mit dem Eintrag ueberein',
  groessenabweichung: 'Dateigroesse stimmt nicht mit dem Eintrag ueberein',
  aufbewahrung_abgelaufen: 'Aufbewahrungsfrist abgelaufen',
  alte_tempdatei: 'Uebriggebliebene Zwischendatei',
  upload_unvollendet: 'Abgebrochener Upload, Datei ist vollstaendig',
  quarantaene_abgelaufen: 'Quarantaene-Aufbewahrung abgelaufen',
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
  // v_exponat_unvollstaendig listet ausdruecklich nur abgeschlossene
  // Datensaetze. Ein abgeschlossener Datensatz mit Luecken ist ein Befund -
  // Entwuerfe stehen hier gar nicht drin.
  const unvollstaendig = bericht.unvollstaendig.datensaetze;

  if (konsistenz === 0 && beilagen === 0 && unvollstaendig === 0) {
    return { severity: 'success', text: 'Keine Befunde. Datenbank und Beilagen stimmen ueberein.' };
  }

  const teile: string[] = [];
  if (konsistenz > 0) {
    teile.push(`${konsistenz} ${konsistenz === 1 ? 'Widerspruch' : 'Widersprueche'} in den Daten`);
  }
  if (unvollstaendig > 0) {
    teile.push(
      unvollstaendig === 1
        ? '1 abgeschlossener Datensatz mit Luecken'
        : `${unvollstaendig} abgeschlossene Datensaetze mit Luecken`,
    );
  }
  if (beilagen > 0) {
    teile.push(`${beilagen} ${beilagen === 1 ? 'Befund' : 'Befunde'} bei den Beilagen`);
  }
  return { severity: 'warning', text: teile.join(', ') };
}
