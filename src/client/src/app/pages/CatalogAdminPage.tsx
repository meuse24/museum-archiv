import { invalidateExhibitQueries } from '../api/exhibitCache';
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  MenuItem,
  Stack,
  TextField,
  Typography,
} from '@mui/material';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';

import {
  createCatalogItem,
  deactivateCatalogItem,
  listCatalogAdmin,
  mergeCatalogItems,
  type CatalogItem,
  updateCatalogItem, invalidateCatalogQueries,
} from '../api/catalogs';
import { useAuth } from '../auth/AuthContext';
import { useToast } from '../hooks/useToast';
import { CATALOG_RESOURCES, mergeTargets } from './catalogAdminUtils';

type ItemForm = { bezeichnung: string; sortierung: string; parentId: string };
const EMPTY_FORM: ItemForm = { bezeichnung: '', sortierung: '100', parentId: '' };

function errorMessage(error: unknown): string {
  if (error instanceof Error && error.message === 'catalog_conflict') {
    return 'Der Eintrag steht mit vorhandenen Daten in Konflikt. Bitte lade den Katalog neu.';
  }
  return error instanceof Error ? error.message : 'Unbekannter Fehler';
}

export function CatalogAdminPage() {
  const { user } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();
  const [resourceKey, setResourceKey] = useState('standorte');
  const [createOpen, setCreateOpen] = useState(false);
  const [editItem, setEditItem] = useState<CatalogItem | null>(null);
  const [mergeSource, setMergeSource] = useState<CatalogItem | null>(null);
  const [mergeTargetId, setMergeTargetId] = useState('');
  const [form, setForm] = useState<ItemForm>(EMPTY_FORM);
  const nameTooLong = Array.from(form.bezeichnung.trim()).length > 150;
  const sort = Number(form.sortierung);
  const validSort = form.sortierung !== '' && Number.isInteger(sort) && sort >= -32768 && sort <= 32767;
  const resource = CATALOG_RESOURCES.find((entry) => entry.key === resourceKey) ?? CATALOG_RESOURCES[0];
  const isAdmin = user?.role === 'admin';

  const listQuery = useQuery({
    queryKey: ['catalog-admin', resourceKey],
    queryFn: () => listCatalogAdmin(resourceKey),
    enabled: isAdmin,
  });
  const parentQuery = useQuery({
    queryKey: ['catalog-admin', resource.parentResource],
    queryFn: () => listCatalogAdmin(resource.parentResource!),
    enabled: isAdmin && Boolean(resource.parentResource),
  });

  // Nicht nur die eigene Liste: ein umbenannter Wert muss auch in Wizard,
  // Listenfilter und Berichten sofort neu geladen werden.
  const refresh = async () => {
    await Promise.all([invalidateCatalogQueries(queryClient), invalidateExhibitQueries(queryClient)]);
  };
  const createMutation = useMutation({
    mutationFn: () => createCatalogItem(resourceKey, {
      bezeichnung: form.bezeichnung.trim(),
      sortierung: sort,
      ...(resource.parentResource ? { parent_id: form.parentId ? Number(form.parentId) : null } : {}),
    }),
    onSuccess: async () => {
      await refresh();
      setCreateOpen(false);
      setForm(EMPTY_FORM);
      toast.success('Katalogeintrag angelegt');
    },
    onError: (error) => toast.error(`Anlegen fehlgeschlagen: ${errorMessage(error)}`),
  });
  const updateMutation = useMutation({
    mutationFn: ({ item, active }: { item: CatalogItem; active?: boolean }) => updateCatalogItem(resourceKey, item.id, {
      bezeichnung: item.bezeichnung.trim(),
      sortierung: item.sortierung,
      ...(active === undefined ? {} : { active }),
    }),
    onSuccess: async () => {
      await refresh();
      setEditItem(null);
      toast.success('Katalogeintrag aktualisiert');
    },
    onError: (error) => toast.error(`Aktualisieren fehlgeschlagen: ${errorMessage(error)}`),
  });
  const deactivateMutation = useMutation({
    mutationFn: (id: number) => deactivateCatalogItem(resourceKey, id),
    onSuccess: async () => {
      await refresh();
      toast.success('Katalogeintrag stillgelegt');
    },
    onError: (error) => toast.error(`Stilllegen fehlgeschlagen: ${errorMessage(error)}`),
  });
  const mergeMutation = useMutation({
    mutationFn: () => mergeCatalogItems(resourceKey, mergeSource!.id, Number(mergeTargetId)),
    onSuccess: async (result) => {
      await refresh();
      setMergeSource(null);
      setMergeTargetId('');
      toast.success(`${result.references_moved} Referenzen zusammengeführt`);
    },
    onError: (error) => toast.error(`Zusammenführen fehlgeschlagen: ${errorMessage(error)}`),
  });

  const availableParents = (parentQuery.data ?? []).filter((item) => item.active);
  const availableTargets = useMemo(
    () => mergeSource ? mergeTargets(listQuery.data ?? [], mergeSource) : [],
    [listQuery.data, mergeSource],
  );

  if (!user) return <Alert severity="warning">Nicht angemeldet.</Alert>;
  if (!isAdmin) return <Alert severity="error">Die Katalogverwaltung ist nur für Admins verfügbar.</Alert>;

  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">Katalogverwaltung</Typography>
        <Typography variant="body2" color="text.secondary">
          Referenzwerte anlegen, sortieren, stilllegen, reaktivieren oder zusammenführen.
        </Typography>
      </Box>

      <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} alignItems={{ sm: 'center' }}>
        <TextField
          select
          label="Katalog"
          value={resourceKey}
          onChange={(event) => {
            setResourceKey(event.target.value);
            setMergeSource(null);
          }}
          sx={{ minWidth: 280 }}
        >
          {CATALOG_RESOURCES.map((entry) => <MenuItem key={entry.key} value={entry.key}>{entry.label}</MenuItem>)}
        </TextField>
        <Button
          variant="contained"
          onClick={() => {
            setForm(EMPTY_FORM);
            setCreateOpen(true);
          }}
        >
          Neuer Eintrag
        </Button>
      </Stack>

      {listQuery.isLoading && <Stack direction="row" spacing={1}><CircularProgress size={20} />Lade Katalog...</Stack>}
      {listQuery.isError && <Alert severity="error">{errorMessage(listQuery.error)}</Alert>}
      {listQuery.data?.length === 0 && <Alert severity="info">Dieser Katalog enthält noch keine Einträge.</Alert>}

      <Stack spacing={1}>
        {listQuery.data?.map((item) => (
          <Box
            key={item.id}
            sx={{ p: 1.5, border: '1px solid', borderColor: 'divider', borderRadius: 1, opacity: item.active ? 1 : 0.7 }}
          >
            <Stack direction={{ xs: 'column', md: 'row' }} spacing={1.5} alignItems={{ md: 'center' }}>
              <Box sx={{ flex: 1, minWidth: 0 }}>
                <Stack direction="row" spacing={1} alignItems="center" flexWrap="wrap">
                  <Typography fontWeight={600}>{item.bezeichnung}</Typography>
                  <Chip size="small" label={item.active ? 'Aktiv' : 'Stillgelegt'} color={item.active ? 'success' : 'default'} />
                </Stack>
                <Typography variant="body2" color="text.secondary">
                  {item.code} · Sortierung {item.sortierung}
                  {item.parent_id != null ? ` · Parent-ID ${item.parent_id}` : ''}
                </Typography>
              </Box>
              <Stack direction="row" spacing={1} flexWrap="wrap">
                <Button size="small" onClick={() => setEditItem({ ...item })}>Bearbeiten</Button>
                {item.active ? (
                  <Button size="small" color="warning" onClick={() => deactivateMutation.mutate(item.id)}>Stilllegen</Button>
                ) : (
                  <Button size="small" color="success" onClick={() => updateMutation.mutate({ item, active: true })}>Reaktivieren</Button>
                )}
                <Button
                  size="small"
                  disabled={!item.active || mergeTargets(listQuery.data ?? [], item).length === 0}
                  onClick={() => {
                    setMergeSource(item);
                    setMergeTargetId('');
                  }}
                >
                  Zusammenführen
                </Button>
              </Stack>
            </Stack>
          </Box>
        ))}
      </Stack>

      <Dialog open={createOpen} onClose={() => setCreateOpen(false)} fullWidth maxWidth="sm">
        <DialogTitle>Eintrag in „{resource.label}“ anlegen</DialogTitle>
        <DialogContent>
          <Stack spacing={2} sx={{ pt: 1 }}>
            <TextField
              label="Bezeichnung" value={form.bezeichnung} required
              onChange={(event) => setForm({ ...form, bezeichnung: event.target.value })}
              error={nameTooLong} helperText={nameTooLong ? 'Maximal 150 Zeichen.' : undefined}
            />
            <TextField
              label="Sortierung" type="number" value={form.sortierung} required
              onChange={(event) => setForm({ ...form, sortierung: event.target.value })}
              error={!validSort} helperText={!validSort ? 'Bitte eine ganze Zahl von −32768 bis 32767 eingeben.' : undefined}
            />
            {resource.parentResource && (
              <TextField
                select
                label={resource.parentLabel ?? 'Übergeordneter Eintrag'}
                value={form.parentId}
                onChange={(event) => setForm({ ...form, parentId: event.target.value })}
                required={resource.parentRequired}
              >
                {!resource.parentRequired && <MenuItem value="">Kein übergeordneter Eintrag</MenuItem>}
                {availableParents.map((parent) => <MenuItem key={parent.id} value={parent.id}>{parent.bezeichnung} ({parent.code})</MenuItem>)}
              </TextField>
            )}
          </Stack>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setCreateOpen(false)}>Abbrechen</Button>
          <Button
            variant="contained"
            disabled={createMutation.isPending || !form.bezeichnung.trim() || nameTooLong || !validSort || (resource.parentRequired && !form.parentId)}
            onClick={() => createMutation.mutate()}
          >
            Anlegen
          </Button>
        </DialogActions>
      </Dialog>

      <Dialog open={Boolean(editItem)} onClose={() => setEditItem(null)} fullWidth maxWidth="sm">
        <DialogTitle>Katalogeintrag bearbeiten</DialogTitle>
        <DialogContent>
          {editItem && (
            <Stack spacing={2} sx={{ pt: 1 }}>
              <TextField label="Bezeichnung" value={editItem.bezeichnung} onChange={(event) => setEditItem({ ...editItem, bezeichnung: event.target.value })} required />
              <TextField label="Sortierung" type="number" value={editItem.sortierung} onChange={(event) => setEditItem({ ...editItem, sortierung: Number(event.target.value) })} required />
            </Stack>
          )}
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setEditItem(null)}>Abbrechen</Button>
          <Button variant="contained" disabled={!editItem?.bezeichnung.trim() || updateMutation.isPending} onClick={() => editItem && updateMutation.mutate({ item: editItem })}>Speichern</Button>
        </DialogActions>
      </Dialog>

      <Dialog open={Boolean(mergeSource)} onClose={() => setMergeSource(null)} fullWidth maxWidth="sm">
        <DialogTitle>„{mergeSource?.bezeichnung}“ zusammenführen</DialogTitle>
        <DialogContent>
          <Alert severity="warning" sx={{ mb: 2 }}>Alle Referenzen werden auf das Ziel umgehängt. Der Quelleintrag wird stillgelegt.</Alert>
          <TextField select fullWidth label="Zieleintrag" value={mergeTargetId} onChange={(event) => setMergeTargetId(event.target.value)}>
            {availableTargets.map((target) => <MenuItem key={target.id} value={target.id}>{target.bezeichnung} ({target.code})</MenuItem>)}
          </TextField>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setMergeSource(null)}>Abbrechen</Button>
          <Button color="warning" variant="contained" disabled={!mergeTargetId || mergeMutation.isPending} onClick={() => mergeMutation.mutate()}>Zusammenführen</Button>
        </DialogActions>
      </Dialog>
    </Stack>
  );
}
