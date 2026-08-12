import type { WizardCatalogItem } from '../api/wizard';

export type WizardDefaults = {
  standortId: string;
  herkunftsartId: string;
  epocheIds: number[];
};

export function flattenEpochs(items: WizardCatalogItem[], prefix = ''): Array<WizardCatalogItem & { label: string }> {
  return items.flatMap((item) => {
    const label = prefix ? `${prefix} › ${item.bezeichnung}` : item.bezeichnung;
    return [{ ...item, label }, ...flattenEpochs(item.children ?? [], label)];
  });
}

export function effectiveDetailType(items: WizardCatalogItem[], selectedId: string): WizardCatalogItem | null {
  if (items.length === 1) return items[0];
  return items.find((item) => item.id === Number(selectedId)) ?? null;
}

export function readWizardDefaults(storage: Pick<Storage, 'getItem'>): WizardDefaults {
  try {
    const parsed = JSON.parse(storage.getItem('v2_wizard_defaults') ?? '{}') as Partial<WizardDefaults>;
    return {
      standortId: typeof parsed.standortId === 'string' ? parsed.standortId : '',
      herkunftsartId: typeof parsed.herkunftsartId === 'string' ? parsed.herkunftsartId : '',
      epocheIds: Array.isArray(parsed.epocheIds) ? parsed.epocheIds.filter(Number.isInteger) : [],
    };
  } catch {
    return { standortId: '', herkunftsartId: '', epocheIds: [] };
  }
}
