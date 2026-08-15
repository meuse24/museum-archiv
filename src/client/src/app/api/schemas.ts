import { z } from 'zod';

const NullableString = z.string().nullable();
const NullableNumber = z.number().nullable();
const Boolish = z.preprocess((value) => {
  if (value === true || value === false) return value;
  if (typeof value === 'number') return value === 1;
  if (typeof value === 'string') {
    const normalized = value.trim().toLowerCase();
    if (['1', 'true', 'yes', 'ja', 'on'].includes(normalized)) return true;
    if (['0', 'false', 'no', 'nein', 'off', ''].includes(normalized)) return false;
  }
  return value;
}, z.boolean());
const NullableBoolish = z.preprocess((value) => (value === null ? null : value), z.union([Boolish, z.null()]));
const Numeric = z.union([z.number(), z.string()]).transform((value) => Number(value));

export const AuthUserSchema = z
  .object({
    id: z.number(),
    username: z.string(),
    display_name: NullableString,
    role: z.enum(['erfasser', 'admin']),
  })
  .passthrough();

export const UserSchema = z
  .object({
    id: z.number(),
    username: z.string(),
    email: z.string(),
    display_name: NullableString,
    role: z.enum(['erfasser', 'admin']),
    active: Boolish,
    email_verified: Boolish,
    password_set: Boolish,
  })
  .passthrough();

export const UsersSchema = z.array(UserSchema);

export const AktenplanSchema = z
  .object({
    aktenzahl: z.number(),
    titel: z.string(),
    bemerkung: NullableString,
  })
  .passthrough();

export const AktenplanListSchema = z.array(AktenplanSchema);

const StatusSchema = z.enum(['entwurf', 'abgeschlossen']);

export const ExponatSchema = z
  .object({
    id: z.number(),
    objektnummer: z.string(),
    bezeichnung: NullableString,
    titel: z.string(),
    zuordnung_id: z.number(),
    zuordnung_bezeichnung: z.string(),
    detailtyp_id: z.number(),
    detailtyp_code: z.string(),
    detailtyp_bezeichnung: z.string(),
    standort_id: NullableNumber,
    standort_bezeichnung: NullableString,
    raum_id: NullableNumber,
    raum_bezeichnung: NullableString,
    ablage_id: NullableNumber,
    ablage_bezeichnung: NullableString,
    ablage_fach: NullableString,
    zustand_id: NullableNumber,
    zustand_bezeichnung: NullableString,
    verfuegbarkeit_id: z.coerce.number().nullable(),
    verfuegbarkeit_bezeichnung: NullableString,
    herkunftsart_id: z.coerce.number().nullable(),
    herkunftsart_bezeichnung: NullableString,
    herkunft_name: NullableString,
    herkunft_jahr: z.coerce.number().nullable(),
    herkunft_akte: NullableString,
    ist_versichert: z.union([z.number(), z.string(), z.boolean(), z.null()]),
    erfassungs_status: StatusSchema,
    version: z.number(),
    modell: NullableString,
    besonderheit: NullableString,
    anmerkung: NullableString,
    created_at: z.string(),
    updated_at: z.string(),
  })
  .passthrough();

/**
 * Antwort der oeffentlichen Besucherroute /exponate/code/{code}.
 *
 * Bewusst schmal: Der Server liefert dort nur diese fuenf Felder, weil die
 * Listenzeile interne Anmerkung, Geberdaten und Lagerplatz enthaelt.
 */
export const ExponatBesucherSchema = z
  .object({
    id: z.number(),
    objektnummer: z.string(),
    bezeichnung: NullableString,
    titel: z.string(),
    besonderheit: NullableString,
  })
  .passthrough();

export const ExponatListSchema = z.union([
  z.array(ExponatSchema),
  z
    .object({
      items: z.array(ExponatSchema),
      currentPage: z.number(),
      pageSize: z.number(),
      totalItems: z.number(),
      totalPages: z.number(),
      sortBy: z.string().optional(),
      sortDir: z.string().optional(),
      searchMode: z.enum(['none', 'fulltext', 'fulltext_like']).optional(),
    })
    .passthrough(),
]);

export const ExponatAnsichtSchema = z
  .object({
    id: z.number(),
    objektnummer: z.string(),
    bezeichnung: NullableString,
    zuordnung: z.string(),
    detailtyp: z.string(),
    detailtyp_code: z.string(),
    modell: NullableString,
    standort: NullableString,
    raum: NullableString,
    ablage: NullableString,
    ablage_fach: NullableString,
    verfuegbarkeit: NullableString,
    herkunftsart: NullableString,
    herkunft_name: NullableString,
    herkunft_jahr: NullableNumber,
    herkunft_akte: NullableString,
    zustand: NullableString,
    ist_versichert: NullableBoolish,
    besonderheit: NullableString,
    anmerkung: NullableString,
    erfassungs_status: StatusSchema,
    version: z.number(),
    created_at: z.string(),
    updated_at: z.string(),
    erfasst_von: NullableString,
    geaendert_von: NullableString,
    detailfelder: z.array(z.object({ label: z.string(), wert: z.string() })),
    mehrfachfelder: z.array(z.object({ label: z.string(), werte: z.array(z.string()) })),
    wert: z
      .object({
        betrag_eur: Numeric,
        bewertungsjahr: z.number(),
        schaetzer: NullableString,
        anmerkung: NullableString,
      })
      .nullable(),
    beilagen: z.array(
      z.object({
        id: z.number(),
        originalname: NullableString,
        mime_typ: NullableString,
        beschriftung: NullableString,
        urheber: NullableString,
        aufnahmedatum: NullableString,
        ist_titelbild: Boolish,
        datei_fehlt: Boolish,
      }),
    ),
  })
  .passthrough();

export const ExponatFormularSchema = z
  .object({
    id: z.number(),
    objektnummer: z.string(),
    bezeichnung: NullableString,
    zuordnung_id: z.coerce.number(),
    detailtyp_id: z.coerce.number(),
    detailtyp_code: z.string(),
    standort_id: z.coerce.number().nullable(),
    raum_id: z.coerce.number().nullable(),
    ablage_id: z.coerce.number().nullable(),
    ablage_fach: NullableString,
    verfuegbarkeit_id: z.coerce.number().nullable(),
    herkunftsart_id: z.coerce.number().nullable(),
    herkunft_name: NullableString,
    herkunft_jahr: z.coerce.number().nullable(),
    herkunft_akte: NullableString,
    zustand_id: z.coerce.number().nullable(),
    ist_versichert: z.union([z.number(), z.string(), z.boolean(), z.null()]),
    modell: NullableString,
    besonderheit: NullableString,
    anmerkung: NullableString,
    erfassungs_status: StatusSchema,
    version: z.coerce.number(),
    detail: z.record(z.string(), z.unknown()).nullable(),
    epoche_ids: z.array(z.number()),
    zustandsanmerkung_ids: z.array(z.number()),
    verwendungsgruppe_ids: z.array(z.number()),
    ausruestungsart_ids: z.array(z.number()),
    darstellung_ids: z.array(z.number()),
    dienstgrad_ids: z.array(z.number()),
    wert: z
      .object({
        betrag_eur: z.union([z.number(), z.string()]),
        bewertungsjahr: z.coerce.number(),
        schaetzer_id: z.coerce.number().nullable(),
        anmerkung: NullableString,
      })
      .nullable(),
  })
  .passthrough();
