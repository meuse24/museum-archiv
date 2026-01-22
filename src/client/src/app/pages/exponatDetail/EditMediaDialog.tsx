import { Alert, Button, Checkbox, Dialog, DialogActions, DialogContent, DialogTitle, FormControlLabel, TextField } from '@mui/material';

type EditMediaDialogProps = {
  description: string;
  error: string | null;
  isTitle: boolean;
  onClose: () => void;
  onSave: () => void;
  open: boolean;
  pending: boolean;
  setDescription: (value: string) => void;
  setIsTitle: (value: boolean) => void;
  setTitle: (value: string) => void;
  title: string;
};

export function EditMediaDialog({
  description,
  error,
  isTitle,
  onClose,
  onSave,
  open,
  pending,
  setDescription,
  setIsTitle,
  setTitle,
  title,
}: EditMediaDialogProps) {
  return (
    <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Medium bearbeiten</DialogTitle>
      <DialogContent sx={{ display: 'grid', gap: 1.5, pt: 1 }}>
        <TextField label="Titel" size="small" value={title} onChange={(event) => setTitle(event.target.value)} autoFocus />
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
        {error && <Alert severity="error">{error}</Alert>}
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={pending}>
          Abbrechen
        </Button>
        <Button variant="contained" onClick={onSave} disabled={pending}>
          {pending ? 'Speichern...' : 'Speichern'}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
