import { Box, Button, MenuItem, TextField } from '@mui/material';

import { EPOCHEN, OBJ_TYP_OPTIONS, ZUSTAND_OPTIONS } from '../../constants/exponat';

const SORT_OPTIONS = [
  { label: 'ID', value: 'id' },
  { label: 'Titel', value: 'titel' },
  { label: 'Objekt-Typ', value: 'objekt_typ' },
  { label: 'Kategorie', value: 'kategorie' },
];

type FilterState = {
  q: string;
  exponat_id: string;
  objekt_typ: string;
  kategorie_id: string;
  aktenzahl: string;
  epoche: string;
  zustand: string;
  pageSize: string;
  page: string;
  sort_by: string;
  sort_dir: string;
};

type ExponateFiltersProps = {
  aktenplan?: Array<{ aktenzahl: number | string; titel: string }>;
  filters: FilterState;
  kategorien?: Array<{ id: number; name: string }>;
  onReset: () => void;
  setFilters: (updater: (prev: FilterState) => FilterState) => void;
  showAdvanced: boolean;
  setShowAdvanced: (value: boolean) => void;
};

export function ExponateFilters({
  aktenplan,
  filters,
  kategorien,
  onReset,
  setFilters,
  showAdvanced,
  setShowAdvanced,
}: ExponateFiltersProps) {
  return (
    <Box component="form" sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
      <TextField
        label="Suche (Titel/Inventarnummer)"
        size="small"
        value={filters.q}
        onChange={(e) => setFilters((f) => ({ ...f, q: e.target.value }))}
      />
      <TextField
        label="Exponat-ID"
        size="small"
        value={filters.exponat_id}
        onChange={(e) => setFilters((f) => ({ ...f, exponat_id: e.target.value }))}
      />
      <Button
        variant="outlined"
        size="small"
        onClick={() => setShowAdvanced(!showAdvanced)}
        aria-expanded={showAdvanced}
      >
        {showAdvanced ? 'Weitere Filter ausblenden' : 'Weitere Filter einblenden'}
      </Button>
      {showAdvanced && (
        <>
          <TextField
            label="Objekt-Typ"
            size="small"
            select
            value={filters.objekt_typ}
            onChange={(e) => setFilters((f) => ({ ...f, objekt_typ: e.target.value }))}
          >
            <MenuItem value="">(alle)</MenuItem>
            {OBJ_TYP_OPTIONS.map((opt) => (
              <MenuItem key={opt} value={opt}>
                {opt}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Kategorie"
            size="small"
            select
            value={filters.kategorie_id}
            onChange={(e) => setFilters((f) => ({ ...f, kategorie_id: e.target.value }))}
          >
            <MenuItem value="">(alle)</MenuItem>
            {kategorien?.map((k) => (
              <MenuItem key={k.id} value={k.id}>
                {k.name}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Aktenzahl"
            size="small"
            select
            value={filters.aktenzahl}
            onChange={(e) => setFilters((f) => ({ ...f, aktenzahl: e.target.value }))}
          >
            <MenuItem value="">(alle)</MenuItem>
            {aktenplan?.map((a) => (
              <MenuItem key={a.aktenzahl} value={String(a.aktenzahl)}>
                {`${a.aktenzahl} - ${a.titel}`}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Epoche"
            size="small"
            select
            value={filters.epoche}
            onChange={(e) => setFilters((f) => ({ ...f, epoche: e.target.value }))}
          >
            <MenuItem value="">(alle)</MenuItem>
            {EPOCHEN.map((opt) => (
              <MenuItem key={opt} value={opt}>
                {opt}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Zustand"
            size="small"
            select
            value={filters.zustand}
            onChange={(e) => setFilters((f) => ({ ...f, zustand: e.target.value }))}
          >
            <MenuItem value="">(alle)</MenuItem>
            {ZUSTAND_OPTIONS.map((opt) => (
              <MenuItem key={opt} value={opt}>
                {opt}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Page Size"
            size="small"
            select
            value={filters.pageSize}
            onChange={(e) => setFilters((f) => ({ ...f, pageSize: e.target.value }))}
          >
            {['10', '20', '50', '100'].map((opt) => (
              <MenuItem key={opt} value={opt}>
                {opt}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Sortierung"
            size="small"
            select
            value={filters.sort_by}
            onChange={(e) => setFilters((f) => ({ ...f, sort_by: e.target.value }))}
          >
            {SORT_OPTIONS.map((opt) => (
              <MenuItem key={opt.value} value={opt.value}>
                {opt.label}
              </MenuItem>
            ))}
          </TextField>
          <TextField
            label="Richtung"
            size="small"
            select
            value={filters.sort_dir}
            onChange={(e) => setFilters((f) => ({ ...f, sort_dir: e.target.value }))}
          >
            <MenuItem value="asc">aufsteigend</MenuItem>
            <MenuItem value="desc">absteigend</MenuItem>
          </TextField>
          <Button variant="outlined" size="small" onClick={onReset}>
            Reset
          </Button>
        </>
      )}
    </Box>
  );
}
