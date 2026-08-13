import type { WizardCatalogItem } from '../api/wizard';

export function flattenEpochs(items: WizardCatalogItem[], prefix = ''): Array<WizardCatalogItem & { label: string }> {
  return items.flatMap((item) => {
    const label = prefix ? `${prefix} › ${item.bezeichnung}` : item.bezeichnung;
    return [{ ...item, label }, ...flattenEpochs(item.children ?? [], label)];
  });
}

/**
 * Der tatsaechlich wirksame Detailtyp.
 *
 * Eine getroffene Auswahl hat immer Vorrang. Die Abkuerzung "genau ein
 * Eintrag, also der" greift nur, solange nichts gewaehlt ist - beim Bearbeiten
 * ist der gespeicherte Detailtyp gesetzt, und den darf eine zufaellig
 * einelementige Liste nicht ueberstimmen. Sonst zeigte die Maske die Felder
 * eines fremden Detailtyps, und der Server wiese sie mit einem
 * unerklaerlichen Fehler zurueck.
 */
export function effectiveDetailType(items: WizardCatalogItem[], selectedId: string): WizardCatalogItem | null {
  const gewaehlt = items.find((item) => item.id === Number(selectedId));
  if (gewaehlt) return gewaehlt;
  if (selectedId === '' && items.length === 1) return items[0];
  return null;
}
