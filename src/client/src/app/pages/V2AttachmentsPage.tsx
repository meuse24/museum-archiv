import { invalidateExhibitQueries } from '../api/exhibitCache';
import {
  Alert,
  Box,
  Button,
  Checkbox,
  CircularProgress,
  FormControlLabel,
  IconButton,
  Stack,
  TextField,
  Typography,
} from '@mui/material';
import ArrowDownwardIcon from '@mui/icons-material/ArrowDownward';
import ArrowUpwardIcon from '@mui/icons-material/ArrowUpward';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import DownloadIcon from '@mui/icons-material/Download';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRef, useState, type DragEvent } from 'react';
import { Link, useParams } from 'react-router-dom';

import {
  deleteAttachment,
  listAttachments,
  reorderAttachments,
  updateAttachment,
  uploadAttachment,
  type Attachment,
} from '../api/attachments';
import { ApiError } from '../../lib/api';
import { useToast } from '../hooks/useToast';

const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];

// Exported for its focused unit tests; keeping it beside the page avoids a runtime change.
// eslint-disable-next-line react-refresh/only-export-components
export function attachmentFehlerText(error: unknown): string {
  if (error instanceof ApiError && error.message === 'duplicate_titelbild') return 'Es gibt bereits ein aktives Titelbild.';
  if (error instanceof ApiError && error.message === 'duplicate_attachment') return 'Diese Datei wurde bereits hochgeladen.';
  if (error instanceof ApiError && error.message === 'request_too_large') return 'Die Originaldatei ist zu gross.';
  if (error instanceof ApiError && error.message === 'upload_incomplete') return 'Die Datei wurde nur unvollstaendig zum Server uebertragen.';
  if (error instanceof ApiError && error.message === 'upload_temp_unavailable') return 'Der Server kann derzeit keine Upload-Zwischendatei anlegen.';
  if (error instanceof ApiError && error.message === 'upload_write_failed') return 'Der Server konnte die hochgeladene Datei nicht speichern.';
  if (error instanceof ApiError && error.message === 'upload_rejected') return 'Der Server hat den Upload abgelehnt.';
  if (error instanceof ApiError && error.message === 'image_too_many_pixels') return 'Das Bild hat zu viele Bildpunkte und kann nicht sicher verarbeitet werden.';
  if (error instanceof ApiError && error.message === 'image_memory_limit') return 'Das Bild benoetigt fuer die Verarbeitung zu viel Arbeitsspeicher.';
  if (error instanceof ApiError && error.message === 'image_decode_failed') return 'Die Bilddatei ist beschaedigt oder kann nicht gelesen werden.';
  if (error instanceof ApiError && error.message === 'image_processing_unavailable') return 'Die Bildverarbeitung ist auf dem Server nicht vollstaendig verfuegbar.';
  if (error instanceof ApiError && ['image_processing_failed', 'image_encode_failed'].includes(error.message)) return 'Das Bild konnte nicht verarbeitet werden.';
  if (error instanceof ApiError && error.message === 'image_temp_unavailable') return 'Der Server kann derzeit keine temporaere Bilddatei anlegen.';
  return error instanceof Error ? error.message : 'Unbekannter Fehler';
}

function AttachmentEditor({ item, onSave, onDelete, disabled }: {
  item: Attachment;
  onSave: (item: Attachment, changes: Partial<Attachment>) => void;
  onDelete: (item: Attachment) => void;
  disabled: boolean;
}) {
  const [caption, setCaption] = useState(item.beschriftung ?? '');
  const [creator, setCreator] = useState(item.urheber ?? '');
  const [date, setDate] = useState(item.aufnahmedatum ?? '');
  const isImage = item.mime_typ?.startsWith('image/') ?? false;
  return (
    <Stack spacing={1.5} sx={{ border: '1px solid', borderColor: 'divider', borderRadius: 2, p: 2 }}>
      <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
        {isImage ? (
          <Box component="img" src={item.preview_url} alt={caption || item.originalname || 'Beilage'} sx={{ width: 160, height: 120, objectFit: 'contain', bgcolor: 'action.hover', borderRadius: 1 }} />
        ) : (
          <Box sx={{ width: 160, height: 120, display: 'grid', placeItems: 'center', bgcolor: 'action.hover', borderRadius: 1 }}><Typography>PDF</Typography></Box>
        )}
        <Stack spacing={1} flex={1}>
          <Typography variant="subtitle2">{item.originalname || 'Beilage'}</Typography>
          {item.datei_fehlt && <Alert severity="error">Die gespeicherte Datei fehlt.</Alert>}
          <TextField size="small" label="Beschriftung" value={caption} onChange={(event) => setCaption(event.target.value)} />
          <TextField size="small" label="Urheber" value={creator} onChange={(event) => setCreator(event.target.value)} />
          <TextField size="small" label="Aufnahmedatum" type="date" slotProps={{ inputLabel: { shrink: true } }} value={date} onChange={(event) => setDate(event.target.value)} />
          <FormControlLabel control={<Checkbox checked={item.ist_titelbild} onChange={(event) => onSave(item, { ist_titelbild: event.target.checked })} />} label="Titelbild" />
        </Stack>
      </Stack>
      <Stack direction="row" spacing={1} justifyContent="flex-end">
        <Button component="a" href={item.download_url} startIcon={<DownloadIcon />}>Herunterladen</Button>
        <Button disabled={disabled} onClick={() => onSave(item, { beschriftung: caption, urheber: creator, aufnahmedatum: date })}>Metadaten speichern</Button>
        <IconButton aria-label={`${item.originalname || 'Beilage'} löschen`} disabled={disabled} onClick={() => onDelete(item)}><DeleteOutlineIcon /></IconButton>
      </Stack>
    </Stack>
  );
}

export function V2AttachmentsPage() {
  const id = Number(useParams().id);
  const validId = Number.isInteger(id) && id > 0;
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragging, setDragging] = useState(false);
  const queryClient = useQueryClient();
  const toast = useToast();
  const queryKey = ['v2-attachments', id];
  const list = useQuery({ queryKey, queryFn: () => listAttachments(id), enabled: validId });
  const refresh = () => invalidateExhibitQueries(queryClient);
  const upload = useMutation({
    mutationFn: async (files: File[]) => {
      // Dateitypen zuerst vollstaendig pruefen: Sonst laedt die erste Datei
      // hoch und die zweite bricht die Schleife ab.
      const abgelehnt = files.filter((file) => !allowedTypes.includes(file.type));
      if (abgelehnt.length > 0) {
        throw new Error(`${abgelehnt.map((file) => file.name).join(', ')}: nur Bilder und PDF sind erlaubt`);
      }
      let hochgeladen = 0;
      for (const file of files) {
        try {
          await uploadAttachment(id, file);
          hochgeladen += 1;
        } catch (fehler) {
          // Was bereits liegt, bleibt liegen - der Fehler nennt die Stelle.
          throw new Error(
            hochgeladen === 0
              ? attachmentFehlerText(fehler)
              : `${hochgeladen} von ${files.length} hochgeladen, dann ${file.name}: ${attachmentFehlerText(fehler)}`,
          );
        }
      }
    },
    onSuccess: () => toast.success('Beilage hochgeladen'),
    onError: (error) => toast.error(attachmentFehlerText(error)),
    // Immer neu laden: Auch ein Abbruch mitten in der Reihe hat die bereits
    // gespeicherten Dateien angelegt, und die muessen sichtbar werden.
    onSettled: () => refresh(),
  });
  const update = useMutation({
    mutationFn: ({ item, changes }: { item: Attachment; changes: Partial<Attachment> }) => updateAttachment(id, item.id, changes),
    onSuccess: async () => { await refresh(); toast.success('Beilage aktualisiert'); },
    onError: (error) => toast.error(attachmentFehlerText(error)),
  });
  const remove = useMutation({
    mutationFn: (item: Attachment) => deleteAttachment(id, item.id),
    onSuccess: async () => { await refresh(); toast.success('Beilage entfernt'); },
    onError: (error) => toast.error(attachmentFehlerText(error)),
  });
  const reorder = useMutation({
    mutationFn: (order: number[]) => reorderAttachments(id, order),
    onSuccess: async () => { await refresh(); },
    onError: (error) => toast.error(attachmentFehlerText(error)),
  });
  const items = list.data ?? [];
  const accept = (files: FileList | File[]) => upload.mutate(Array.from(files));
  const drop = (event: DragEvent<HTMLDivElement>) => {
    event.preventDefault(); setDragging(false); if (event.dataTransfer.files.length) accept(event.dataTransfer.files);
  };
  const move = (index: number, offset: number) => {
    const target = index + offset;
    if (target < 0 || target >= items.length) return;
    const order = items.map((item) => item.id);
    [order[index], order[target]] = [order[target], order[index]];
    reorder.mutate(order);
  };

  if (!validId) return <Alert severity="error">Ungültige Exponat-ID.</Alert>;
  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">Beilagen verwalten</Typography>
        <Typography color="text.secondary">Fotos und PDF-Dokumente hochladen, beschriften, sortieren und als Titelbild markieren.</Typography>
      </Box>
      <Box
        role="button" tabIndex={0} aria-label="Beilagen hier ablegen"
        onClick={() => inputRef.current?.click()}
        onKeyDown={(event) => { if (event.key === 'Enter' || event.key === ' ') inputRef.current?.click(); }}
        onDragEnter={(event) => { event.preventDefault(); setDragging(true); }}
        onDragOver={(event) => event.preventDefault()}
        onDragLeave={() => setDragging(false)} onDrop={drop}
        sx={{ border: '2px dashed', borderColor: dragging ? 'primary.main' : 'divider', borderRadius: 2, p: 4, textAlign: 'center', cursor: 'pointer', bgcolor: dragging ? 'action.hover' : 'transparent' }}
      >
        <input
          ref={inputRef}
          hidden
          multiple
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif,application/pdf"
          onChange={(event) => {
            if (event.target.files) accept(event.target.files);
            // Dieselbe Datei muss direkt erneut auswaehlbar sein, damit die
            // serverseitige Duplikaterkennung auch ohne Seitenreload greift.
            event.target.value = '';
          }}
        />
        {upload.isPending ? <CircularProgress size={24} /> : <Typography>Dateien hierher ziehen oder auswählen</Typography>}
      </Box>
      {list.isLoading && <CircularProgress />}
      {list.isError && <Alert severity="error">Beilagen konnten nicht geladen werden.</Alert>}
      {items.map((item, index) => (
        <Stack key={item.id} direction="row" spacing={1} alignItems="flex-start">
          <Stack><IconButton aria-label="Nach oben" disabled={index === 0 || reorder.isPending} onClick={() => move(index, -1)}><ArrowUpwardIcon /></IconButton><IconButton aria-label="Nach unten" disabled={index === items.length - 1 || reorder.isPending} onClick={() => move(index, 1)}><ArrowDownwardIcon /></IconButton></Stack>
          <Box flex={1}><AttachmentEditor item={item} disabled={update.isPending || remove.isPending} onSave={(current, changes) => update.mutate({ item: current, changes })} onDelete={(current) => remove.mutate(current)} /></Box>
        </Stack>
      ))}
      {!list.isLoading && items.length === 0 && <Alert severity="info">Noch keine Beilagen vorhanden.</Alert>}
      <Button component={Link} to="/exponate">Zur Exponatliste</Button>
    </Stack>
  );
}
