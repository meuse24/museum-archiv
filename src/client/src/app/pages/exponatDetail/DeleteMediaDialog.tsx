import { Button, Dialog, DialogActions, DialogContent, DialogTitle, Typography } from '@mui/material';

type DeleteMediaDialogProps = {
  onClose: () => void;
  onConfirm: () => void;
  open: boolean;
  pending: boolean;
};

export function DeleteMediaDialog({ onClose, onConfirm, open, pending }: DeleteMediaDialogProps) {
  return (
    <Dialog open={open} onClose={onClose}>
      <DialogTitle>Medium löschen?</DialogTitle>
      <DialogContent>
        <Typography>Möchten Sie dieses Medium wirklich löschen?</Typography>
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
