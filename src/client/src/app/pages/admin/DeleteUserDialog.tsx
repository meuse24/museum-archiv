import { Button, Dialog, DialogActions, DialogContent, DialogTitle, Typography } from '@mui/material';

type DeleteUserDialogProps = {
  onCancel: () => void;
  onConfirm: () => void;
  open: boolean;
  pending: boolean;
  username?: string;
};

export function DeleteUserDialog({ onCancel, onConfirm, open, pending, username }: DeleteUserDialogProps) {
  return (
    <Dialog open={open} onClose={onCancel} maxWidth="xs" fullWidth>
      <DialogTitle>Benutzer löschen?</DialogTitle>
      <DialogContent>
        <Typography>
          Möchten Sie den Benutzer <strong>{username ?? '-'}</strong> wirklich löschen?
        </Typography>
        <Typography variant="body2" color="warning.main" sx={{ mt: 1 }}>
          Diese Aktion kann nicht rückgängig gemacht werden.
        </Typography>
      </DialogContent>
      <DialogActions>
        <Button onClick={onCancel} autoFocus>
          Abbrechen
        </Button>
        <Button onClick={onConfirm} color="error" variant="contained" disabled={pending}>
          {pending ? 'Löschen...' : 'Löschen'}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
