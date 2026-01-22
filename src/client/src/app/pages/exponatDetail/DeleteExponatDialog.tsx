import { Button, Dialog, DialogActions, DialogContent, DialogTitle, Typography } from '@mui/material';

type DeleteExponatDialogProps = {
  onClose: () => void;
  onConfirm: () => void;
  open: boolean;
  pending: boolean;
};

export function DeleteExponatDialog({ onClose, onConfirm, open, pending }: DeleteExponatDialogProps) {
  return (
    <Dialog open={open} onClose={onClose}>
      <DialogTitle>Exponat löschen?</DialogTitle>
      <DialogContent>
        <Typography>Möchten Sie dieses Exponat wirklich löschen? Alle Medien werden unwiderruflich entfernt.</Typography>
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} autoFocus>
          Abbrechen
        </Button>
        <Button onClick={onConfirm} color="error" variant="contained" disabled={pending}>
          {pending ? 'Löschen...' : 'Löschen'}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
