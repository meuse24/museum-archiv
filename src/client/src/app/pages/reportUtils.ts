const euro = new Intl.NumberFormat('de-AT', { style: 'currency', currency: 'EUR' });

export function formatEuro(value: number): string {
  return Number.isFinite(value) ? euro.format(value) : '—';
}

/**
 * Die Prüfzweige aus v_exponat_konsistenz sind technische Bezeichner. Für den
 * Museumsleiter übersetzt diese Tabelle sie in einen Satz, der sagt, was zu tun
 * ist. Unbekannte Zweige fallen bewusst auf den Rohwert zurück, damit ein neu
 * ergänzter Zweig sichtbar bleibt statt zu verschwinden.
 */
const checkLabels: Record<string, string> = {
  zuordnung_passt_nicht_zum_detailtyp: 'Gruppe und Detailtyp passen nicht zusammen',
  raum_gehoert_nicht_zum_standort: 'Der Raum liegt in einem anderen Gebäude',
  ablage_gehoert_nicht_zum_raum: 'Der Kasten steht in einem anderen Raum',
  standortkaskade_unvollstaendig: 'Standortangabe unvollständig (Raum ohne Gebäude oder Kasten ohne Raum)',
  detailzeile_fehlt: 'Die Detaildaten fehlen',
  detailzeile_in_falscher_tabelle: 'Die Detaildaten gehören zu einem anderen Detailtyp',
  mehrere_detailzeilen: 'Es gibt Detaildaten aus mehreren Detailtypen',
  uniformart_passt_nicht_zum_detailtyp: 'Die Uniformart gehört zu einem anderen Detailtyp',
  taschenart_ohne_auswahl_taschen: 'Taschenart gesetzt, obwohl keine Ausrüstungsart mit Unterart gewählt ist',
  material_ohne_funktionsabzeichen: 'Material gesetzt, obwohl es kein Funktionsabzeichen ist',
  dienstgrad_passt_nicht_zur_verwendungsgruppe: 'Der Dienstgrad passt zu keiner gewählten Verwendungsgruppe',
  referenzierter_katalogwert_inaktiv: 'Ein verwendeter Katalogwert ist stillgelegt',
};

export function checkLabel(check: string): string {
  return checkLabels[check] ?? check;
}
