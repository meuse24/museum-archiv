import { Alert, Button, CircularProgress, Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';
import { Link, useParams } from 'react-router-dom';

import './print.css';
import { useExponat, useMedia } from '../api/hooks';
import type { MediaItem } from '../components/MediaList';
import { DETAIL_FIELDS_DISPLAY, isDetailFieldBool } from '../constants/exponat';

function formatBool(value: unknown) {
  if (value === true || value === 'true' || value === 1 || value === '1') return 'ja';
  if (value === false || value === 'false' || value === 0 || value === '0') return 'nein';
  return '';
}

function formatValue(value: unknown): string {
  if (value === null || value === undefined || value === '') return '';
  if (typeof value === 'boolean') return value ? 'ja' : 'nein';
  return String(value);
}

function mediaUrl(relativePath: string, absoluteUrl?: string | null): string {
  if (absoluteUrl) return absoluteUrl;
  const cleaned = relativePath.replace(/^\/+/, '');
  const basePath = import.meta.env.BASE_URL.replace(/\/$/, '');
  const base = `${window.location.protocol}//${window.location.host}${basePath}`;
  return `${base}/${cleaned}`;
}

function fileLabel(path: string): string {
  const parts = path.replace(/\\/g, '/').split('/');
  return parts[parts.length - 1] || path;
}

export function ExponatPrintPage() {
  const { id } = useParams<{ id: string }>();
  const { data, isLoading, isError, error } = useExponat(id);
  const mediaQuery = useMedia(id);
  const logoUrl = `${import.meta.env.BASE_URL}logo.png`;

  if (isLoading) {
    return (
      <Stack direction="row" spacing={1} alignItems="center" sx={{ p: 3 }}>
        <CircularProgress size={20} /> <Typography variant="body2">Lade Exponat...</Typography>
      </Stack>
    );
  }

  if (isError) {
    return <Alert severity="error">Fehler: {error instanceof Error ? error.message : 'Unbekannt'}</Alert>;
  }

  if (!data) {
    return <Alert severity="info">Kein Exponat gefunden.</Alert>;
  }

  const detailData = data.detail && typeof data.detail === 'object' ? (data.detail as Record<string, unknown>) : {};
  const detailFields = DETAIL_FIELDS_DISPLAY[data.objekt_typ] || [];

  const baseFields: Array<{ label: string; value: ReactNode }> = [
    { label: 'Inventarnummer', value: data.inventarnummer },
    { label: 'Kategorie', value: data.kategorie_name },
    { label: 'Aktenzahl', value: data.aktenzahl },
    { label: 'Epoche', value: data.epoche },
    { label: 'Herkunft', value: data.herkunft },
    { label: 'Herkunft Jahr', value: data.herkunft_jahr },
    { label: 'Herkunft Notiz', value: data.herkunft_notiz },
    { label: 'Standort', value: data.standort },
    { label: 'Raum', value: data.raum },
    { label: 'Raum Detail', value: data.raum_detail },
    { label: 'Zustand', value: data.zustand },
    { label: 'Zustand Notiz', value: data.zustand_notiz },
    { label: 'Wert', value: data.wert },
    { label: 'Wert Jahr', value: data.wert_jahr },
    { label: 'Wert Sch\u00e4tzer', value: data.wert_schaetzer },
    { label: 'Wert Notiz', value: data.wert_notiz },
    { label: 'Wert Versicherung', value: data.wert_versicherung },
    { label: 'Beschreibung', value: data.beschreibung },
  ];

  const filteredBase = baseFields.filter((field) => field.value !== null && field.value !== undefined && field.value !== '');
  const filteredDetail = detailFields
    .map((field) => {
      const raw = detailData[field.key];
      const value = isDetailFieldBool(field.key) ? formatBool(raw) : formatValue(raw);
      return { label: field.label, value };
    })
    .filter((row) => row.value !== '');

  const mediaItems: MediaItem[] = mediaQuery.data ?? [];

  return (
    <div className="print-page">
      <div className="print-actions no-print">
        <Button size="small" variant="outlined" onClick={() => window.print()}>
          Drucken
        </Button>
        <Button size="small" variant="text" component={Link} to={`/exponate/${data.id}`}>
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
        {data.titel}
      </Typography>
      <div className="print-meta">
        ID: {data.id} | Objekt-Typ: {data.objekt_typ}
      </div>

      <Typography variant="subtitle1" component="h2" className="print-section-title">
        Stammdaten
      </Typography>
      <table className="print-table">
        <tbody>
          {filteredBase.map((row) => (
            <tr key={row.label}>
              <td className="print-label">{row.label}</td>
              <td>{row.value}</td>
            </tr>
          ))}
        </tbody>
      </table>

      {filteredDetail.length > 0 && (
        <>
          <Typography variant="subtitle1" component="h2" className="print-section-title">
            Detail ({data.objekt_typ})
          </Typography>
          <table className="print-table">
            <tbody>
              {filteredDetail.map((row) => (
                <tr key={row.label}>
                  <td className="print-label">{row.label}</td>
                  <td>{row.value}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </>
      )}

      <Typography variant="subtitle1" component="h2" className="print-section-title">
        Medien
      </Typography>
      {mediaItems.length === 0 && <div className="print-small">Keine Medien vorhanden.</div>}
      {mediaItems.length > 0 && (
        <div className="print-media-grid">
          {mediaItems.map((media) => {
            const relative = media.dateiname || '';
            const url = relative ? mediaUrl(relative, media.media_url) : '';
            const metaParts = [];
            if (media.titel) metaParts.push(`Titel: ${media.titel}`);
            if (media.beschreibung) metaParts.push(`Text: ${media.beschreibung}`);
            if (media.sortierung !== null && media.sortierung !== undefined) metaParts.push(`Sort: ${media.sortierung}`);
            if (media.ist_titelbild) metaParts.push('Titelbild');
            return (
              <div className="print-media" key={media.id}>
                {url && media.mime_typ?.startsWith('image/') && <img src={url} alt="" />}
                <div className="print-small">{relative ? fileLabel(relative) : 'Datei'}</div>
                {metaParts.length > 0 && <div className="print-small">{metaParts.join(' | ')}</div>}
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
