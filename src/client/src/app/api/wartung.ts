import { z } from 'zod';

import { ApiError, apiFetch, buildApiUrl, TIMEOUT_UPLOAD } from '../../lib/api';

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
  beilagen: {
    befunde?: number;
    nach_typ?: Record<string, number>;
    items?: WartungsBefund[];
    fehler?: string;
    /** Wahr, wenn die Pruefung ihr Zeitbudget ausgeschoepft hat. */
    abgebrochen?: boolean;
    pruefung?: {
      metadaten_geprueft: number;
      pruefsummen_geprueft: number;
      vollpruefung: boolean;
      quarantaene: QuarantaeneStatus;
    };
  };
};

export type QuarantaeneStatus = {
  dateien: number;
  bytes: number;
  abgelaufen: number;
  abgelaufene_bytes: number;
  aufbewahrung_tage: number;
  loesch_token: string | null;
  vollstaendig: boolean;
  inventar_erstellt_am: string | null;
};

const QuarantaeneSchema = z.object({
  dateien: z.number(), bytes: z.number(), abgelaufen: z.number(), abgelaufene_bytes: z.number(),
  aufbewahrung_tage: z.number(), loesch_token: z.string().nullable(),
  vollstaendig: z.boolean(), inventar_erstellt_am: z.string().nullable(),
});

const SpeicherstatusSchema = z.object({
  mode: z.string(),
  used_bytes: z.number(),
  available_bytes: z.number(),
  capacity_bytes: z.number(),
  usage_ratio: z.number(),
  warning: z.boolean(),
  source: z.string(),
  estimated: z.boolean(),
  quota_error: z.string().optional(),
});

export type Speicherstatus = z.infer<typeof SpeicherstatusSchema>;

export type SpeicherHealth = {
  ok: boolean;
  mode: string;
  status?: number;
  duration_ms?: number;
  error?: string;
};

const LogEventSchema = z.object({
  ts: z.string(),
  level: z.enum(['debug', 'info', 'warning', 'error', 'critical']),
  event: z.string(),
  request_id: z.string(),
  method: z.string().optional(),
  route: z.string().optional(),
  status: z.number().int().optional(),
  actor_id: z.number().int().optional(),
  context: z.record(z.string(), z.union([z.string(), z.number(), z.boolean(), z.null()])).optional(),
});

const BetriebsprotokollSchema = z.object({
  logging: z.object({
    enabled: z.boolean(),
    readable: z.boolean(),
    writable: z.boolean(),
    size_bytes: z.number().int(),
    last_event_at: z.string().nullable(),
    retention_days: z.number().int(),
    last_write_failed: z.boolean(),
  }),
  events: z.array(LogEventSchema).max(100),
});

export type Betriebsprotokoll = z.infer<typeof BetriebsprotokollSchema>;
export type LogEvent = z.infer<typeof LogEventSchema>;

export function ladeBetriebsprotokoll(): Promise<Betriebsprotokoll> {
  return apiFetch<Betriebsprotokoll>('/admin/logs', { schema: BetriebsprotokollSchema });
}

export function ladeSpeicherstatus(): Promise<Speicherstatus> {
  return apiFetch<Speicherstatus>('/admin/speicher', { schema: SpeicherstatusSchema });
}

/** Auch ein 503 enthaelt den gewollten Diagnosebefund und ist Anzeigedaten. */
export async function ladeSpeicherHealth(): Promise<SpeicherHealth> {
  const res = await fetch(buildApiUrl('/admin/webdav-health'), {
    credentials: 'include',
    cache: 'no-cache',
    headers: { Accept: 'application/json' },
  });
  const text = await res.text();
  let payload: unknown;
  try {
    payload = JSON.parse(text);
  } catch {
    throw new ApiError(`Speicherstatus fehlgeschlagen (${res.status})`, res.status, text);
  }
  if (typeof payload === 'object' && payload !== null && 'mode' in payload && 'ok' in payload) {
    return payload as SpeicherHealth;
  }
  throw new ApiError(`Speicherstatus fehlgeschlagen (${res.status})`, res.status, text);
}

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

const WartungsLaufSchema = z.object({
  ausgefuehrt_am: z.string(),
  befunde: z.number(),
  nach_typ: z.record(z.string(), z.number()),
  items: z.array(
    z.object({
      typ: z.string(),
      path: z.string().nullish(),
      beilage_id: z.number().nullish(),
      aktion: z.string().nullish(),
    }),
  ),
  /** Wahr, wenn das Zeitbudget nicht gereicht hat - dann bleibt Arbeit offen. */
  abgebrochen: z.boolean(),
  pruefung: z.object({
    metadaten_geprueft: z.number(),
    pruefsummen_geprueft: z.number(),
    vollpruefung: z.boolean(),
    quarantaene: QuarantaeneSchema,
  }).optional(),
});

export type WartungsLauf = z.infer<typeof WartungsLaufSchema>;

/**
 * Fuehrt die Aufraeumarbeiten wirklich aus - im Gegensatz zum Bericht, der
 * nur anzeigt. Loescht abgelaufene Beilagen und alte Reste aus dem Speicher.
 */
export function fuehreWartungAus(quarantaeneToken: string | null = null): Promise<WartungsLauf> {
  return apiFetch<WartungsLauf>('/admin/wartung-ausfuehren', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ quarantaene_token: quarantaeneToken }),
    schema: WartungsLaufSchema,
    // Groesser als das Zeitbudget des Servers (bis 60 s): Der Lauf soll sich
    // selbst beenden und Bericht erstatten, statt vom Client abgeschnitten zu
    // werden - dann wuesste niemand, was schon ausgefuehrt wurde.
    timeoutMs: TIMEOUT_UPLOAD,
  });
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
