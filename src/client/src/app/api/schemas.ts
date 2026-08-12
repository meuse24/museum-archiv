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
    display_name: NullableString,
    role: z.enum(['erfasser', 'admin']),
    active: Boolish,
  })
  .passthrough();

export const UsersSchema = z.array(UserSchema);

export const KategorieSchema = z
  .object({
    id: z.number(),
    name: z.string(),
    beschreibung: NullableString,
  })
  .passthrough();

export const KategorienSchema = z.array(KategorieSchema);

export const AktenplanSchema = z
  .object({
    aktenzahl: z.number(),
    titel: z.string(),
    bemerkung: NullableString,
  })
  .passthrough();

export const AktenplanListSchema = z.array(AktenplanSchema);

export const ExponatSchema = z
  .object({
    id: z.number(),
    inventarnummer: NullableString,
    titel: z.string(),
    beschreibung: NullableString,
    objekt_typ: z.string(),
    kategorie_id: NullableNumber,
    kategorie_name: NullableString.optional(),
    aktenzahl: NullableNumber,
    epoche: NullableString,
    herkunft: NullableString,
    herkunft_jahr: NullableNumber,
    herkunft_notiz: NullableString,
    standort: NullableString,
    raum: NullableString,
    raum_detail: NullableString,
    zustand: NullableString,
    zustand_notiz: NullableString,
    wert: NullableString,
    wert_jahr: NullableNumber,
    wert_schaetzer: NullableString,
    wert_notiz: NullableString,
    wert_versicherung: NullableString,
    erstellt_am: z.string(),
    aktualisiert_am: z.string(),
    detail: z.record(z.string(), z.unknown()).nullable(),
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
    })
    .passthrough(),
]);

export const MediaSchema = z
  .object({
    id: z.number(),
    exponat_id: z.number(),
    dateiname: z.string(),
    media_url: z.string().optional(),
    titel: NullableString,
    beschreibung: NullableString,
    ist_titelbild: Boolish,
    sortierung: z.number(),
    mime_typ: NullableString,
    dateigroesse: NullableNumber,
    hochgeladen_am: z.string(),
  })
  .passthrough();

export const MediaListSchema = z.array(MediaSchema);
