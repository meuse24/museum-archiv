// Draft Zod schemas for API responses; align with live-tested shapes.
// Hinweis: Die aktive Runtime-Validierung liegt in /src/client/src/app/api/schemas.ts.
import { z } from "zod";

// Common enums
export const ObjektTyp = z.enum([
  "uniform",
  "bewaffnung",
  "ausruestung",
  "fahrzeug",
  "inventar",
  "abzeichen",
  "sonstiges",
]);

export const Epoche = z.enum([
  "1848-1918",
  "1918-1938",
  "1938-1945",
  "1945-2005",
  "ab 2006",
]);

export const Zustand = z.enum(["sehr gut", "gut", "mittel", "schlecht"]);

// Detail schemas per objekt_typ
export const DetailUniform = z.object({
  art: z.string().nullable().optional(),
  rang: z.string().nullable().optional(),
  mannschaft: z.boolean().nullable().optional(),
  modell: z.string().nullable().optional(),
  anmerkung: z.string().nullable().optional(),
});

export const DetailBewaffnung = z.object({
  art: z.string().nullable().optional(),
  modell: z.string().nullable().optional(),
  anmerkung: z.string().nullable().optional(),
});

export const DetailAusruestung = z.object({
  tasche: z.boolean().nullable().optional(),
  beleuchtung: z.boolean().nullable().optional(),
  fesselung: z.boolean().nullable().optional(),
  kommunikation: z.boolean().nullable().optional(),
  schutzausruestung: z.boolean().nullable().optional(),
  sonstiges: z.boolean().nullable().optional(),
  anmerkung: z.string().nullable().optional(),
});

export const DetailFahrzeug = z.object({
  modell: z.string().nullable().optional(),
  anmerkung: z.string().nullable().optional(),
});

export const DetailInventar = z.object({
  art: z.string().nullable().optional(),
  modell: z.string().nullable().optional(),
  anmerkung: z.string().nullable().optional(),
});

export const DetailAbzeichen = z.object({
  art: z.string().nullable().optional(),
  material: z.string().nullable().optional(),
  etui: z.boolean().nullable().optional(),
  urkunde: z.boolean().nullable().optional(),
  anmerkung: z.string().nullable().optional(),
});

export const DetailSonstiges = z.object({
  beschreibung: z.string().nullable().optional(),
});

export const DetailByType = z.discriminatedUnion("objekt_typ", [
  z.object({ objekt_typ: z.literal("uniform"), detail: DetailUniform.nullable() }),
  z.object({ objekt_typ: z.literal("bewaffnung"), detail: DetailBewaffnung.nullable() }),
  z.object({ objekt_typ: z.literal("ausruestung"), detail: DetailAusruestung.nullable() }),
  z.object({ objekt_typ: z.literal("fahrzeug"), detail: DetailFahrzeug.nullable() }),
  z.object({ objekt_typ: z.literal("inventar"), detail: DetailInventar.nullable() }),
  z.object({ objekt_typ: z.literal("abzeichen"), detail: DetailAbzeichen.nullable() }),
  z.object({ objekt_typ: z.literal("sonstiges"), detail: DetailSonstiges.nullable() }),
]);

// Exponat base fields
export const ExponatBase = z.object({
  id: z.number().int(),
  inventarnummer: z.string().nullable(),
  titel: z.string(),
  beschreibung: z.string().nullable(),
  objekt_typ: ObjektTyp,
  kategorie_id: z.number().int().nullable(),
  kategorie_name: z.string().nullable().optional(),
  aktenzahl: z.number().int().nullable(),
  epoche: Epoche.nullable(),
  herkunft: z.string().nullable(),
  herkunft_jahr: z.number().int().nullable(),
  herkunft_notiz: z.string().nullable(),
  standort: z.string().nullable(),
  raum: z.string().nullable(),
  raum_detail: z.string().nullable(),
  zustand: Zustand.nullable(),
  zustand_notiz: z.string().nullable(),
  wert: z.string().nullable(), // DB DECIMAL(12,2) returned as string
  wert_jahr: z.number().int().nullable(),
  wert_schaetzer: z.string().nullable(),
  wert_notiz: z.string().nullable(),
  wert_versicherung: z.string().nullable(),
  erstellt_am: z.string(),
  aktualisiert_am: z.string(),
});

export const Exponat = ExponatBase.and(z.object({ detail: z.any().nullable() })); // detail typed via discriminated union at usage site

export const ExponatUpdateRequest = z.object({
  titel: z.string().min(1),
  objekt_typ: ObjektTyp,
  kategorie_id: z.number().int().nullable().optional(),
  aktenzahl: z.number().int().nullable().optional(),
  epoche: Epoche.nullable().optional(),
  beschreibung: z.string().nullable().optional(),
  zustand: Zustand.nullable().optional(),
  detail: z.any().optional(), // typed per objekt_typ when client builds payload
});

export const ExponatCreateRequest = ExponatUpdateRequest.extend({
  inventarnummer: z.string().nullable().optional(),
});

// List responses
export const ExponatListArray = z.array(Exponat);
export const ExponatListPaged = z.object({
  items: ExponatListArray,
  currentPage: z.number().int(),
  pageSize: z.number().int(),
  totalItems: z.number().int(),
  totalPages: z.number().int(),
});

// Media
export const MediaItem = z.object({
  id: z.number().int(),
  exponat_id: z.number().int(),
  dateiname: z.string(),
  media_url: z.string().optional(),
  titel: z.string().nullable(),
  beschreibung: z.string().nullable(),
  ist_titelbild: z.boolean(),
  sortierung: z.number().int(),
  mime_typ: z.string().nullable(),
  dateigroesse: z.number().int().nullable(),
  hochgeladen_am: z.string(),
});
export const MediaList = z.array(MediaItem);
export const MediaOrderRequest = z.object({
  order: z.array(z.number().int()),
});
export const MediaOrderResponse = MediaList;

// Auth
export const AuthUser = z.object({
  id: z.number().int(),
  username: z.string(),
  role: z.string(),
});

// Errors
export const ValidationError = z.object({
  error: z.literal("validation_error"),
  fields: z.record(z.string()),
});
export const GenericError = z.object({
  error: z.string(),
});
