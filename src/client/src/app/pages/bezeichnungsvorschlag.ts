import type { BooleanChoice } from './v2DetailForm';

/**
 * Bausteine für einen Bezeichnungsvorschlag, bereits zu Text aufgelöst.
 * Die Oberfläche hält nur IDs; das Auflösen übernimmt useBezeichnungsQuellen.
 */
export type BezeichnungsQuellen = {
  abzeichenart?: string;
  material?: string;
  uniformart?: string;
  dienstgrade?: string[];
  traeger?: string;
  ausruestungsarten?: string[];
  taschenart?: string;
  waffenart?: string;
  inventarart?: string;
  werktitel?: string;
  autor?: string;
  erscheinungsjahr?: string;
  ausgabeNrMonat?: string;
  sachzuordnung?: string;
  dienststelle?: string;
  band?: string;
  aktenTitel?: string;
  aktennummer?: string;
  darstellungen?: string[];
  datentraegerart?: string;
  istFarbe?: BooleanChoice;
  epochen?: string[];
  modell?: string;
  anmerkung?: string;
};

/** Datenbankgrenze von exponat.bezeichnung. */
const MAX_LAENGE = 255;

function sauber(value: string | undefined): string {
  return (value ?? '').trim();
}

/** Verbindet die belegten Bausteine, ohne leere Kommas zu hinterlassen. */
function verbinde(teile: (string | undefined)[]): string {
  return teile.map(sauber).filter((teil) => teil !== '').join(', ');
}

/** Erste Epoche genügt: mehr macht den Namen länger, nicht genauer. */
function ersteEpoche(quellen: BezeichnungsQuellen): string | undefined {
  return quellen.epochen?.find((epoche) => sauber(epoche) !== '');
}

function farbHinweis(istFarbe: BooleanChoice | undefined): string | undefined {
  if (istFarbe === 'true') return 'Farbe';
  if (istFarbe === 'false') return 'SW';
  return undefined;
}

/**
 * Notnagel für Detailtypen ohne Fachfelder: der Anfang der internen
 * Anmerkung. Bricht am Satzende ab, sonst nach 60 Zeichen am Wortende.
 */
function anmerkungsAnfang(anmerkung: string | undefined): string | undefined {
  const text = sauber(anmerkung);
  if (text === '') return undefined;
  const satz = text.split(/[.!?\n]/, 1)[0].trim();
  if (satz !== '' && satz.length <= 60) return satz;
  const kurz = (satz || text).slice(0, 60);
  const grenze = kurz.lastIndexOf(' ');
  return (grenze > 20 ? kurz.slice(0, grenze) : kurz).trim();
}

/**
 * Baut aus den Fachfeldern einen Vorschlag für die Bezeichnung.
 *
 * Bewusst je Detailtyp eine eigene Vorlage: Was ein Objekt IST, steht in
 * seinen Detailfeldern. Eine allgemeine Vorlage aus Modell, Epoche und
 * Herkunft ergäbe "Sommer 1985, 1945–2005, Schenkung" - das ist kein Name.
 *
 * Der Rückgabewert ist eine Kopie, keine Verknüpfung: Wird ein Quellfeld
 * später korrigiert, bleibt die gespeicherte Bezeichnung stehen. Deshalb
 * steht der Knopf auch in der Bearbeitungsmaske.
 *
 * @returns Vorschlag oder '' wenn die Quellen nichts hergeben.
 */
export function buildBezeichnungsvorschlag(code: string, quellen: BezeichnungsQuellen): string {
  const epoche = ersteEpoche(quellen);
  let vorschlag = '';

  switch (code) {
    case 'dt_abzeichen':
      vorschlag = verbinde([quellen.abzeichenart, quellen.material]);
      break;
    case 'dt_uniform':
    case 'dt_kopfbedeckung':
      vorschlag = verbinde([quellen.uniformart, quellen.dienstgrade?.join('/'), epoche]);
      break;
    case 'dt_uniformzubehoer':
      vorschlag = verbinde([quellen.uniformart, epoche]);
      break;
    case 'dt_dienstgradabzeichen':
      vorschlag = verbinde([quellen.dienstgrade?.join('/'), quellen.traeger]);
      break;
    case 'dt_ausruestung':
      vorschlag = verbinde([quellen.ausruestungsarten?.join('/'), quellen.taschenart, quellen.modell]);
      break;
    case 'dt_bewaffnung':
      vorschlag = verbinde([quellen.waffenart, quellen.modell]);
      break;
    case 'dt_inventar':
      vorschlag = verbinde([quellen.inventarart, quellen.modell]);
      break;
    case 'dt_buch': {
      // Abweichende Form: ein Buch nennt man "Titel — Autor (Jahr)".
      const titel = sauber(quellen.werktitel);
      const autor = sauber(quellen.autor);
      const jahr = sauber(quellen.erscheinungsjahr);
      vorschlag = titel;
      if (titel !== '' && autor !== '') vorschlag += ` — ${autor}`;
      if (titel === '' && autor !== '') vorschlag = autor;
      if (jahr !== '' && vorschlag !== '') vorschlag += ` (${jahr})`;
      break;
    }
    case 'dt_zeitung':
      vorschlag = verbinde([
        quellen.sachzuordnung,
        sauber(quellen.ausgabeNrMonat) === '' ? undefined : `Ausgabe ${sauber(quellen.ausgabeNrMonat)}`,
        quellen.erscheinungsjahr,
      ]);
      break;
    case 'dt_chronik':
      vorschlag = verbinde([
        quellen.dienststelle,
        sauber(quellen.band) === '' ? undefined : `Band ${sauber(quellen.band)}`,
      ]);
      break;
    case 'dt_akte':
      vorschlag = verbinde([quellen.aktenTitel, quellen.aktennummer]);
      break;
    case 'dt_foto':
      vorschlag = verbinde([quellen.darstellungen?.join('/'), epoche, farbHinweis(quellen.istFarbe)]);
      break;
    case 'dt_karte':
      // Karten/Pläne haben als einziges Fachfeld Farbe/SW - der Name muss
      // aus den Grunddaten kommen.
      vorschlag = verbinde([quellen.modell, epoche, farbHinweis(quellen.istFarbe)]);
      break;
    case 'dt_datentraeger':
      vorschlag = verbinde([quellen.datentraegerart, quellen.modell]);
      break;
    case 'dt_fahrzeug':
    case 'dt_papier_sonstiges':
    case 'dt_sonstiges':
      vorschlag = verbinde([quellen.modell]) || sauber(anmerkungsAnfang(quellen.anmerkung));
      break;
    default:
      vorschlag = '';
  }

  return vorschlag.trim().slice(0, MAX_LAENGE).trim();
}
