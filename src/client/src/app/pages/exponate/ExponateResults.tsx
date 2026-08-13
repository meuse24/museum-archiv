import { Alert, Box, Divider, Stack, Typography } from '@mui/material';
import { Link } from 'react-router-dom';

import type { Exponat } from '../../api/types';
import { PaginationControls } from '../../components/PaginationControls';
import { ExponatListSkeleton } from '../../components/ExponatListSkeleton';

type NavContext = {
  ids: number[];
  query: string;
  page: number;
  pageSize: number;
  totalPages: number;
  totalItems: number;
};

type ExponateResultsProps = {
  error: unknown;
  filtersPageSize: string;
  isError: boolean;
  isLoading: boolean;
  items: Exponat[];
  meta: string;
  navContext: NavContext | null;
  onPageChange: (page: number) => void;
  pagedData: {
    currentPage?: number;
    totalPages?: number;
  } | null;
  totalItems: number;
};

export function ExponateResults({
  error,
  filtersPageSize,
  isError,
  isLoading,
  items,
  meta,
  navContext,
  onPageChange,
  pagedData,
  totalItems,
}: ExponateResultsProps) {
  if (isLoading) {
    return <ExponatListSkeleton count={Number(filtersPageSize)} />;
  }

  if (isError) {
    return <Alert severity="error">Fehler: {error instanceof Error ? error.message : 'Unbekannt'}</Alert>;
  }

  return (
    <Stack spacing={1}>
      {meta && (
        <Typography variant="body2" color="text.secondary">
          {meta}
        </Typography>
      )}
      {pagedData && (
        <PaginationControls
          currentPage={Number(pagedData.currentPage ?? 1)}
          totalPages={totalItems === 0 ? 1 : Number(pagedData.totalPages ?? 0)}
          totalItems={totalItems}
          onChange={onPageChange}
        />
      )}
      <Divider />
      <Stack component="ul" spacing={1} sx={{ listStyle: 'none', m: 0, p: 0 }}>
        {items.map((it, index) => (
          <Box key={it.id} component="li">
            <Box
              component={Link}
              to={`/exponate/${it.id}`}
              state={navContext ? { nav: { ...navContext, index } } : undefined}
              sx={{
                display: 'block',
                p: 1.5,
                border: '1px solid rgba(255,255,255,0.08)',
                borderRadius: 1.5,
                bgcolor: 'rgba(255,255,255,0.03)',
                color: 'inherit',
                textDecoration: 'none',
              }}
            >
              <Typography variant="subtitle1">{it.titel}</Typography>
              <Typography variant="body2" color="text.secondary">
                {it.objektnummer ?? `#${it.id}`} • {it.detailtyp_bezeichnung ?? it.objekt_typ} • {it.zuordnung_bezeichnung ?? it.kategorie_name ?? '-'}
              </Typography>
              {it.erfassungs_status && (
                <Typography variant="caption" color="text.secondary">
                  {[it.standort_bezeichnung, it.raum_bezeichnung, it.ablage_bezeichnung].filter(Boolean).join(' → ') || 'Kein Standort'} • {it.zustand_bezeichnung ?? 'Kein Zustand'} • {it.erfassungs_status === 'abgeschlossen' ? 'Abgeschlossen' : 'Entwurf'}
                </Typography>
              )}
            </Box>
          </Box>
        ))}
        {items.length === 0 && <Typography variant="body2">Keine Treffer.</Typography>}
      </Stack>
    </Stack>
  );
}
