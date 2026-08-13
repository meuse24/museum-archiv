import { Box, Button, MenuItem, TextField } from '@mui/material';

import type { WizardCatalogItem } from '../../api/wizard';

export type V2ListFilterState = {
  q: string;
  exponat_id: string;
  zuordnung_id: string;
  detailtyp_id: string;
  standort_id: string;
  raum_id: string;
  ablage_id: string;
  epoche_id: string;
  zustand_id: string;
  erfassungs_status: string;
  pageSize: string;
  page: string;
  sort_by: string;
  sort_dir: string;
};

type Props = {
  filters: V2ListFilterState;
  setFilters: (updater: (current: V2ListFilterState) => V2ListFilterState) => void;
  onReset: () => void;
  zuordnungen: WizardCatalogItem[];
  detailtypen: WizardCatalogItem[];
  standorte: WizardCatalogItem[];
  raeume: WizardCatalogItem[];
  ablagen: WizardCatalogItem[];
  epochen: Array<WizardCatalogItem & { label: string }>;
  zustaende: WizardCatalogItem[];
};

const sortOptions = [
  ['id', 'ID'],
  ['objektnummer', 'Objektnummer'],
  ['bezeichnung', 'Bezeichnung'],
  ['detailtyp', 'Detailtyp'],
  ['standort', 'Standort'],
  ['zustand', 'Zustand'],
  ['status', 'Status'],
  ['aktualisiert', 'Letzte Änderung'],
];

export function V2ExponateFilters({
  filters,
  setFilters,
  onReset,
  zuordnungen,
  detailtypen,
  standorte,
  raeume,
  ablagen,
  epochen,
  zustaende,
}: Props) {
  const update = (values: Partial<V2ListFilterState>) => setFilters((current) => ({ ...current, ...values, page: '1' }));
  const select = (label: string, key: keyof V2ListFilterState, items: Array<WizardCatalogItem & { label?: string }>, disabled = false) => (
    <TextField select label={label} size="small" value={filters[key]} disabled={disabled} onChange={(event) => update({ [key]: String(event.target.value) })}>
      <MenuItem value="">Alle</MenuItem>
      {items.map((item) => <MenuItem key={item.id} value={item.id}>{item.label ?? item.bezeichnung}</MenuItem>)}
    </TextField>
  );

  return (
    <Box component="form" sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
      <TextField
        label="Volltextsuche"
        placeholder="Bezeichnung, Modell, Besonderheit, Anmerkung"
        size="small"
        value={filters.q}
        onChange={(event) => update({ q: String(event.target.value) })}
      />
      <TextField label="Exponat-ID" size="small" value={filters.exponat_id} onChange={(event) => update({ exponat_id: String(event.target.value) })} />
      <TextField select label="Zuordnung" size="small" value={filters.zuordnung_id} onChange={(event) => update({ zuordnung_id: String(event.target.value), detailtyp_id: '' })}>
        <MenuItem value="">Alle</MenuItem>
        {zuordnungen.map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
      </TextField>
      {select('Detailtyp', 'detailtyp_id', detailtypen, filters.zuordnung_id === '')}
      <TextField select label="Standort" size="small" value={filters.standort_id} onChange={(event) => update({ standort_id: String(event.target.value), raum_id: '', ablage_id: '' })}>
        <MenuItem value="">Alle</MenuItem>
        {standorte.map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
      </TextField>
      <TextField select label="Raum" size="small" value={filters.raum_id} disabled={filters.standort_id === ''} onChange={(event) => update({ raum_id: String(event.target.value), ablage_id: '' })}>
        <MenuItem value="">Alle</MenuItem>
        {raeume.map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
      </TextField>
      {select('Ablage', 'ablage_id', ablagen, filters.raum_id === '')}
      {select('Epoche', 'epoche_id', epochen)}
      {select('Zustand', 'zustand_id', zustaende)}
      <TextField select label="Erfassungsstatus" size="small" value={filters.erfassungs_status} onChange={(event) => update({ erfassungs_status: String(event.target.value) })}>
        <MenuItem value="">Alle</MenuItem>
        <MenuItem value="entwurf">Entwurf</MenuItem>
        <MenuItem value="abgeschlossen">Abgeschlossen</MenuItem>
      </TextField>
      <TextField select label="Treffer pro Seite" size="small" value={filters.pageSize} onChange={(event) => update({ pageSize: String(event.target.value) })}>
        {['10', '20', '50', '100'].map((value) => <MenuItem key={value} value={value}>{value}</MenuItem>)}
      </TextField>
      <TextField select label="Sortierung" size="small" value={filters.sort_by} onChange={(event) => update({ sort_by: String(event.target.value) })}>
        {sortOptions.map(([value, label]) => <MenuItem key={value} value={value}>{label}</MenuItem>)}
      </TextField>
      <TextField select label="Richtung" size="small" value={filters.sort_dir} onChange={(event) => update({ sort_dir: String(event.target.value) })}>
        <MenuItem value="asc">Aufsteigend</MenuItem>
        <MenuItem value="desc">Absteigend</MenuItem>
      </TextField>
      <Button variant="outlined" size="small" onClick={onReset}>Filter zurücksetzen</Button>
    </Box>
  );
}
