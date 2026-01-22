import { Alert, Chip, Stack } from '@mui/material';

type DetailMetaProps = {
  exponatId: number;
  objektTyp: string;
  kategorieName: string;
  qrError: string | null;
  qrNotice: string | null;
};

export function DetailMeta({ exponatId, objektTyp, kategorieName, qrError, qrNotice }: DetailMetaProps) {
  return (
    <>
      <Stack direction="row" spacing={1} alignItems="center">
        <Chip label={`ID #${exponatId}`} size="small" />
        <Chip label={objektTyp} size="small" />
        <Chip label={kategorieName} size="small" />
      </Stack>
      {qrError && <Alert severity="error">{qrError}</Alert>}
      {qrNotice && <Alert severity="info">{qrNotice}</Alert>}
    </>
  );
}
