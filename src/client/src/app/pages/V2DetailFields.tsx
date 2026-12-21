import { CatalogField } from './CatalogField';
import { Alert, Checkbox, FormControlLabel, MenuItem, Stack, TextField } from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import type { Dispatch, SetStateAction } from 'react';

import {
  listAktenplan,
  listWizardCatalog,
  listWizardChildren,
  type WizardCatalogItem,
} from '../api/wizard';
import { type BooleanChoice, type V2DetailState } from './v2DetailForm';
import { CATALOG_STALE_TIME } from '../api/catalogs';

type Props = {
  isAdmin?: boolean;
  detailType: WizardCatalogItem;
  value: V2DetailState;
  onChange: Dispatch<SetStateAction<V2DetailState>>;
};

function BooleanSelect({ label, value, required = false, onChange }: {
  label: string;
  value: BooleanChoice;
  required?: boolean;
  onChange: (value: BooleanChoice) => void;
}) {
  return (
    <TextField select label={label} value={value} required={required} onChange={(event) => onChange(event.target.value as BooleanChoice)}>
      {!required && <MenuItem value="">Nicht angegeben</MenuItem>}
      <MenuItem value="true">Ja</MenuItem>
      <MenuItem value="false">Nein</MenuItem>
    </TextField>
  );
}

function useDetailCatalog(resource: string, enabled: boolean) {
  return useQuery({
    queryKey: ['wizard-detail-catalog', resource],
    queryFn: () => listWizardCatalog(resource),
    staleTime: CATALOG_STALE_TIME,
    enabled,
  });
}

export function V2DetailFields({ isAdmin, detailType, value, onChange }: Props) {
  const code = detailType.code;
  const usesRanks = ['dt_uniform', 'dt_kopfbedeckung', 'dt_dienstgradabzeichen'].includes(code);

  const abzeichenarten = useDetailCatalog('abzeichenarten', code === 'dt_abzeichen');
  const abzeichenmaterialien = useDetailCatalog('abzeichenmaterialien', code === 'dt_abzeichen');
  const traeger = useDetailCatalog('abzeichentraeger', code === 'dt_dienstgradabzeichen');
  const verwendungsgruppen = useDetailCatalog('verwendungsgruppen', usesRanks);
  const ausruestungsarten = useDetailCatalog('ausruestungsarten', code === 'dt_ausruestung');
  const taschenarten = useDetailCatalog('taschenarten', code === 'dt_ausruestung');
  const waffenarten = useDetailCatalog('waffenarten', code === 'dt_bewaffnung');
  const inventararten = useDetailCatalog('inventararten', code === 'dt_inventar');
  const sachzuordnungen = useDetailCatalog('sachzuordnungen', code === 'dt_buch' || code === 'dt_zeitung');
  const dienststellen = useDetailCatalog('dienststellen', code === 'dt_chronik');
  const darstellungen = useDetailCatalog('darstellungen', code === 'dt_foto');
  const datentraegerarten = useDetailCatalog('datentraegerarten', code === 'dt_datentraeger');
  const uniformarten = useQuery({
    queryKey: ['wizard-detail-catalog', 'uniformarten', detailType.id],
    queryFn: () => listWizardCatalog(`uniformarten?detailtyp_id=${detailType.id}`),
    staleTime: CATALOG_STALE_TIME,
    enabled: ['dt_uniform', 'dt_kopfbedeckung', 'dt_uniformzubehoer'].includes(code),
  });
  const dienstgrade = useQuery({
    queryKey: ['wizard-detail-catalog', 'dienstgrade', value.verwendungsgruppeIds],
    queryFn: async () => {
      const groups = await Promise.all(value.verwendungsgruppeIds.map(
        (id) => listWizardChildren('verwendungsgruppen', id, 'dienstgrade'),
      ));
      return [...new Map(groups.flat().map((item) => [item.id, item])).values()];
    },
    staleTime: CATALOG_STALE_TIME,
    enabled: usesRanks && value.verwendungsgruppeIds.length > 0,
  });
  const aktenplan = useQuery({
    queryKey: ['wizard-detail-catalog', 'aktenplan'],
    queryFn: listAktenplan,
    staleTime: CATALOG_STALE_TIME,
    enabled: code === 'dt_akte',
  });

  const rankFields = (
    <>
      <CatalogField
        label="Verwendungsgruppe"
        value={value.verwendungsgruppeIds}
        items={verwendungsgruppen.data}
        multiple
        required={code === 'dt_dienstgradabzeichen'}
        onChange={(ids) => onChange((current) => ({ ...current, verwendungsgruppeIds: ids, dienstgradIds: [] }))}
      />
      <CatalogField
        label="Dienstgrad"
        value={value.dienstgradIds}
        items={dienstgrade.data}
        multiple
        required={code === 'dt_dienstgradabzeichen'}
        disabled={value.verwendungsgruppeIds.length === 0}
        onChange={(ids) => onChange((current) => ({ ...current, dienstgradIds: ids }))}
      />
    </>
  );

  switch (code) {
    case 'dt_abzeichen': {
      const selectedKind = abzeichenarten.data?.find((item) => item.id === Number(value.abzeichenartId));
      return (
        <Stack spacing={2}>
          <CatalogField label="Art des Abzeichens" value={value.abzeichenartId} items={abzeichenarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="abzeichenarten" required onChange={(id) => onChange((current) => ({ ...current, abzeichenartId: id, materialId: '' }))} />
          {selectedKind?.code === 'ab_funktionsabzeichen' && <CatalogField label="Material" value={value.materialId} items={abzeichenmaterialien.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="abzeichenmaterialien" onChange={(id) => onChange((current) => ({ ...current, materialId: id }))} />}
          <BooleanSelect label="Etui vorhanden" value={value.hatEtui} onChange={(choice) => onChange((current) => ({ ...current, hatEtui: choice }))} />
          <BooleanSelect label="Urkunde vorhanden" value={value.hatUrkunde} onChange={(choice) => onChange((current) => ({ ...current, hatUrkunde: choice }))} />
        </Stack>
      );
    }
    case 'dt_uniform':
    case 'dt_kopfbedeckung':
      return (
        <Stack spacing={2}>
          <CatalogField label="Art" value={value.uniformartId} items={uniformarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="uniformarten" parent={detailType} required onChange={(id) => onChange((current) => ({ ...current, uniformartId: id }))} />
          {rankFields}
        </Stack>
      );
    case 'dt_uniformzubehoer':
      return <CatalogField label="Art des Zubehörs" value={value.uniformartId} items={uniformarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="uniformarten" parent={detailType} required onChange={(id) => onChange((current) => ({ ...current, uniformartId: id }))} />;
    case 'dt_dienstgradabzeichen':
      return (
        <Stack spacing={2}>
          <CatalogField label="Träger" value={value.traegerId} items={traeger.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="abzeichentraeger" required onChange={(id) => onChange((current) => ({ ...current, traegerId: id }))} />
          <FormControlLabel control={<Checkbox checked={value.istPaar} onChange={(event) => onChange((current) => ({ ...current, istPaar: event.target.checked, seite: '' }))} />} label="Paar" />
          {!value.istPaar && (
            <TextField select label="Seite" value={value.seite} required onChange={(event) => onChange((current) => ({ ...current, seite: event.target.value as V2DetailState['seite'] }))}>
              <MenuItem value="links">Links</MenuItem><MenuItem value="rechts">Rechts</MenuItem>
            </TextField>
          )}
          {rankFields}
        </Stack>
      );
    case 'dt_ausruestung': {
      const needsBagSubtype = (ausruestungsarten.data ?? []).some(
        (item) => value.ausruestungsartIds.includes(item.id) && Boolean(item.hat_unterart),
      );
      return (
        <Stack spacing={2}>
          <CatalogField label="Ausrüstungsarten" value={value.ausruestungsartIds} items={ausruestungsarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="ausruestungsarten" multiple required onChange={(nextIds, added) => {
            const nextNeedsBagSubtype = Boolean(added?.hat_unterart) || (ausruestungsarten.data ?? []).some(
              (item) => nextIds.includes(item.id) && Boolean(item.hat_unterart),
            );
            onChange((current) => ({
              ...current,
              ausruestungsartIds: nextIds,
              taschenUnterartAktiv: nextNeedsBagSubtype,
              taschenartId: nextNeedsBagSubtype ? current.taschenartId : '',
            }));
          }} />
          {needsBagSubtype && <CatalogField label="Taschenart" value={value.taschenartId} items={taschenarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="taschenarten" required onChange={(id) => onChange((current) => ({ ...current, taschenartId: id }))} />}
        </Stack>
      );
    }
    case 'dt_bewaffnung':
      return <CatalogField label="Art der Waffe" value={value.waffenartId} items={waffenarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="waffenarten" required onChange={(id) => onChange((current) => ({ ...current, waffenartId: id }))} />;
    case 'dt_inventar':
      return <CatalogField label="Art des Inventars" value={value.inventarartId} items={inventararten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="inventararten" required onChange={(id) => onChange((current) => ({ ...current, inventarartId: id }))} />;
    case 'dt_buch':
      return (
        <Stack spacing={2}>
          <TextField label="Titel des Buchs" value={value.werktitel} required onChange={(event) => onChange((current) => ({ ...current, werktitel: event.target.value }))} />
          <TextField label="Autor" value={value.autor} onChange={(event) => onChange((current) => ({ ...current, autor: event.target.value }))} />
          <TextField label="Erscheinungsjahr" type="number" value={value.erscheinungsjahr} inputProps={{ min: 1500, max: 2200 }} onChange={(event) => onChange((current) => ({ ...current, erscheinungsjahr: event.target.value }))} />
          <TextField label="Auflage" value={value.auflage} onChange={(event) => onChange((current) => ({ ...current, auflage: event.target.value }))} />
          <CatalogField label="Sachzuordnung" value={value.sachzuordnungId} items={sachzuordnungen.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="sachzuordnungen" onChange={(id) => onChange((current) => ({ ...current, sachzuordnungId: id }))} />
        </Stack>
      );
    case 'dt_zeitung':
      return (
        <Stack spacing={2}>
          <TextField label="Erscheinungsjahr" type="number" value={value.erscheinungsjahr} required inputProps={{ min: 1500, max: 2200 }} onChange={(event) => onChange((current) => ({ ...current, erscheinungsjahr: event.target.value }))} />
          <TextField label="Nummer/Monat" value={value.ausgabeNrMonat} onChange={(event) => onChange((current) => ({ ...current, ausgabeNrMonat: event.target.value }))} />
          <BooleanSelect label="Gebunden" value={value.istGebunden} onChange={(choice) => onChange((current) => ({ ...current, istGebunden: choice }))} />
          <CatalogField label="Sachzuordnung" value={value.sachzuordnungId} items={sachzuordnungen.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="sachzuordnungen" onChange={(id) => onChange((current) => ({ ...current, sachzuordnungId: id }))} />
        </Stack>
      );
    case 'dt_chronik':
      return (
        <Stack spacing={2}>
          <CatalogField label="Dienststelle" value={value.dienststelleId} items={dienststellen.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="dienststellen" required onChange={(id) => onChange((current) => ({ ...current, dienststelleId: id }))} />
          <TextField label="Band" value={value.band} onChange={(event) => onChange((current) => ({ ...current, band: event.target.value }))} />
          <TextField label="Enthaltene Beilagen" value={value.enthalteneBeilagen} onChange={(event) => onChange((current) => ({ ...current, enthalteneBeilagen: event.target.value }))} />
          <BooleanSelect label="Original" value={value.istOriginal} onChange={(choice) => onChange((current) => ({ ...current, istOriginal: choice }))} />
        </Stack>
      );
    case 'dt_akte':
      return (
        <Stack spacing={2}>
          <TextField select label="Aktenplan" value={value.aktenzahl} onChange={(event) => onChange((current) => ({ ...current, aktenzahl: event.target.value }))}>
            <MenuItem value="">Kein Aktenplan gewählt</MenuItem>
            {(aktenplan.data ?? []).map((item) => <MenuItem key={item.aktenzahl} value={item.aktenzahl}>{item.aktenzahl} · {item.titel}</MenuItem>)}
          </TextField>
          <TextField label="Aktennummer" value={value.aktennummer} helperText="Aktenplan oder Aktennummer muss angegeben sein." onChange={(event) => onChange((current) => ({ ...current, aktennummer: event.target.value }))} />
        </Stack>
      );
    case 'dt_foto':
      return (
        <Stack spacing={2}>
          <BooleanSelect label="Farbfoto" value={value.istFarbe} required onChange={(choice) => onChange((current) => ({ ...current, istFarbe: choice }))} />
          <CatalogField label="Darstellungen" value={value.darstellungIds} items={darstellungen.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="darstellungen" multiple onChange={(ids) => onChange((current) => ({ ...current, darstellungIds: ids }))} />
        </Stack>
      );
    case 'dt_karte':
      return <BooleanSelect label="Farbkarte" value={value.istFarbe} required onChange={(choice) => onChange((current) => ({ ...current, istFarbe: choice }))} />;
    case 'dt_datentraeger':
      return <CatalogField label="Art des Datenträgers" value={value.datentraegerartId} items={datentraegerarten.data} isAdmin={isAdmin} scope="wizard-detail-catalog" resource="datentraegerarten" required onChange={(id) => onChange((current) => ({ ...current, datentraegerartId: id }))} />;
    case 'dt_fahrzeug':
      return <Alert severity="info">Fahrzeuge haben keine Detailtabelle. Modell oder interne Anmerkung wird im nächsten Schritt erfasst.</Alert>;
    case 'dt_papier_sonstiges':
    case 'dt_sonstiges':
      return <Alert severity="info">Dieser Typ hat keine Detailtabelle. Die verpflichtende Beschreibung wird im Feld „Interne Anmerkung“ im nächsten Schritt erfasst.</Alert>;
    default:
      return <Alert severity="error">Für diesen Detailtyp ist keine Maske definiert.</Alert>;
  }
}
