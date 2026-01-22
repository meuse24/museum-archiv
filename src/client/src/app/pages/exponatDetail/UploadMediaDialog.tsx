import { Alert, Box, Button, Checkbox, Dialog, DialogActions, DialogContent, DialogTitle, FormControlLabel, Stack, TextField, Typography } from '@mui/material';
import { useEffect, useState } from 'react';
import type { FormEvent, RefObject } from 'react';

type UploadMediaDialogProps = {
  description: string;
  error: string | null;
  file: File | null;
  fileInputRef: RefObject<HTMLInputElement | null>;
  isTitle: boolean;
  onClose: () => void;
  onReset: () => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
  open: boolean;
  pending: boolean;
  setDescription: (value: string) => void;
  setFile: (file: File | null) => void;
  setIsTitle: (value: boolean) => void;
  setTitle: (value: string) => void;
  title: string;
};

export function UploadMediaDialog({
  description,
  error,
  file,
  fileInputRef,
  isTitle,
  onClose,
  onReset,
  onSubmit,
  open,
  pending,
  setDescription,
  setFile,
  setIsTitle,
  setTitle,
  title,
}: UploadMediaDialogProps) {
  const [slowHint, setSlowHint] = useState(false);

  useEffect(() => {
    if (!pending || !open) {
      setSlowHint(false);
      return;
    }

    const timer = setTimeout(() => setSlowHint(true), 4000);
    return () => clearTimeout(timer);
  }, [pending, open]);

  const submitLabel = pending ? 'Upload...' : error ? 'Erneut versuchen' : 'Upload';

  return (
    <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>{'Medium hinzuf\u00fcgen'}</DialogTitle>
      <Box component="form" onSubmit={onSubmit}>
        <DialogContent sx={{ display: 'grid', gap: 1.5, pt: 1 }}>
          <Stack direction="row" spacing={1} alignItems="center">
            <Button variant="outlined" component="label" size="small" disabled={pending} autoFocus>
              {'Datei w\u00e4hlen'}
              <input ref={fileInputRef} hidden type="file" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
            </Button>
            <Typography variant="body2" color="text.secondary">
              {file ? file.name : 'Keine Datei gew\u00e4hlt'}
            </Typography>
          </Stack>
          <TextField label="Titel" size="small" value={title} onChange={(event) => setTitle(event.target.value)} />
          <TextField
            label="Beschreibung"
            size="small"
            value={description}
            onChange={(event) => setDescription(event.target.value)}
            multiline
            minRows={2}
          />
          <FormControlLabel
            control={<Checkbox checked={isTitle} onChange={(event) => setIsTitle(event.target.checked)} />}
            label="Als Titelbild setzen"
          />
          {pending && slowHint && (
            <Alert severity="info">
              Upload l\u00e4uft noch. Bei gr\u00f6\u00dferen Bildern kann das einige Sekunden dauern.
            </Alert>
          )}
          {error && <Alert severity="error">{error}</Alert>}
        </DialogContent>
        <DialogActions>
          <Button type="button" onClick={onClose} disabled={pending}>
            Abbrechen
          </Button>
          <Button type="button" variant="outlined" size="small" onClick={onReset} disabled={pending}>
            Reset
          </Button>
          <Button type="submit" variant="contained" disabled={pending}>
            {submitLabel}
          </Button>
        </DialogActions>
      </Box>
    </Dialog>
  );
}
