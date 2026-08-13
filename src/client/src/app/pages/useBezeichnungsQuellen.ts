import { useQuery } from '@tanstack/react-query';

import { CATALOG_STALE_TIME } from '../api/catalogs';
import { listAktenplan, listWizardCatalog, listWizardChildren, type WizardCatalogItem } from '../api/wizard';
import type { BezeichnungsQuellen } from './bezeichnungsvorschlag';
import type { V2DetailState } from './v2DetailForm';

/**
 * Beide Seiten werden zu Text normalisiert: Die Auswahlfelder liefern je nach
 * Bedienung eine Zahl oder eine Zeichenkette zurueck, obwohl der Formularstand
 * sie als string fuehrt. Ein strenger Vergleich waere deshalb lueckenhaft.
 */
function bezeichnungVon(items: WizardCatalogItem[] | undefined, id: string | number): string | undefined {
  const gesucht = String(id ?? '');
  if (gesucht === '') return undefined;
  return items?.find((item) => String(item.id) === gesucht)?.bezeichnung;
}

function bezeichnungenVon(items: WizardCatalogItem[] | undefined, ids: (string | number)[]): string[] {
  return ids
    .map((id) => items?.find((item) => String(item.id) === String(id))?.bezeichnung)
    .filter((wert): wert is string => typeof wert === 'string' && wert !== '');
}

function useDetailCatalog(resource: string, enabled: boolean) {
  return useQuery({
    queryKey: ['wizard-detail-catalog', resource],
    queryFn: () => listWizardCatalog(resource),
    staleTime: CATALOG_STALE_TIME,
    enabled,
  });
}

/**
 * Löst die im Formular gehaltenen IDs zu Beschriftungen auf.
 *
 * Verwendet bewusst dieselben Query-Schlüssel wie V2DetailFields: React Query
 * bedient beide aus demselben Eintrag, es entsteht also kein zusätzlicher
 * Netzverkehr. Geladen wird nur, was der jeweilige Detailtyp braucht.
 */
export function useBezeichnungsQuellen(
  detailType: WizardCatalogItem | null,
  detail: V2DetailState,
  grunddaten: { modell: string; anmerkung: string; epochen: string[] },
): BezeichnungsQuellen {
  const code = detailType?.code ?? '';
  const usesRanks = ['dt_uniform', 'dt_kopfbedeckung', 'dt_dienstgradabzeichen'].includes(code);

  const abzeichenarten = useDetailCatalog('abzeichenarten', code === 'dt_abzeichen');
  const abzeichenmaterialien = useDetailCatalog('abzeichenmaterialien', code === 'dt_abzeichen');
  const traeger = useDetailCatalog('abzeichentraeger', code === 'dt_dienstgradabzeichen');
  const ausruestungsarten = useDetailCatalog('ausruestungsarten', code === 'dt_ausruestung');
  const taschenarten = useDetailCatalog('taschenarten', code === 'dt_ausruestung');
  const waffenarten = useDetailCatalog('waffenarten', code === 'dt_bewaffnung');
  const inventararten = useDetailCatalog('inventararten', code === 'dt_inventar');
  const sachzuordnungen = useDetailCatalog('sachzuordnungen', code === 'dt_buch' || code === 'dt_zeitung');
  const dienststellen = useDetailCatalog('dienststellen', code === 'dt_chronik');
  const darstellungen = useDetailCatalog('darstellungen', code === 'dt_foto');
  const datentraegerarten = useDetailCatalog('datentraegerarten', code === 'dt_datentraeger');
  const uniformarten = useQuery({
    queryKey: ['wizard-detail-catalog', 'uniformarten', detailType?.id],
    queryFn: () => listWizardCatalog(`uniformarten?detailtyp_id=${detailType?.id}`),
    staleTime: CATALOG_STALE_TIME,
    enabled: detailType !== null && ['dt_uniform', 'dt_kopfbedeckung', 'dt_uniformzubehoer'].includes(code),
  });
  const dienstgrade = useQuery({
    queryKey: ['wizard-detail-catalog', 'dienstgrade', detail.verwendungsgruppeIds],
    queryFn: async () => {
      const gruppen = await Promise.all(detail.verwendungsgruppeIds.map(
        (id) => listWizardChildren('verwendungsgruppen', id, 'dienstgrade'),
      ));
      return [...new Map(gruppen.flat().map((item) => [item.id, item])).values()];
    },
    staleTime: CATALOG_STALE_TIME,
    enabled: usesRanks && detail.verwendungsgruppeIds.length > 0,
  });
  const aktenplan = useQuery({
    queryKey: ['wizard-detail-catalog', 'aktenplan'],
    queryFn: listAktenplan,
    staleTime: CATALOG_STALE_TIME,
    enabled: code === 'dt_akte',
  });

  const akte = aktenplan.data?.find(
    (eintrag) => String(eintrag.aktenzahl) === String(detail.aktenzahl ?? ''),
  );

  return {
    abzeichenart: bezeichnungVon(abzeichenarten.data, detail.abzeichenartId),
    material: bezeichnungVon(abzeichenmaterialien.data, detail.materialId),
    uniformart: bezeichnungVon(uniformarten.data, detail.uniformartId),
    dienstgrade: bezeichnungenVon(dienstgrade.data, detail.dienstgradIds),
    traeger: bezeichnungVon(traeger.data, detail.traegerId),
    ausruestungsarten: bezeichnungenVon(ausruestungsarten.data, detail.ausruestungsartIds),
    taschenart: bezeichnungVon(taschenarten.data, detail.taschenartId),
    waffenart: bezeichnungVon(waffenarten.data, detail.waffenartId),
    inventarart: bezeichnungVon(inventararten.data, detail.inventarartId),
    werktitel: detail.werktitel,
    autor: detail.autor,
    erscheinungsjahr: detail.erscheinungsjahr,
    ausgabeNrMonat: detail.ausgabeNrMonat,
    sachzuordnung: bezeichnungVon(sachzuordnungen.data, detail.sachzuordnungId),
    dienststelle: bezeichnungVon(dienststellen.data, detail.dienststelleId),
    band: detail.band,
    aktenTitel: akte?.titel,
    aktennummer: detail.aktennummer,
    darstellungen: bezeichnungenVon(darstellungen.data, detail.darstellungIds),
    datentraegerart: bezeichnungVon(datentraegerarten.data, detail.datentraegerartId),
    istFarbe: detail.istFarbe,
    epochen: grunddaten.epochen,
    modell: grunddaten.modell,
    anmerkung: grunddaten.anmerkung,
  };
}
