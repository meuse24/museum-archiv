import { Alert, Button, Divider, Stack, Typography } from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';

import { buildApiUrl } from '../../lib/api';
import { getExponat } from '../api/exponate';
import { useExponate } from '../api/hooks';
import type { Exponat } from '../api/types';
import { listWizardCatalog, listWizardChildren } from '../api/wizard';
import { useAuth } from '../auth/AuthContext';
import { ExponateResults } from './exponate/ExponateResults';
import { V2ExponateFilters, type V2ListFilterState } from './exponate/V2ExponateFilters';
import { flattenEpochs } from './v2WizardUtils';
import { CATALOG_STALE_TIME } from '../api/catalogs';

const defaults: V2ListFilterState = {
  q: '',
  exponat_id: '',
  zuordnung_id: '',
  detailtyp_id: '',
  standort_id: '',
  raum_id: '',
  ablage_id: '',
  epoche_id: '',
  zustand_id: '',
  erfassungs_status: '',
  pageSize: '20',
  page: '1',
  sort_by: 'id',
  sort_dir: 'asc',
};

function catalog(resource: string) {
  return {
    queryKey: ['v2-list-catalog', resource] as const,
    queryFn: () => listWizardCatalog(resource),
    staleTime: CATALOG_STALE_TIME,
  };
}

export function V2ExponateListPage() {
  const { user } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();
  const [filters, setFilters] = useState<V2ListFilterState>(() => Object.fromEntries(
    Object.entries(defaults).map(([key, fallback]) => [key, searchParams.get(key) ?? fallback]),
  ) as V2ListFilterState);
  const idValid = filters.exponat_id === '' || /^\d+$/.test(filters.exponat_id);
  const id = idValid && filters.exponat_id !== '' ? Number(filters.exponat_id) : null;

  const params = useMemo(() => {
    const result = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
      if (key !== 'exponat_id' && value !== '') result.set(key, value);
    });
    return result;
  }, [filters]);
  useEffect(() => {
    const next = new URLSearchParams(params);
    if (filters.exponat_id !== '') next.set('exponat_id', filters.exponat_id);
    setSearchParams(next, { replace: true });
  }, [filters.exponat_id, params, setSearchParams]);

  const list = useExponate(params, filters.exponat_id === '');
  const single = useQuery({ queryKey: ['exponat', 'v2-list-id', id], queryFn: () => getExponat(id as number), enabled: id !== null });
  const zuordnungen = useQuery(catalog('zuordnungen'));
  const standorte = useQuery(catalog('standorte'));
  const epochen = useQuery(catalog('epochen'));
  const zustaende = useQuery(catalog('zustaende'));
  const detailtypen = useQuery({
    queryKey: ['v2-list-catalog', 'detailtypen', filters.zuordnung_id],
    queryFn: () => listWizardChildren('zuordnungen', Number(filters.zuordnung_id), 'detailtypen'),
    staleTime: CATALOG_STALE_TIME,
    enabled: filters.zuordnung_id !== '',
  });
  const raeume = useQuery({
    queryKey: ['v2-list-catalog', 'raeume', filters.standort_id],
    queryFn: () => listWizardChildren('standorte', Number(filters.standort_id), 'raeume'),
    staleTime: CATALOG_STALE_TIME,
    enabled: filters.standort_id !== '',
  });
  const ablagen = useQuery({
    queryKey: ['v2-list-catalog', 'ablagen', filters.raum_id],
    queryFn: () => listWizardChildren('raeume', Number(filters.raum_id), 'ablagen'),
    staleTime: CATALOG_STALE_TIME,
    enabled: filters.raum_id !== '',
  });

  const listData = list.data;
  const items: Exponat[] = id !== null ? (single.data ? [single.data] : []) : Array.isArray(listData) ? listData : listData?.items ?? [];
  const pagedData = id === null && listData && !Array.isArray(listData) ? listData : null;
  const totalItems = pagedData?.totalItems ?? items.length;
  const page = Number(pagedData?.currentPage ?? filters.page);
  const pageSize = Number(pagedData?.pageSize ?? filters.pageSize);
  const totalPages = Math.max(1, Number(pagedData?.totalPages ?? 1));
  const navContext = id === null && items.length > 0 ? {
    ids: items.map((item) => item.id), query: params.toString(), page, pageSize, totalPages, totalItems,
  } : null;
  const activeQuery = id !== null ? single : list;

  // Druckliste und CSV-Export laufen serverseitig gegen dieselben Filter wie
  // die Bildschirmliste, damit gedruckt wird, was zu sehen ist.
  const printParams = useMemo(() => {
    const result = new URLSearchParams(params);
    ['page', 'pageSize', 'sort_by', 'sort_dir'].forEach((key) => result.delete(key));
    result.set('limit', '2000');
    return result.toString();
  }, [params]);
  const printUrl = buildApiUrl(`/exponate/print?${printParams}`);
  const exportUrl = buildApiUrl(`/exponate/export?${printParams}`);

  return (
    <Stack spacing={2}>
      <Stack direction={{ xs: 'column', sm: 'row' }} justifyContent="space-between" spacing={1}>
        <div>
          <Typography variant="h5">Exponate</Typography>
          <Typography variant="body2" color="text.secondary">Volltextsuche und indexgestützte Filter für das Datenmodell v2.</Typography>
        </div>
        <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
          <Button component="a" href={printUrl} target="_blank" rel="noreferrer">Druckliste</Button>
          <Button component="a" href={exportUrl}>CSV-Export</Button>
          {user && <Button component={Link} to="/exponate/neu" variant="contained">Neues Exponat</Button>}
        </Stack>
      </Stack>
      {!idValid && <Alert severity="warning">Bitte eine gültige Exponat-ID eingeben.</Alert>}
      <V2ExponateFilters
        filters={filters}
        setFilters={setFilters}
        onReset={() => setFilters(defaults)}
        zuordnungen={zuordnungen.data ?? []}
        detailtypen={detailtypen.data ?? []}
        standorte={standorte.data ?? []}
        raeume={raeume.data ?? []}
        ablagen={ablagen.data ?? []}
        epochen={flattenEpochs(epochen.data ?? [])}
        zustaende={zustaende.data ?? []}
      />
      <Divider />
      <ExponateResults
        error={activeQuery.error}
        filtersPageSize={filters.pageSize}
        isError={idValid && activeQuery.isError}
        isLoading={activeQuery.isLoading}
        items={items}
        meta={pagedData ? `${totalItems} Treffer` : `${items.length} Treffer`}
        navContext={navContext}
        onPageChange={(nextPage) => setFilters((current) => ({ ...current, page: String(nextPage) }))}
        pagedData={pagedData}
        totalItems={totalItems}
      />
    </Stack>
  );
}
