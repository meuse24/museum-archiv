import { Button, Dialog, DialogActions, DialogContent, DialogTitle, Typography } from '@mui/material';

type ObjektTypChangeDialogProps = {
  onCancel: () => void;
  onConfirm: () => void;
  open: boolean;
};

export function ObjektTypChangeDialog({ onCancel, onConfirm, open }: ObjektTypChangeDialogProps) {
  return (
    <Dialog open={open} onClose={onCancel}>
      <DialogTitle>Objektart wechseln?</DialogTitle>
      <DialogContent>
        <Typography>Möchten Sie die Objektart wirklich wechseln? Alle eingegebenen Detaildaten werden ersetzt.</Typography>
      </DialogContent>
      <DialogActions>
        <Button onClick={onCancel} autoFocus>
          Abbrechen
        </Button>
        <Button onClick={onConfirm} color="warning" variant="contained">
          Wechseln
        </Button>
      </DialogActions>
    </Dialog>
  );
}
