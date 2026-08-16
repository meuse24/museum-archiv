import { Alert, Checkbox, FormControlLabel, MenuItem, Stack, TextField } from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import type { Dispatch, SetStateAction } from 'react';

import {
  listAktenplan,
  listWizardCatalog,
  listWizardChildren,
  type WizardCatalogItem,
} from '../api/wizard';
import { MultiSelectField } from '../components/MultiSelectField';
import { MEHRFACHAUSWAHL_HINWEIS, type BooleanChoice, type V2DetailState } from './v2DetailForm';
import { CATALOG_STALE_TIME } from '../api/catalogs';

type Props = {
  detailType: WizardCatalogItem;
  value: V2DetailState;
  onChange: Dispatch<SetStateAction<V2DetailState>>;
};

function selectedIds(value: unknown): number[] {
  return (Array.isArray(value) ? value : [value]).map(Number).filter(Number.isInteger);
}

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

function CatalogSelect({ label, value, items, required = false, multiple = false, disabled = false, onChange }: {
  label: string;
  value: string | number[];
  items: WizardCatalogItem[];
  required?: boolean;
  multiple?: boolean;
  disabled?: boolean;
  onChange: (value: string | number[]) => void;
}) {
  if (multiple) {
    return (
      <MultiSelectField
        label={label}
        value={value as number[]}
        required={required}
        disabled={disabled}
        helperText={MEHRFACHAUSWAHL_HINWEIS}
        onChange={(selected) => onChange(selectedIds(selected))}
      >
        {items.map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
      </MultiSelectField>
    );
  }
  return (
    <TextField
      select
      label={label}
      value={value}
      required={required}
      disabled={disabled}
      onChange={(event) => onChange(event.target.value)}
    >
      {!required && <MenuItem value="">Nicht angegeben</MenuItem>}
      {items.map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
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

export function V2DetailFields({ detailType, value, onChange }: Props) {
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
      <CatalogSelect
        label="Verwendungsgruppe"
        value={value.verwendungsgruppeIds}
        items={verwendungsgruppen.data ?? []}
        multiple
        required={code === 'dt_dienstgradabzeichen'}
        onChange={(ids) => onChange((current) => ({ ...current, verwendungsgruppeIds: ids as number[], dienstgradIds: [] }))}
      />
      <CatalogSelect
        label="Dienstgrad"
        value={value.dienstgradIds}
        items={dienstgrade.data ?? []}
        multiple
        required={code === 'dt_dienstgradabzeichen'}
        disabled={value.verwendungsgruppeIds.length === 0}
        onChange={(ids) => onChange((current) => ({ ...current, dienstgradIds: ids as number[] }))}
      />
    </>
  );

  switch (code) {
    case 'dt_abzeichen': {
      const selectedKind = abzeichenarten.data?.find((item) => item.id === Number(value.abzeichenartId));
      return (
        <Stack spacing={2}>
          <CatalogSelect label="Art des Abzeichens" value={value.abzeichenartId} items={abzeichenarten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, abzeichenartId: id as string, materialId: '' }))} />
          {selectedKind?.code === 'ab_funktionsabzeichen' && <CatalogSelect label="Material" value={value.materialId} items={abzeichenmaterialien.data ?? []} onChange={(id) => onChange((current) => ({ ...current, materialId: id as string }))} />}
          <BooleanSelect label="Etui vorhanden" value={value.hatEtui} onChange={(choice) => onChange((current) => ({ ...current, hatEtui: choice }))} />
          <BooleanSelect label="Urkunde vorhanden" value={value.hatUrkunde} onChange={(choice) => onChange((current) => ({ ...current, hatUrkunde: choice }))} />
        </Stack>
      );
    }
    case 'dt_uniform':
    case 'dt_kopfbedeckung':
      return (
        <Stack spacing={2}>
          <CatalogSelect label="Art" value={value.uniformartId} items={uniformarten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, uniformartId: id as string }))} />
          {rankFields}
        </Stack>
      );
    case 'dt_uniformzubehoer':
      return <CatalogSelect label="Art des Zubehörs" value={value.uniformartId} items={uniformarten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, uniformartId: id as string }))} />;
    case 'dt_dienstgradabzeichen':
      return (
        <Stack spacing={2}>
          <CatalogSelect label="Träger" value={value.traegerId} items={traeger.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, traegerId: id as string }))} />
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
          <CatalogSelect label="Ausrüstungsarten" value={value.ausruestungsartIds} items={ausruestungsarten.data ?? []} multiple required onChange={(ids) => {
            const nextIds = ids as number[];
            const nextNeedsBagSubtype = (ausruestungsarten.data ?? []).some(
              (item) => nextIds.includes(item.id) && Boolean(item.hat_unterart),
            );
            onChange((current) => ({
              ...current,
              ausruestungsartIds: nextIds,
              taschenUnterartAktiv: nextNeedsBagSubtype,
              taschenartId: nextNeedsBagSubtype ? current.taschenartId : '',
            }));
          }} />
          {needsBagSubtype && <CatalogSelect label="Taschenart" value={value.taschenartId} items={taschenarten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, taschenartId: id as string }))} />}
        </Stack>
      );
    }
    case 'dt_bewaffnung':
      return <CatalogSelect label="Art der Waffe" value={value.waffenartId} items={waffenarten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, waffenartId: id as string }))} />;
    case 'dt_inventar':
      return <CatalogSelect label="Art des Inventars" value={value.inventarartId} items={inventararten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, inventarartId: id as string }))} />;
    case 'dt_buch':
      return (
        <Stack spacing={2}>
          <TextField label="Titel des Buchs" value={value.werktitel} required onChange={(event) => onChange((current) => ({ ...current, werktitel: event.target.value }))} />
          <TextField label="Autor" value={value.autor} onChange={(event) => onChange((current) => ({ ...current, autor: event.target.value }))} />
          <TextField label="Erscheinungsjahr" type="number" value={value.erscheinungsjahr} inputProps={{ min: 1500, max: 2200 }} onChange={(event) => onChange((current) => ({ ...current, erscheinungsjahr: event.target.value }))} />
          <TextField label="Auflage" value={value.auflage} onChange={(event) => onChange((current) => ({ ...current, auflage: event.target.value }))} />
          <CatalogSelect label="Sachzuordnung" value={value.sachzuordnungId} items={sachzuordnungen.data ?? []} onChange={(id) => onChange((current) => ({ ...current, sachzuordnungId: id as string }))} />
        </Stack>
      );
    case 'dt_zeitung':
      return (
        <Stack spacing={2}>
          <TextField label="Erscheinungsjahr" type="number" value={value.erscheinungsjahr} required inputProps={{ min: 1500, max: 2200 }} onChange={(event) => onChange((current) => ({ ...current, erscheinungsjahr: event.target.value }))} />
          <TextField label="Nummer/Monat" value={value.ausgabeNrMonat} onChange={(event) => onChange((current) => ({ ...current, ausgabeNrMonat: event.target.value }))} />
          <BooleanSelect label="Gebunden" value={value.istGebunden} onChange={(choice) => onChange((current) => ({ ...current, istGebunden: choice }))} />
          <CatalogSelect label="Sachzuordnung" value={value.sachzuordnungId} items={sachzuordnungen.data ?? []} onChange={(id) => onChange((current) => ({ ...current, sachzuordnungId: id as string }))} />
        </Stack>
      );
    case 'dt_chronik':
      return (
        <Stack spacing={2}>
          <CatalogSelect label="Dienststelle" value={value.dienststelleId} items={dienststellen.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, dienststelleId: id as string }))} />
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
          <CatalogSelect label="Darstellungen" value={value.darstellungIds} items={darstellungen.data ?? []} multiple onChange={(ids) => onChange((current) => ({ ...current, darstellungIds: ids as number[] }))} />
        </Stack>
      );
    case 'dt_karte':
      return <BooleanSelect label="Farbkarte" value={value.istFarbe} required onChange={(choice) => onChange((current) => ({ ...current, istFarbe: choice }))} />;
    case 'dt_datentraeger':
      return <CatalogSelect label="Art des Datenträgers" value={value.datentraegerartId} items={datentraegerarten.data ?? []} required onChange={(id) => onChange((current) => ({ ...current, datentraegerartId: id as string }))} />;
    case 'dt_fahrzeug':
      return <Alert severity="info">Fahrzeuge haben keine Detailtabelle. Modell oder interne Anmerkung wird im nächsten Schritt erfasst.</Alert>;
    case 'dt_papier_sonstiges':
    case 'dt_sonstiges':
      return <Alert severity="info">Dieser Typ hat keine Detailtabelle. Die verpflichtende Beschreibung wird im Feld „Interne Anmerkung“ im nächsten Schritt erfasst.</Alert>;
    default:
      return <Alert severity="error">Für diesen Detailtyp ist keine Maske definiert.</Alert>;
  }
}
