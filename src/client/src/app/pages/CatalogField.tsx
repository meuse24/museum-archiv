import {
  Alert, Box, Button, Checkbox, Dialog, DialogActions, DialogContent, DialogTitle,
  FormControlLabel, MenuItem, Stack, TextField, Typography,
} from '@mui/material';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { createCatalogItem, invalidateCatalogQueries } from '../api/catalogs';
import type { WizardCatalogItem } from '../api/wizard';
import { MultiSelectField } from '../components/MultiSelectField';
import { catalogSelection } from './catalogSelection';
import { MEHRFACHAUSWAHL_HINWEIS } from './v2DetailForm';
import { flattenEpochs } from './v2WizardUtils';

const labels = {
  standorte: 'Standort', raeume: 'Raum', ablagen: 'Ablage', epochen: 'Epoche',
  herkunftsarten: 'Herkunftsart', zustandsanmerkungen: 'Zustandsanmerkung', schaetzer: 'Schätzer',
  abzeichenarten: 'Abzeichenart', abzeichenmaterialien: 'Material', uniformarten: 'Art',
  abzeichentraeger: 'Träger', ausruestungsarten: 'Ausrüstungsart', taschenarten: 'Taschenart',
  waffenarten: 'Waffenart', inventararten: 'Inventarart', sachzuordnungen: 'Sachzuordnung',
  dienststellen: 'Dienststelle', darstellungen: 'Darstellung', datentraegerarten: 'Datenträgerart',
};
type Resource = keyof typeof labels;
type Item = WizardCatalogItem;
type Props = {
  resource?: Resource;
  label: string;
  items: Item[] | undefined;
  parent?: Item;
  required?: boolean;
  disabled?: boolean;
  isAdmin?: boolean;
  scope?: 'wizard-catalog' | 'wizard-detail-catalog' | 'v2-catalog';
} & (
  | { multiple: true; value: number[]; onChange: (ids: number[], added?: Item) => void }
  | { multiple?: false; value: string; onChange: (id: string) => void }
);

export function CatalogField(props: Props) {
  const { resource, label, parent, items, required, isAdmin, scope = 'wizard-catalog' } = props;
  const [open, setOpen] = useState(false);
  const small = scope === 'v2-catalog';
  const needsParent = (resource === 'raeume' || resource === 'ablagen' || resource === 'uniformarten') && !parent;
  const disabled = props.disabled || needsParent || !items;
  const selection = catalogSelection(props.multiple ? '' : props.value, items, disabled);
  const options = resource === 'epochen' ? flattenEpochs(items ?? []) : items?.map((item) => ({ ...item, label: item.bezeichnung }));
  const empty = !disabled && !items?.length;
  const field = props.multiple ? (
    <MultiSelectField
      label={label} fullWidth required={required} value={props.value} disabled={disabled}
      helperText={MEHRFACHAUSWAHL_HINWEIS}
      onChange={(values) => props.onChange(values.map(Number).filter(Number.isInteger))}
    >
      {options?.map((item) => <MenuItem key={item.id} value={item.id}>{item.label}</MenuItem>)}
    </MultiSelectField>
  ) : (
    <TextField
      select fullWidth label={label} required={required} size={small ? 'small' : 'medium'}
      {...selection} disabled={disabled || empty}
      helperText={selection.helperText ?? (empty ? 'Noch keine Einträge vorhanden.' : undefined)}
      onChange={(event) => props.onChange(event.target.value)}
    >
      {!required && <MenuItem value="">Nicht angegeben</MenuItem>}
      {items?.map((item) => <MenuItem key={item.id} value={String(item.id)}>{item.bezeichnung}</MenuItem>)}
    </TextField>
  );
  if (!isAdmin || !resource) return field;

  const title = `${labels[resource]} anlegen`;
  return (
    <Stack direction="row" spacing={1} alignItems="flex-start" sx={{ minWidth: 0, flex: small ? 1 : undefined }}>
      {field}
      <Button
        type="button" variant="outlined" aria-label={title} title={title} disabled={disabled}
        sx={{ minWidth: small ? 40 : 48, height: small ? 40 : 56, fontSize: 26, lineHeight: 1 }}
        onClick={() => setOpen(true)}
      >+</Button>
      {open && items && (
        <CatalogDialog
          title={title} resource={resource} items={items} parent={parent} scope={scope}
          onClose={() => setOpen(false)}
          onSelect={(item) => {
            if (props.multiple) {
              if (!props.value.includes(item.id)) props.onChange([...props.value, item.id], item);
            } else if (String(props.value) !== String(item.id)) {
              props.onChange(String(item.id));
            }
            setOpen(false);
          }}
        />
      )}
    </Stack>
  );
}

function addItem(items: Item[], item: Item, epochParent: number | null): Item[] {
  if (epochParent === null) return [...items.filter((entry) => entry.id !== item.id), item];
  return items.map((entry) => {
    if (entry.id === epochParent) return { ...entry, children: addItem(entry.children ?? [], item, null) };
    return entry.children ? { ...entry, children: addItem(entry.children, item, epochParent) } : entry;
  });
}

function normalized(text: string) {
  return text.trim().replace(/\s+/g, ' ').toLowerCase().normalize('NFC');
}

function CatalogDialog({ title, resource, items, parent, scope, onClose, onSelect }: {
  title: string;
  resource: Resource;
  items: Item[];
  parent?: Item;
  scope: NonNullable<Props['scope']>;
  onClose: () => void;
  onSelect: (item: Item) => void;
}) {
  const [name, setName] = useState('');
  const [epochId, setEpochId] = useState('');
  const [needsBag, setNeedsBag] = useState(false);
  const client = useQueryClient();
  const epochs = resource === 'epochen' ? flattenEpochs(items) : [];
  const siblings = epochId ? epochs.find((item) => item.id === Number(epochId))?.children ?? [] : items;
  const existing = siblings.find((item) => normalized(item.bezeichnung) === normalized(name));
  const parentId = parent?.id ?? (epochId ? Number(epochId) : null);
  const create = useMutation({
    mutationFn: () => createCatalogItem(resource, {
      bezeichnung: name.trim(), sortierung: 100, nur_neu: true,
      ...(parentId !== null && { parent_id: parentId }),
      ...(resource === 'ausruestungsarten' && { hat_unterart: needsBag }),
    }),
    onSuccess: (item) => {
      const key = [scope, resource];
      const queryKey = parent ? [...key, resource === 'uniformarten' ? parent.id : String(parent.id)] : key;
      client.setQueryData<Item[]>(queryKey, (previous = items) => addItem(previous, item, epochId ? Number(epochId) : null));
      onSelect(item);
      void invalidateCatalogQueries(client);
    },
    onError: () => { void invalidateCatalogQueries(client); },
  });
  const tooLong = Array.from(name.trim()).length > 150;
  const canSubmit = name.trim() !== '' && !tooLong && !create.isPending;
  const parentLabel = resource === 'raeume' ? 'Standort' : resource === 'ablagen' ? 'Raum' : 'Detailtyp';
  return (
    <Dialog open fullWidth maxWidth="xs" onClose={() => { if (!create.isPending) onClose(); }}>
      <Box component="form" onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        if (!canSubmit) return;
        if (existing) onSelect(existing);
        else create.mutate();
      }}>
        <DialogTitle>{title}</DialogTitle>
        <DialogContent>
          <Stack spacing={2} sx={{ pt: 1 }}>
            {parent && <Typography>{parentLabel} · {parent.bezeichnung}</Typography>}
            {resource === 'epochen' && (
              <TextField select label="Übergeordnete Epoche" value={epochId} disabled={create.isPending}
                onChange={(event) => { setEpochId(event.target.value); create.reset(); }}>
                <MenuItem value="">Keine (Hauptepoche)</MenuItem>
                {epochs.map((item) => <MenuItem key={item.id} value={String(item.id)}>{item.label}</MenuItem>)}
              </TextField>
            )}
            <TextField
              autoFocus required label="Bezeichnung" value={name} disabled={create.isPending}
              onChange={(event) => { setName(event.target.value); create.reset(); }}
              error={tooLong} helperText={tooLong ? 'Maximal 150 Zeichen.' : undefined}
            />
            {resource === 'ausruestungsarten' && !existing && (
              <FormControlLabel label="Taschenart erforderlich" control={
                <Checkbox checked={needsBag} disabled={create.isPending} onChange={(event) => setNeedsBag(event.target.checked)} />
              } />
            )}
            {existing ? <Alert severity="info">„{existing.bezeichnung}“ ist bereits vorhanden.</Alert> : (
              <Typography variant="body2" color="text.secondary">
                Der Eintrag wird sofort im Katalog gespeichert. Das Formular speicherst du separat.
              </Typography>
            )}
            {create.isError && !existing && <Alert severity="error">
              {create.error.message === 'catalog_duplicate'
                ? 'Diese Bezeichnung ist bereits vergeben. Bitte prüfe auch die stillgelegten Einträge in der Katalogverwaltung.'
                : 'Anlegen fehlgeschlagen. Bitte prüfe die Verbindung und die Auswahl im Katalog.'}
            </Alert>}
          </Stack>
        </DialogContent>
        <DialogActions>
          <Button type="button" disabled={create.isPending} onClick={onClose}>Abbrechen</Button>
          <Button type="submit" variant="contained" disabled={!canSubmit}>
            {existing ? 'Vorhandenen übernehmen' : 'Anlegen und übernehmen'}
          </Button>
        </DialogActions>
      </Box>
    </Dialog>
  );
}
