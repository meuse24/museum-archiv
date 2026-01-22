import { Alert, Divider, Stack, Typography } from '@mui/material';
import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';

import { useAktenplan, useExponate, useKategorien } from '../api/hooks';
import type { Exponat } from '../api/types';
import { getExponat, listExponate } from '../api/exponate';
import { useAuth } from '../auth/AuthContext';
import { ApiError } from '../../lib/api';
import { ExponateFilters } from './exponate/ExponateFilters';
import { ExponateHeader } from './exponate/ExponateHeader';
import { ExponateResults } from './exponate/ExponateResults';
import { buildCsvExport, formatExportFilename, triggerCsvDownload } from './exponate/exportUtils';

export function ExponatePage() {
  const { user } = useAuth();
  const [searchParams] = useSearchParams();
  const [exportError, setExportError] = useState<string | null>(null);
  const [exportHint, setExportHint] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);
  const [showAdvancedFilters, setShowAdvancedFilters] = useState(false);
  const [filters, setFilters] = useState(() => {
    const getParam = (key: string, fallback: string) => searchParams.get(key) ?? fallback;
    return {
      q: getParam('q', ''),
      exponat_id: getParam('exponat_id', ''),
      objekt_typ: getParam('objekt_typ', ''),
      kategorie_id: getParam('kategorie_id', ''),
      aktenzahl: getParam('aktenzahl', ''),
      epoche: getParam('epoche', ''),
      zustand: getParam('zustand', ''),
      pageSize: getParam('pageSize', '20'),
      page: getParam('page', '1'),
      sort_by: getParam('sort_by', 'id'),
      sort_dir: getParam('sort_dir', 'asc'),
    };
  });

  const idFilter = filters.exponat_id.trim();
  const idValid = idFilter === '' || /^\d+$/.test(idFilter);
  const idValue = idFilter && idValid ? Number(idFilter) : null;

  const params = useMemo(() => {
    const p = new URLSearchParams();
    Object.entries(filters).forEach(([k, v]) => {
      if (v !== '' && k !== 'exponat_id') p.set(k, v);
    });
    return p;
  }, [filters]);
  const printUrl = idValue ? `/exponate/${idValue}/print` : params.toString() ? `/exponate/print?${params.toString()}` : '/exponate/print';

  const listQuery = useExponate(params, idFilter === '');
  const singleQuery = useQuery({
    queryKey: ['exponat', 'id-filter', idValue],
    queryFn: () => getExponat(idValue as number),
    enabled: Boolean(idValue),
  });
  const listData = listQuery.data;
  const singleData = singleQuery.data;
  const isLoading = idValue ? singleQuery.isLoading : listQuery.isLoading;
  const queryError = idValue ? singleQuery.error : listQuery.error;
  const isError = idValid && (idValue ? singleQuery.isError : listQuery.isError);
  const { data: kategorien } = useKategorien();
  const { data: aktenplan } = useAktenplan();

  const items: Exponat[] = idValue
    ? singleData
      ? [singleData]
      : []
    : Array.isArray(listData)
      ? listData
      : listData?.items ?? [];
  const pagedData = !idValue && listData && !Array.isArray(listData) ? listData : null;
  const totalItems = pagedData?.totalItems ?? items.length;
  const meta = pagedData ? '' : `${items.length} Treffer`;
  const navPage = Number(pagedData?.currentPage ?? filters.page ?? 1);
  const navPageSizeRaw = Number(pagedData?.pageSize ?? filters.pageSize ?? 0);
  const navPageSize = Number.isFinite(navPageSizeRaw) && navPageSizeRaw > 0 ? navPageSizeRaw : Math.max(items.length, 1);
  const navTotalPagesRaw = Number(pagedData?.totalPages ?? (items.length > 0 ? 1 : 0));
  const navTotalPages = navTotalPagesRaw > 0 ? navTotalPagesRaw : 1;
  const navIds = !idValue ? items.map((it) => it.id) : [];
  const navContext =
    !idValue && navIds.length > 0
      ? {
          ids: navIds,
          query: params.toString(),
          page: navPage,
          pageSize: navPageSize,
          totalPages: navTotalPages,
          totalItems,
        }
      : null;

  const resetFilters = () => {
    setFilters({
      q: '',
      exponat_id: '',
      objekt_typ: '',
      kategorie_id: '',
      aktenzahl: '',
      epoche: '',
      zustand: '',
      pageSize: '20',
      page: '1',
      sort_by: 'id',
      sort_dir: 'asc',
    });
  };

  const handleExportCsv = async () => {
    setExportError(null);
    setExportHint(null);
    setExporting(true);
    try {
      if (!idValid) {
        setExportError('Bitte eine g\u00fcltige Exponat-ID eingeben.');
        return;
      }

      let exportItems: Exponat[] = [];
      if (idValue) {
        try {
          const item = await getExponat(idValue);
          exportItems = item ? [item] : [];
        } catch (err) {
          if (err instanceof ApiError && err.status === 404) {
            exportItems = [];
          } else {
            throw err;
          }
        }
      } else {
        const exportParams = new URLSearchParams(params.toString());
        exportParams.set('pageSize', '10000');
        exportParams.set('page', '1');
        const response = await listExponate(exportParams.toString());
        exportItems = Array.isArray(response) ? response : response?.items ?? [];
      }

      exportItems.sort((a, b) => {
        const ta = String(a.objekt_typ ?? '');
        const tb = String(b.objekt_typ ?? '');
        if (ta !== tb) return ta.localeCompare(tb, 'de');
        return (a.id ?? 0) - (b.id ?? 0);
      });

      const { csvText, rowCount } = buildCsvExport(exportItems);
      triggerCsvDownload(csvText, formatExportFilename());
      setExportHint(`CSV exportiert (${rowCount} Zeilen).`);
    } catch (err) {
      setExportError(err instanceof Error ? err.message : 'CSV-Export fehlgeschlagen.');
    } finally {
      setExporting(false);
    }
  };

  return (
    <Stack spacing={2}>
      <ExponateHeader
        exportBusy={exporting}
        onExport={handleExportCsv}
        printUrl={printUrl}
        showCreate={Boolean(user)}
      />
      <Typography variant="body2" color="text.secondary">
        Die Liste zeigt Ergebnisse passend zu Ihren Filtern. Navigation für Seitenwechsel und zurück finden Sie oberhalb der Liste.
      </Typography>
      {!idValid && <Alert severity="warning">{'Bitte eine g\u00fcltige Exponat-ID eingeben.'}</Alert>}
      {exportError && <Alert severity="error">{exportError}</Alert>}
      {exportHint && <Alert severity="success">{exportHint}</Alert>}

      <ExponateFilters
        aktenplan={aktenplan}
        filters={filters}
        kategorien={kategorien}
        onReset={resetFilters}
        setFilters={setFilters}
        showAdvanced={showAdvancedFilters}
        setShowAdvanced={setShowAdvancedFilters}
      />

      <Divider />
      <ExponateResults
        error={queryError}
        filtersPageSize={filters.pageSize}
        isError={isError}
        isLoading={isLoading}
        items={items}
        meta={meta}
        navContext={navContext}
        onPageChange={(page) => setFilters((f) => ({ ...f, page: String(page) }))}
        pagedData={pagedData}
        totalItems={totalItems}
      />
    </Stack>
  );
}
