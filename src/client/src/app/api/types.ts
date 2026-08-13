export type ApiErrorShape = { error: string; fields?: Record<string, string> };

export type ExponatDetail =
  | {
      art?: string | null;
      rang?: string | null;
      mannschaft?: boolean | null;
      modell?: string | null;
      anmerkung?: string | null;
    }
  | {
      art?: string | null;
      modell?: string | null;
      anmerkung?: string | null;
    }
  | {
      tasche?: boolean | null;
      beleuchtung?: boolean | null;
      fesselung?: boolean | null;
      kommunikation?: boolean | null;
      schutzausruestung?: boolean | null;
      sonstiges?: boolean | null;
      anmerkung?: string | null;
    }
  | { beschreibung?: string | null }
  | { [key: string]: unknown };

export type Exponat = {
  id: number;
  inventarnummer: string | null;
  titel: string;
  beschreibung: string | null;
  objekt_typ: string;
  kategorie_id: number | null;
  kategorie_name?: string | null;
  aktenzahl: number | null;
  epoche: string | null;
  herkunft: string | null;
  herkunft_jahr: number | null;
  herkunft_notiz: string | null;
  standort: string | null;
  raum: string | null;
  raum_detail: string | null;
  zustand: string | null;
  zustand_notiz: string | null;
  wert: string | null;
  wert_jahr: number | null;
  wert_schaetzer: string | null;
  wert_notiz: string | null;
  wert_versicherung: string | null;
  erstellt_am: string;
  aktualisiert_am: string;
  detail: ExponatDetail | null;
  objektnummer?: string;
  bezeichnung?: string | null;
  zuordnung_id?: number;
  zuordnung_bezeichnung?: string;
  detailtyp_id?: number;
  detailtyp_code?: string;
  detailtyp_bezeichnung?: string;
  standort_id?: number | null;
  standort_bezeichnung?: string | null;
  raum_id?: number | null;
  raum_bezeichnung?: string | null;
  ablage_id?: number | null;
  ablage_bezeichnung?: string | null;
  ablage_fach?: string | null;
  zustand_id?: number | null;
  zustand_bezeichnung?: string | null;
  erfassungs_status?: 'entwurf' | 'abgeschlossen';
  version?: number;
};

export type ExponatListResponse =
  | Exponat[]
  | {
      items: Exponat[];
      currentPage: number;
      pageSize: number;
      totalItems: number;
      totalPages: number;
       sortBy?: string;
       sortDir?: string;
       searchMode?: 'none' | 'fulltext' | 'fulltext_like';
      };

export type Kategorie = { id: number; name: string; beschreibung: string | null };
export type Aktenplan = { aktenzahl: number; titel: string; bemerkung: string | null };

export type AuthUser = {
  id: number;
  username: string;
  display_name: string | null;
  role: 'erfasser' | 'admin';
};

export type User = {
  id: number;
  username: string;
  display_name: string | null;
  role: 'erfasser' | 'admin';
  active: boolean;
};

export type Media = {
  id: number;
  exponat_id: number;
  dateiname: string;
  media_url?: string;
  titel: string | null;
  beschreibung: string | null;
  ist_titelbild: boolean;
  sortierung: number;
  mime_typ: string | null;
  dateigroesse: number | null;
  hochgeladen_am: string;
};

export type ExponatPayload = {
  titel: string;
  objekt_typ: string;
  kategorie_id?: number | null;
  aktenzahl?: number | null;
  epoche?: string | null;
  beschreibung?: string | null;
  zustand?: string | null;
  zustand_notiz?: string | null;
  herkunft?: string | null;
  herkunft_jahr?: number | null;
  herkunft_notiz?: string | null;
  standort?: string | null;
  raum?: string | null;
  raum_detail?: string | null;
  wert?: string | null;
  wert_jahr?: number | null;
  wert_schaetzer?: string | null;
  wert_notiz?: string | null;
  wert_versicherung?: string | null;
  detail?: Record<string, unknown> | null;
  inventarnummer?: string | null;
};
