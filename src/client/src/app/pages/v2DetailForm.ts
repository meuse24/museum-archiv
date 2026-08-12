export type BooleanChoice = '' | 'true' | 'false';

export type V2DetailState = {
  abzeichenartId: string;
  materialId: string;
  hatEtui: BooleanChoice;
  hatUrkunde: BooleanChoice;
  uniformartId: string;
  traegerId: string;
  istPaar: boolean;
  seite: '' | 'links' | 'rechts';
  verwendungsgruppeIds: number[];
  dienstgradIds: number[];
  ausruestungsartIds: number[];
  taschenartId: string;
  taschenUnterartAktiv: boolean;
  waffenartId: string;
  inventarartId: string;
  werktitel: string;
  autor: string;
  erscheinungsjahr: string;
  auflage: string;
  ausgabeNrMonat: string;
  istGebunden: BooleanChoice;
  sachzuordnungId: string;
  dienststelleId: string;
  band: string;
  enthalteneBeilagen: string;
  istOriginal: BooleanChoice;
  aktenzahl: string;
  aktennummer: string;
  istFarbe: BooleanChoice;
  darstellungIds: number[];
  datentraegerartId: string;
};

export const initialV2DetailState: V2DetailState = {
  abzeichenartId: '', materialId: '', hatEtui: '', hatUrkunde: '', uniformartId: '',
  traegerId: '', istPaar: true, seite: '', verwendungsgruppeIds: [], dienstgradIds: [],
  ausruestungsartIds: [], taschenartId: '', taschenUnterartAktiv: false, waffenartId: '', inventarartId: '',
  werktitel: '', autor: '', erscheinungsjahr: '', auflage: '', ausgabeNrMonat: '',
  istGebunden: '', sachzuordnungId: '', dienststelleId: '', band: '',
  enthalteneBeilagen: '', istOriginal: '', aktenzahl: '', aktennummer: '',
  istFarbe: '', darstellungIds: [], datentraegerartId: '',
};

export const DETAIL_TYPE_CODES = [
  'dt_abzeichen', 'dt_uniform', 'dt_kopfbedeckung', 'dt_dienstgradabzeichen',
  'dt_uniformzubehoer', 'dt_ausruestung', 'dt_bewaffnung', 'dt_inventar',
  'dt_fahrzeug', 'dt_buch', 'dt_chronik', 'dt_akte', 'dt_foto', 'dt_karte',
  'dt_zeitung', 'dt_datentraeger', 'dt_papier_sonstiges', 'dt_sonstiges',
] as const;

export type DetailTypeCode = typeof DETAIL_TYPE_CODES[number];

export const DETAIL_MASK_FIELDS: Record<DetailTypeCode, readonly string[]> = {
  dt_abzeichen: ['abzeichenart_id', 'material_id', 'hat_etui', 'hat_urkunde'],
  dt_uniform: ['uniformart_id', 'verwendungsgruppe_ids', 'dienstgrad_ids'],
  dt_kopfbedeckung: ['uniformart_id', 'verwendungsgruppe_ids', 'dienstgrad_ids'],
  dt_dienstgradabzeichen: ['traeger_id', 'ist_paar', 'seite', 'verwendungsgruppe_ids', 'dienstgrad_ids'],
  dt_uniformzubehoer: ['uniformart_id'],
  dt_ausruestung: ['ausruestungsart_ids', 'taschenart_id'],
  dt_bewaffnung: ['waffenart_id'],
  dt_inventar: ['inventarart_id'],
  dt_fahrzeug: ['modell', 'anmerkung'],
  dt_buch: ['werktitel', 'autor', 'erscheinungsjahr', 'auflage', 'sachzuordnung_id'],
  dt_chronik: ['dienststelle_id', 'band', 'enthaltene_beilagen', 'ist_original'],
  dt_akte: ['aktenzahl', 'aktennummer'],
  dt_foto: ['ist_farbe', 'darstellung_ids'],
  dt_karte: ['ist_farbe'],
  dt_zeitung: ['erscheinungsjahr', 'ausgabe_nr_monat', 'ist_gebunden', 'sachzuordnung_id'],
  dt_datentraeger: ['datentraegerart_id'],
  dt_papier_sonstiges: ['anmerkung'],
  dt_sonstiges: ['anmerkung'],
};

function nullableId(value: string): number | null {
  return value === '' ? null : Number(value);
}

function nullableText(value: string): string | null {
  return value.trim() || null;
}

function nullableBoolean(value: BooleanChoice): boolean | null {
  return value === '' ? null : value === 'true';
}

function nullableYear(value: string): number | null {
  return value === '' ? null : Number(value);
}

export function buildV2DetailPayload(code: string, state: V2DetailState): Record<string, unknown> {
  switch (code) {
    case 'dt_abzeichen':
      return { detail: {
        abzeichenart_id: nullableId(state.abzeichenartId), material_id: nullableId(state.materialId),
        hat_etui: nullableBoolean(state.hatEtui), hat_urkunde: nullableBoolean(state.hatUrkunde),
      } };
    case 'dt_uniform':
    case 'dt_kopfbedeckung':
      return {
        detail: { uniformart_id: nullableId(state.uniformartId) },
        verwendungsgruppe_ids: state.verwendungsgruppeIds,
        dienstgrad_ids: state.dienstgradIds,
      };
    case 'dt_uniformzubehoer':
      return { detail: { uniformart_id: nullableId(state.uniformartId) } };
    case 'dt_dienstgradabzeichen':
      return {
        detail: {
          traeger_id: nullableId(state.traegerId), ist_paar: state.istPaar,
          seite: state.istPaar ? null : state.seite || null,
        },
        verwendungsgruppe_ids: state.verwendungsgruppeIds,
        dienstgrad_ids: state.dienstgradIds,
      };
    case 'dt_ausruestung':
      return {
        detail: { taschenart_id: nullableId(state.taschenartId) },
        ausruestungsart_ids: state.ausruestungsartIds,
      };
    case 'dt_bewaffnung':
      return { detail: { waffenart_id: nullableId(state.waffenartId) } };
    case 'dt_inventar':
      return { detail: { inventarart_id: nullableId(state.inventarartId) } };
    case 'dt_buch':
      return { detail: {
        werktitel: nullableText(state.werktitel), autor: nullableText(state.autor),
        erscheinungsjahr: nullableYear(state.erscheinungsjahr), auflage: nullableText(state.auflage),
        sachzuordnung_id: nullableId(state.sachzuordnungId),
      } };
    case 'dt_zeitung':
      return { detail: {
        erscheinungsjahr: nullableYear(state.erscheinungsjahr),
        ausgabe_nr_monat: nullableText(state.ausgabeNrMonat),
        ist_gebunden: nullableBoolean(state.istGebunden),
        sachzuordnung_id: nullableId(state.sachzuordnungId),
      } };
    case 'dt_chronik':
      return { detail: {
        dienststelle_id: nullableId(state.dienststelleId), band: nullableText(state.band),
        enthaltene_beilagen: nullableText(state.enthalteneBeilagen),
        ist_original: nullableBoolean(state.istOriginal),
      } };
    case 'dt_akte':
      return { detail: { aktenzahl: nullableId(state.aktenzahl), aktennummer: nullableText(state.aktennummer) } };
    case 'dt_foto':
      return { detail: { ist_farbe: nullableBoolean(state.istFarbe) }, darstellung_ids: state.darstellungIds };
    case 'dt_karte':
      return { detail: { ist_farbe: nullableBoolean(state.istFarbe) } };
    case 'dt_datentraeger':
      return { detail: { datentraegerart_id: nullableId(state.datentraegerartId) } };
    case 'dt_fahrzeug':
    case 'dt_papier_sonstiges':
    case 'dt_sonstiges':
      return {};
    default:
      throw new Error(`Unbekannter Detailtyp: ${code}`);
  }
}

export function canContinueV2Detail(code: string, state: V2DetailState): boolean {
  switch (code) {
    case 'dt_abzeichen': return state.abzeichenartId !== '';
    case 'dt_uniform':
    case 'dt_kopfbedeckung':
    case 'dt_uniformzubehoer': return state.uniformartId !== '';
    case 'dt_dienstgradabzeichen':
      return state.traegerId !== ''
        && state.verwendungsgruppeIds.length > 0
        && state.dienstgradIds.length > 0
        && (state.istPaar || state.seite !== '');
    case 'dt_ausruestung': return state.ausruestungsartIds.length > 0 && (!state.taschenUnterartAktiv || state.taschenartId !== '');
    case 'dt_bewaffnung': return state.waffenartId !== '';
    case 'dt_inventar': return state.inventarartId !== '';
    case 'dt_buch': return state.werktitel.trim() !== '';
    case 'dt_zeitung': return state.erscheinungsjahr !== '';
    case 'dt_chronik': return state.dienststelleId !== '';
    case 'dt_akte': return state.aktenzahl !== '' || state.aktennummer.trim() !== '';
    case 'dt_foto':
    case 'dt_karte': return state.istFarbe !== '';
    case 'dt_datentraeger': return state.datentraegerartId !== '';
    case 'dt_fahrzeug':
    case 'dt_papier_sonstiges':
    case 'dt_sonstiges': return true;
    default: return false;
  }
}
