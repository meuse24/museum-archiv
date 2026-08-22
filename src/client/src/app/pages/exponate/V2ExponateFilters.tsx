import CancelIcon from '@mui/icons-material/Cancel';
import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import FilterListIcon from '@mui/icons-material/FilterList';
import { Badge, Box, Button, Chip, Collapse, MenuItem, Stack, TextField } from '@mui/material';
import { useId, useState } from 'react';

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

type CatalogItem = WizardCatalogItem & { label?: string };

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

// Die Volltextsuche bleibt immer sichtbar, Seitengröße und Sortierung sind
// Darstellungsoptionen: beide zählen nicht als eingeklappter, aktiver Filter.
const collapsedKeys = [
  'exponat_id', 'zuordnung_id', 'detailtyp_id', 'standort_id', 'raum_id', 'ablage_id',
  'epoche_id', 'zustand_id', 'erfassungs_status',
] as const satisfies ReadonlyArray<keyof V2ListFilterState>;

const dependents: Partial<Record<keyof V2ListFilterState, Array<keyof V2ListFilterState>>> = {
  zuordnung_id: ['detailtyp_id'],
  standort_id: ['raum_id', 'ablage_id'],
  raum_id: ['ablage_id'],
};

const statusLabels: Record<string, string> = { entwurf: 'Entwurf', abgeschlossen: 'Abgeschlossen' };

function countActive(filters: V2ListFilterState) {
  return collapsedKeys.filter((key) => filters[key] !== '').length;
}

function optionLabel(items: CatalogItem[], id: string) {
  const match = items.find((item) => String(item.id) === id);
  // Solange der Katalog noch lädt, ist die ID die einzige verfügbare Beschriftung.
  return match ? match.label ?? match.bezeichnung : id;
}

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
  const panelId = useId();
  const activeCount = countActive(filters);
  const [expanded, setExpanded] = useState(() => activeCount > 0);

  const update = (values: Partial<V2ListFilterState>) => setFilters((current) => ({ ...current, ...values, page: '1' }));
  const clear = (key: keyof V2ListFilterState) => {
    const values: Partial<V2ListFilterState> = { [key]: '' };
    (dependents[key] ?? []).forEach((child) => { values[child] = ''; });
    update(values);
  };
  const select = (label: string, key: keyof V2ListFilterState, items: CatalogItem[], disabled = false) => (
    <TextField select label={label} size="small" value={filters[key]} disabled={disabled} onChange={(event) => update({ [key]: String(event.target.value) })}>
      <MenuItem value="">Alle</MenuItem>
      {items.map((item) => <MenuItem key={item.id} value={item.id}>{item.label ?? item.bezeichnung}</MenuItem>)}
    </TextField>
  );

  const activeChips = [
    { key: 'exponat_id', label: 'Exponat-ID', value: filters.exponat_id },
    { key: 'zuordnung_id', label: 'Zuordnung', value: optionLabel(zuordnungen, filters.zuordnung_id) },
    { key: 'detailtyp_id', label: 'Detailtyp', value: optionLabel(detailtypen, filters.detailtyp_id) },
    { key: 'standort_id', label: 'Standort', value: optionLabel(standorte, filters.standort_id) },
    { key: 'raum_id', label: 'Raum', value: optionLabel(raeume, filters.raum_id) },
    { key: 'ablage_id', label: 'Ablage', value: optionLabel(ablagen, filters.ablage_id) },
    { key: 'epoche_id', label: 'Epoche', value: optionLabel(epochen, filters.epoche_id) },
    { key: 'zustand_id', label: 'Zustand', value: optionLabel(zustaende, filters.zustand_id) },
    { key: 'erfassungs_status', label: 'Erfassungsstatus', value: statusLabels[filters.erfassungs_status] ?? filters.erfassungs_status },
  ].filter((chip) => filters[chip.key as keyof V2ListFilterState] !== '');

  return (
    <Box component="form" sx={{ border: 1, borderColor: 'divider', borderRadius: 1, p: 1.5 }}>
      <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.5} alignItems={{ xs: 'stretch', sm: 'center' }}>
        <TextField
          label="Volltextsuche"
          placeholder="Bezeichnung, Modell, Beschreibung (Text Besucherseite), Anmerkung"
          size="small"
          value={filters.q}
          onChange={(event) => update({ q: String(event.target.value) })}
          sx={{ flex: 1, minWidth: 220 }}
        />
        <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
          <Button
            size="small"
            aria-expanded={expanded}
            aria-controls={panelId}
            onClick={() => setExpanded((current) => !current)}
            startIcon={(
              <Badge badgeContent={activeCount} color="primary">
                <FilterListIcon />
              </Badge>
            )}
            endIcon={<ExpandMoreIcon sx={{ transform: expanded ? 'rotate(180deg)' : 'none', transition: 'transform 150ms' }} />}
          >
            Filter
          </Button>
          <Button variant="outlined" size="small" onClick={onReset}>Filter zurücksetzen</Button>
        </Stack>
      </Stack>

      {!expanded && activeChips.length > 0 && (
        <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap sx={{ mt: 1.5 }}>
          {activeChips.map((chip) => (
            <Chip
              key={chip.key}
              size="small"
              label={`${chip.label}: ${chip.value}`}
              onDelete={() => clear(chip.key as keyof V2ListFilterState)}
              deleteIcon={<CancelIcon aria-label={`Filter ${chip.label} entfernen`} />}
            />
          ))}
        </Stack>
      )}

      <Collapse in={expanded} unmountOnExit id={panelId}>
        <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5, pt: 1.5 }}>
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
        </Box>
      </Collapse>
    </Box>
  );
}
