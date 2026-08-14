import { ApiError, buildApiUrl } from '../../lib/api';

/** Felder wie von BeilagenPruefer::pruefen() geliefert. */
export type WartungsBefund = {
  typ: string;
  path?: string | null;
  beilage_id?: number | null;
  aktion?: string | null;
};

/** Eine Zeile aus v_exponat_konsistenz. */
export type KonsistenzBefund = {
  exponat_id: number;
  objektnummer: string | null;
  pruefung: string;
  befund: string;
};

export type WartungsBericht = {
  geprueft_am: string;
  konsistenz: { befunde: number; items: KonsistenzBefund[]; abgeschnitten: boolean };
  unvollstaendig: { datensaetze: number; abgeschnitten: boolean };
  beilagen: { befunde?: number; nach_typ?: Record<string, number>; items?: WartungsBefund[]; fehler?: string };
};

export async function ladeWartungsbericht(): Promise<WartungsBericht> {
  const res = await fetch(buildApiUrl('/admin/wartung'), {
    credentials: 'include',
    cache: 'no-cache',
    headers: { Accept: 'application/json' },
  });
  const text = await res.text();
  if (!res.ok) {
    let fehler = `Wartungsbericht fehlgeschlagen (${res.status})`;
    try {
      const payload = JSON.parse(text) as { error?: string };
      if (payload.error) fehler = payload.error;
    } catch {
      /* Antwort war kein JSON - die Statusmeldung muss reichen. */
    }
    throw new ApiError(fehler, res.status, text);
  }
  return JSON.parse(text) as WartungsBericht;
}

/** Dateiname aus dem Content-Disposition-Header, sonst der Rueckfallname. */
function dateinameAusAntwort(header: string | null, rueckfall: string): string {
  const treffer = header?.match(/filename="([^"]+)"/);
  return treffer ? treffer[1] : rueckfall;
}

/**
 * Laedt eine Sicherung und uebergibt sie dem Browser als Download.
 *
 * Bewusst ueber fetch statt ueber ein neues Fenster: Ein Fenster zeigt bei
 * einem Serverfehler eine JSON-Seite an, waehrend die Oberflaeche "Download
 * gestartet" meldet. Hier bricht ein Fehler den Vorgang ab und ist lesbar.
 */
export async function ladeSicherung(pfad: string, rueckfallName: string): Promise<{ name: string; bytes: number }> {
  const res = await fetch(buildApiUrl(pfad), {
    credentials: 'include',
    cache: 'no-cache',
  });

  if (!res.ok) {
    const text = await res.text();
    let fehler = `Sicherung fehlgeschlagen (${res.status})`;
    try {
      const payload = JSON.parse(text) as { error?: string; fehlend?: string[] };
      if (payload.error === 'backup_incomplete') {
        fehler = `Die Sicherung ist unvollstaendig und wurde verworfen. Es fehlen: ${(payload.fehlend ?? []).join(', ')}`;
      } else if (payload.error) {
        fehler = payload.error;
      }
    } catch {
      /* Antwort war kein JSON - die Statusmeldung muss reichen. */
    }
    throw new ApiError(fehler, res.status, text);
  }

  const blob = await res.blob();
  if (blob.size === 0) {
    throw new ApiError('Die Sicherung ist leer und wurde verworfen', 500, null);
  }

  const name = dateinameAusAntwort(res.headers.get('Content-Disposition'), rueckfallName);
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);

  return { name, bytes: blob.size };
}
