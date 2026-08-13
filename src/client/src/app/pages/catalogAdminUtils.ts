import type { CatalogItem } from '../api/catalogs';

export type CatalogResource = {
  key: string;
  label: string;
  parentResource?: string;
  parentLabel?: string;
  parentRequired?: boolean;
};

export const CATALOG_RESOURCES: CatalogResource[] = [
  { key: 'zuordnungen', label: 'Zuordnungen' },
  { key: 'epochen', label: 'Epochen', parentResource: 'epochen', parentLabel: 'Übergeordnete Epoche' },
  { key: 'standorte', label: 'Standorte' },
  { key: 'raeume', label: 'Räume', parentResource: 'standorte', parentLabel: 'Standort', parentRequired: true },
  { key: 'ablagen', label: 'Ablagen', parentResource: 'raeume', parentLabel: 'Raum', parentRequired: true },
  { key: 'verfuegbarkeiten', label: 'Verfügbarkeiten' },
  { key: 'herkunftsarten', label: 'Herkunftsarten' },
  { key: 'zustaende', label: 'Zustände' },
  { key: 'zustandsanmerkungen', label: 'Zustandsanmerkungen' },
  { key: 'schaetzer', label: 'Schätzer' },
  { key: 'verwendungsgruppen', label: 'Verwendungsgruppen' },
  { key: 'dienstgrade', label: 'Dienstgrade' },
  { key: 'abzeichenarten', label: 'Abzeichenarten' },
  { key: 'abzeichenmaterialien', label: 'Abzeichenmaterialien' },
  { key: 'uniformarten', label: 'Uniformarten', parentResource: 'detailtypen', parentLabel: 'Detailtyp', parentRequired: true },
  { key: 'abzeichentraeger', label: 'Abzeichenträger' },
  { key: 'ausruestungsarten', label: 'Ausrüstungsarten' },
  { key: 'taschenarten', label: 'Taschenarten' },
  { key: 'waffenarten', label: 'Waffenarten' },
  { key: 'inventararten', label: 'Inventararten' },
  { key: 'sachzuordnungen', label: 'Sachzuordnungen' },
  { key: 'dienststellen', label: 'Dienststellen' },
  { key: 'darstellungen', label: 'Darstellungen' },
  { key: 'datentraegerarten', label: 'Datenträgerarten' },
];

export function mergeTargets(items: CatalogItem[], source: CatalogItem): CatalogItem[] {
  return items.filter((item) => item.id !== source.id && item.active && (item.parent_id ?? null) === (source.parent_id ?? null));
}
