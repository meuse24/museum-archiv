import { Alert, Button, CircularProgress, Stack, Typography } from '@mui/material';
import { Link, useSearchParams } from 'react-router-dom';
import { useMemo } from 'react';

import './print.css';
import { useExponate } from '../api/hooks';
import type { Exponat } from '../api/types';

export function ExponatePrintPage() {
  const [searchParams] = useSearchParams();
  const params = useMemo(() => new URLSearchParams(searchParams), [searchParams]);
  const { data, isLoading, isError, error } = useExponate(params);
  const logoUrl = `${import.meta.env.BASE_URL}logo.png`;

  const items: Exponat[] = Array.isArray(data) ? data : data?.items ?? [];
  const metaFilters = Array.from(params.entries()).map(([key, value]) => `${key}=${value}`);

  if (isLoading) {
    return (
      <Stack direction="row" spacing={1} alignItems="center" sx={{ p: 3 }}>
        <CircularProgress size={20} /> <Typography variant="body2">Lade Exponate...</Typography>
      </Stack>
    );
  }

  if (isError) {
    return <Alert severity="error">Fehler: {error instanceof Error ? error.message : 'Unbekannt'}</Alert>;
  }

  return (
    <div className="print-page">
      <div className="print-actions no-print">
        <Button size="small" variant="outlined" onClick={() => window.print()}>
          Drucken
        </Button>
        <Button size="small" variant="text" component={Link} to="/exponate">
          {'Zur\u00fcck'}
        </Button>
      </div>
      <div className="print-header">
        <img src={logoUrl} alt="Logo" />
        <Typography variant="h6" component="div">
          Museum-Archiv
        </Typography>
      </div>
      <Typography variant="h5" component="h1">
        Exponate - Suchergebnis
      </Typography>
      <div className="print-meta">
        Treffer: {items.length}
        {metaFilters.length > 0 ? ` | ${metaFilters.join(' | ')}` : ''}
      </div>

      <table className="print-table print-table-small">
        <thead>
          <tr>
            <th style={{ width: '46px' }}>ID</th>
            <th>Titel</th>
            <th style={{ width: '90px' }}>Typ</th>
            <th style={{ width: '140px' }}>Kategorie</th>
            <th style={{ width: '90px' }}>Aktenzahl</th>
            <th style={{ width: '90px' }}>Epoche</th>
            <th style={{ width: '120px' }}>Standort</th>
            <th style={{ width: '100px' }}>Raum</th>
          </tr>
        </thead>
        <tbody>
          {items.map((row) => (
            <tr key={row.id}>
              <td className="print-mono print-nowrap">{row.id}</td>
              <td>{row.titel}</td>
              <td>{row.objekt_typ}</td>
              <td>{row.kategorie_name ?? ''}</td>
              <td className="print-nowrap">{row.aktenzahl ?? ''}</td>
              <td className="print-nowrap">{row.epoche ?? ''}</td>
              <td>{row.standort ?? ''}</td>
              <td>{row.raum ?? ''}</td>
            </tr>
          ))}
          {items.length === 0 && (
            <tr>
              <td colSpan={8}>Keine Treffer.</td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  );
}
