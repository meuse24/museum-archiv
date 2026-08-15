export type ApiErrorShape = { error: string; fields?: Record<string, string> };

/** Eine Zeile der Exponatliste (ExponatListeRepository). */
export type Exponat = {
  id: number;
  objektnummer: string;
  bezeichnung: string | null;
  /** Anzeigename: Bezeichnung, ersatzweise die Objektnummer. */
  titel: string;
  zuordnung_id: number;
  zuordnung_bezeichnung: string;
  detailtyp_id: number;
  detailtyp_code: string;
  detailtyp_bezeichnung: string;
  standort_id: number | null;
  standort_bezeichnung: string | null;
  raum_id: number | null;
  raum_bezeichnung: string | null;
  ablage_id: number | null;
  ablage_bezeichnung: string | null;
  ablage_fach: string | null;
  zustand_id: number | null;
  zustand_bezeichnung: string | null;
  verfuegbarkeit_id: number | null;
  verfuegbarkeit_bezeichnung: string | null;
  herkunftsart_id: number | null;
  herkunftsart_bezeichnung: string | null;
  herkunft_name: string | null;
  herkunft_jahr: number | null;
  herkunft_akte: string | null;
  ist_versichert: boolean | number | string | null;
  erfassungs_status: 'entwurf' | 'abgeschlossen';
  version: number;
  modell: string | null;
  besonderheit: string | null;
  anmerkung: string | null;
  created_at: string;
  updated_at: string;
};

/** Was die oeffentliche Besucherroute liefert - mehr sieht ein Besucher nicht. */
export type ExponatBesucher = {
  id: number;
  objektnummer: string;
  bezeichnung: string | null;
  titel: string;
  besonderheit: string | null;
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

/** Aufgeloeste Lesesicht eines Exponats (ExponatAnsichtRepository). */
export type ExponatAnsicht = {
  id: number;
  objektnummer: string;
  bezeichnung: string | null;
  zuordnung: string;
  detailtyp: string;
  detailtyp_code: string;
  modell: string | null;
  standort: string | null;
  raum: string | null;
  ablage: string | null;
  ablage_fach: string | null;
  verfuegbarkeit: string | null;
  herkunftsart: string | null;
  herkunft_name: string | null;
  herkunft_jahr: number | null;
  herkunft_akte: string | null;
  zustand: string | null;
  ist_versichert: boolean | null;
  besonderheit: string | null;
  anmerkung: string | null;
  erfassungs_status: 'entwurf' | 'abgeschlossen';
  version: number;
  created_at: string;
  updated_at: string;
  erfasst_von: string | null;
  geaendert_von: string | null;
  detailfelder: { label: string; wert: string }[];
  mehrfachfelder: { label: string; werte: string[] }[];
  wert: { betrag_eur: number; bewertungsjahr: number; schaetzer: string | null; anmerkung: string | null } | null;
  beilagen: {
    id: number;
    originalname: string | null;
    mime_typ: string | null;
    beschriftung: string | null;
    urheber: string | null;
    aufnahmedatum: string | null;
    ist_titelbild: boolean;
    datei_fehlt: boolean;
  }[];
};

/** Rohform eines Exponats, wie die Bearbeitungsmaske sie braucht. */
export type ExponatFormular = {
  id: number;
  objektnummer: string;
  bezeichnung: string | null;
  zuordnung_id: number;
  detailtyp_id: number;
  detailtyp_code: string;
  standort_id: number | null;
  raum_id: number | null;
  ablage_id: number | null;
  ablage_fach: string | null;
  verfuegbarkeit_id: number | null;
  herkunftsart_id: number | null;
  herkunft_name: string | null;
  herkunft_jahr: number | null;
  herkunft_akte: string | null;
  zustand_id: number | null;
  ist_versichert: boolean | number | string | null;
  modell: string | null;
  besonderheit: string | null;
  anmerkung: string | null;
  erfassungs_status: 'entwurf' | 'abgeschlossen';
  version: number;
  detail: Record<string, unknown> | null;
  epoche_ids: number[];
  zustandsanmerkung_ids: number[];
  verwendungsgruppe_ids: number[];
  ausruestungsart_ids: number[];
  darstellung_ids: number[];
  dienstgrad_ids: number[];
  wert: { betrag_eur: string | number; bewertungsjahr: number; schaetzer_id: number | null; anmerkung: string | null } | null;
};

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
  email: string;
  display_name: string | null;
  role: 'erfasser' | 'admin';
  active: boolean;
  email_verified: boolean;
  password_set: boolean;
};
